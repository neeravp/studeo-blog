<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Actions\DeleteBlogCategoryAction;
use Studeo\Blog\Actions\DeleteBlogTagAction;
use Studeo\Blog\Actions\PinBlogCategoryAction;
use Studeo\Blog\Actions\SaveBlogCategoryAction;
use Studeo\Blog\Actions\SaveBlogTagAction;
use Studeo\Blog\Actions\ToggleBlogCategoryEnabledAction;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogCategoryInput;
use Studeo\Blog\Data\BlogTagInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogCategoryDeleted;
use Studeo\Blog\Events\BlogCategoryEnabledToggled;
use Studeo\Blog\Events\BlogCategoryPinned;
use Studeo\Blog\Events\BlogCategorySaved;
use Studeo\Blog\Events\BlogTagDeleted;
use Studeo\Blog\Events\BlogTagSaved;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogSlugRedirect;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Tests\Support\RecordingDenyAuthorizer;
use Studeo\Images\Images;

function categoryTestPngBytes(int $width = 120, int $height = 90): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#1e293b'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

beforeEach(function (): void {
    Storage::fake('public');
});

it('creates and updates blog categories with slug preservation, redirect recording, and post-commit events', function (): void {
    Event::fake([BlogCategorySaved::class]);

    $created = app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated([
        'name' => 'Engineering Notes',
        'description' => 'Architecture and systems.',
        'order' => 2,
    ]), 'admin-1');

    expect($created->name)->toBe('Engineering Notes')
        ->and($created->slug)->toBe('engineering-notes')
        ->and($created->description)->toBe('Architecture and systems.')
        ->and($created->order)->toBe(2);

    Event::assertDispatched(BlogCategorySaved::class, static fn (BlogCategorySaved $e): bool => $e->categoryId === $created->id
        && $e->slug === 'engineering-notes'
        && $e->actorId === 'admin-1'
        && $e->isCreated === true);

    Event::fake([BlogCategorySaved::class]);

    $updatedKeepSlug = app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated([
        'name' => 'Platform Engineering',
    ]), 'admin-2', $created);

    expect($updatedKeepSlug->slug)->toBe('engineering-notes')
        ->and(BlogSlugRedirect::query()->count())->toBe(0);

    Event::assertDispatched(BlogCategorySaved::class, static fn (BlogCategorySaved $e): bool => $e->isCreated === false && $e->actorId === 'admin-2');

    app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated([
        'name' => 'Platform Engineering',
        'slug' => 'platform-engineering',
    ]), 'admin-2', $updatedKeepSlug);

    blogDatabaseHas('blog_slug_redirects', [
        'entity_type' => BlogSlugEntityType::Category->value,
        'entity_id' => $created->id,
        'old_slug' => 'engineering-notes',
    ]);
});

it('pins and toggles enabled state on blog categories idempotently', function (): void {
    $category = BlogCategory::factory()->create(['is_pinned' => false, 'is_enabled' => true]);

    Event::fake([BlogCategoryPinned::class, BlogCategoryEnabledToggled::class]);

    app(PinBlogCategoryAction::class)($category, 'admin-1', true);
    expect($category->fresh()?->is_pinned)->toBeTrue();
    Event::assertDispatched(BlogCategoryPinned::class, static fn (BlogCategoryPinned $e): bool => $e->isPinned === true);

    Event::fake([BlogCategoryPinned::class, BlogCategoryEnabledToggled::class]);
    app(PinBlogCategoryAction::class)($category->fresh() ?? $category, 'admin-1', true);
    app(ToggleBlogCategoryEnabledAction::class)($category->fresh() ?? $category, 'admin-1', true);
    Event::assertNotDispatched(BlogCategoryPinned::class);
    Event::assertNotDispatched(BlogCategoryEnabledToggled::class);

    app(ToggleBlogCategoryEnabledAction::class)($category->fresh() ?? $category, 'admin-1', false);
    expect($category->fresh()?->is_enabled)->toBeFalse();
    Event::assertDispatched(BlogCategoryEnabledToggled::class, static fn (BlogCategoryEnabledToggled $e): bool => $e->isEnabled === false);
});

it('deletes a blog category and cascades owned posts, comments, polymorphic records, redirects, and attached images post-commit', function (): void {
    $category = BlogCategory::factory()->create(['slug' => 'old-cat']);
    $post = BlogPost::factory()->create(['category_id' => $category->id, 'slug' => 'old-post']);
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);

    $stored = app(Images::class)->store(categoryTestPngBytes(), 'image');
    $image = BlogImage::create([
        'user_id' => $post->author_id,
        'disk' => $stored->disk,
        'directory' => $stored->directory,
        'preset' => $stored->preset,
        'width' => $stored->width,
        'height' => $stored->height,
        'imageable_type' => 'post',
        'imageable_id' => $post->id,
    ]);
    $post->update(['featured_image_id' => $image->id]);

    BlogReaction::factory()->create(['reactable_type' => 'post', 'reactable_id' => $post->id]);
    BlogFlag::factory()->create(['flaggable_type' => 'comment', 'flaggable_id' => $comment->id, 'reason' => BlogFlagReason::Spam]);
    BlogSlugRedirect::create(['entity_type' => 'category', 'entity_id' => $category->id, 'old_slug' => 'legacy-cat']);
    BlogSlugRedirect::create(['entity_type' => 'post', 'entity_id' => $post->id, 'old_slug' => 'legacy-post']);

    $categoryId = $category->id;

    Event::fake([BlogCategoryDeleted::class]);

    try {
        DB::transaction(function () use ($category): void {
            app(DeleteBlogCategoryAction::class)($category, 'admin-1');
            throw new RuntimeException('Rollback category delete');
        });
    } catch (RuntimeException) {
    }

    Event::assertNotDispatched(BlogCategoryDeleted::class);
    $persistedCategory = BlogCategory::query()->findOrFail($categoryId);
    expect(Storage::disk('public')->exists("{$stored->directory}/{$stored->width}.webp"))->toBeTrue();

    expect(app(DeleteBlogCategoryAction::class)($persistedCategory, 'admin-1'))->toBeTrue();

    expect(BlogCategory::query()->find($category->id))->toBeNull()
        ->and(BlogPost::query()->find($post->id))->toBeNull()
        ->and(BlogComment::query()->find($comment->id))->toBeNull()
        ->and(BlogImage::query()->find($image->id))->toBeNull()
        ->and(BlogReaction::query()->count())->toBe(0)
        ->and(BlogFlag::query()->count())->toBe(0)
        ->and(BlogSlugRedirect::query()->count())->toBe(0)
        ->and(Storage::disk('public')->exists("{$stored->directory}/{$stored->width}.webp"))->toBeFalse();

    Event::assertDispatched(BlogCategoryDeleted::class, static fn (BlogCategoryDeleted $e): bool => $e->categoryId === $category->id
        && $e->slug === 'old-cat'
        && $e->actorId === 'admin-1');
});

it('saves and deletes blog tags with slug redirects, pivot cleanup, and post-commit events', function (): void {
    Event::fake([BlogTagSaved::class, BlogTagDeleted::class]);

    $saveTag = app(SaveBlogTagAction::class);
    $deleteTag = app(DeleteBlogTagAction::class);

    $tag = $saveTag(BlogTagInput::fromValidated(['name' => 'Laravel PHP']), 'admin-1');
    expect($tag->slug)->toBe('laravel-php');
    Event::assertDispatched(BlogTagSaved::class, static fn (BlogTagSaved $e): bool => $e->tagId === $tag->id && $e->isCreated === true);

    $updated = $saveTag(BlogTagInput::fromValidated(['name' => 'Laravel 13', 'slug' => 'laravel-13']), 'admin-2', $tag);
    expect($updated->slug)->toBe('laravel-13');
    blogDatabaseHas('blog_slug_redirects', ['entity_type' => 'tag', 'entity_id' => $tag->id, 'old_slug' => 'laravel-php']);

    $post = BlogPost::factory()->create();
    $post->tags()->attach($tag->id);

    expect($deleteTag($updated, 'admin-3'))->toBeTrue()
        ->and(BlogTag::query()->find($tag->id))->toBeNull()
        ->and($post->tags()->count())->toBe(0);

    blogDatabaseMissing('blog_slug_redirects', ['entity_type' => 'tag', 'entity_id' => $tag->id]);
    Event::assertDispatched(BlogTagDeleted::class, static fn (BlogTagDeleted $e): bool => $e->tagId === $tag->id && $e->actorId === 'admin-3');
});

it('enforces explicit authorization on all category and tag actions', function (): void {
    $recorder = new RecordingDenyAuthorizer;
    app()->instance(BlogAuthorizer::class, $recorder);

    $category = BlogCategory::factory()->create();
    $tag = BlogTag::factory()->create();

    expect(fn () => app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated(['name' => 'New']), 'u1'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated(['name' => 'Edit']), 'u1', $category))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteBlogCategoryAction::class)($category, 'u1'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(PinBlogCategoryAction::class)($category, 'u1', true))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ToggleBlogCategoryEnabledAction::class)($category, 'u1', false))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveBlogTagAction::class)(BlogTagInput::fromValidated(['name' => 'Tag']), 'u1'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveBlogTagAction::class)(BlogTagInput::fromValidated(['name' => 'Tag']), 'u1', $tag))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteBlogTagAction::class)($tag, 'u1'))
        ->toThrow(AuthorizationException::class);

    $abilities = array_map(static fn ($ctx): BlogAbility => $ctx->ability, $recorder->contexts);
    expect($abilities)->toBe([
        BlogAbility::CategoryCreate,
        BlogAbility::CategoryUpdate,
        BlogAbility::CategoryDelete,
        BlogAbility::CategoryPin,
        BlogAbility::CategoryEnable,
        BlogAbility::TagCreate,
        BlogAbility::TagUpdate,
        BlogAbility::TagDelete,
    ]);
});
