<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Actions\CreateBlogPostAction;
use Studeo\Blog\Actions\DeleteBlogPostAction;
use Studeo\Blog\Actions\LockBlogPostAction;
use Studeo\Blog\Actions\PinBlogPostAction;
use Studeo\Blog\Actions\PublishBlogPostAction;
use Studeo\Blog\Actions\RecordBlogPostViewAction;
use Studeo\Blog\Actions\ToggleBlogPostEnabledAction;
use Studeo\Blog\Actions\UnpublishBlogPostAction;
use Studeo\Blog\Actions\UpdateBlogPostAction;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogPostInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogPostCreated;
use Studeo\Blog\Events\BlogPostDeleted;
use Studeo\Blog\Events\BlogPostEnabledToggled;
use Studeo\Blog\Events\BlogPostLocked;
use Studeo\Blog\Events\BlogPostPinned;
use Studeo\Blog\Events\BlogPostPublished;
use Studeo\Blog\Events\BlogPostUnpublished;
use Studeo\Blog\Events\BlogPostUpdated;
use Studeo\Blog\Events\BlogReputationAwarded;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\BlogImageException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogSlugRedirect;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Support\PublicAction;
use Studeo\Blog\Tests\Support\RecordingDenyAuthorizer;
use Studeo\Images\Images;

function postTestPngBytes(int $width = 120, int $height = 90): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#334155'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

beforeEach(function (): void {
    Storage::fake('public');
});

it('creates draft, scheduled, published, and profanity-filtered blog posts without applying comment link limits', function (): void {
    $category = BlogCategory::factory()->create();

    Event::fake([BlogPostCreated::class, BlogReputationAwarded::class]);
    $draft = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Draft Post',
        'body' => 'Body with links https://a.example.test https://b.example.test https://c.example.test https://d.example.test',
        'tags' => ['Laravel', 'Testing'],
    ]));

    expect($draft->published_at)->toBeNull()
        ->and($draft->status)->toBe(BlogContentStatus::Active)
        ->and($draft->first_published_awarded)->toBeFalse()
        ->and($draft->approved_at)->not->toBeNull()
        ->and($draft->tags)->toHaveCount(2);

    Event::assertDispatched(BlogPostCreated::class, static fn (BlogPostCreated $e): bool => $e->postId === $draft->id && $e->publishedAt === null);
    Event::assertNotDispatched(BlogReputationAwarded::class);

    Event::fake([BlogPostCreated::class, BlogReputationAwarded::class]);
    $scheduled = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Scheduled Post',
        'body' => 'Scheduled body.',
        'published_at' => now()->addDays(2),
    ]));

    expect($scheduled->isScheduled())->toBeTrue()
        ->and($scheduled->first_published_awarded)->toBeFalse();
    Event::assertNotDispatched(BlogReputationAwarded::class);

    Event::fake([BlogPostCreated::class, BlogReputationAwarded::class]);
    $published = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Published Post',
        'body' => 'Published body.',
        'published_at' => now()->subMinute(),
    ]));

    expect($published->isPublished())->toBeTrue()
        ->and($published->first_published_awarded)->toBeTrue();
    Event::assertDispatched(BlogPostCreated::class, static fn (BlogPostCreated $e): bool => $e->postId === $published->id && $e->publishedAt !== null);
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->action === 'post_published'
        && $e->points === 50
        && $e->referenceId === $published->id);

    Event::fake([BlogPostCreated::class, BlogReputationAwarded::class]);
    $filtered = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-2',
        'title' => 'Clean title',
        'excerpt' => 'Watch out for casino scam',
        'body' => 'Clean body.',
        'published_at' => now()->subMinute(),
    ]));

    expect($filtered->status)->toBe(BlogContentStatus::PendingModeration)
        ->and($filtered->approved_at)->toBeNull()
        ->and($filtered->first_published_awarded)->toBeFalse();
    Event::assertNotDispatched(BlogReputationAwarded::class);
});

it('updates posts even when locked, preserves lifecycle fields, records slug redirects, and reconciles featured and inline images', function (): void {
    $categoryA = BlogCategory::factory()->create();
    $categoryB = BlogCategory::factory()->create();

    $featured1 = BlogImage::factory()->create(['user_id' => 'author-1']);
    $featured2 = BlogImage::factory()->create(['user_id' => 'editor-1']);
    $inline1 = BlogImage::factory()->create(['user_id' => 'author-1']);
    $otherUserImg = BlogImage::factory()->create(['user_id' => 'stranger']);

    $publishedAt = Carbon::now()->subHour()->startOfSecond();

    $post = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $categoryA->id,
        'author_id' => 'author-1',
        'title' => 'Initial Title',
        'slug' => 'initial-slug',
        'body' => "Body with ![inline](/{$inline1->directory}/120.webp)",
        'featured_image_id' => $featured1->id,
        'published_at' => $publishedAt,
        'tags' => ['php'],
        'is_pinned' => true,
        'is_locked' => true,
    ]));

    expect($featured1->fresh()?->imageable_id)->toBe($post->id)
        ->and($inline1->fresh()?->imageable_id)->toBe($post->id);

    $update = app(UpdateBlogPostAction::class);

    // Rejects cross-user unattached featured image
    expect(fn () => $update($post, BlogPostInput::fromValidated([
        'category_id' => $categoryB->id,
        'author_id' => 'hijack-attempt',
        'title' => 'Updated Title',
        'body' => 'Clean body.',
        'featured_image_id' => $otherUserImg->id,
    ]), 'author-1'))->toThrow(BlogImageException::class);

    // Editor can update locked post, change slug/category/featured image, and preserve lifecycle fields
    Event::fake([BlogPostUpdated::class]);

    $updated = app(UpdateBlogPostAction::class)($post->fresh() ?? $post, BlogPostInput::fromValidated([
        'category_id' => $categoryB->id,
        'author_id' => 'different-author-ignored',
        'title' => 'Updated Title',
        'slug' => 'updated-slug',
        'excerpt' => 'Custom summary',
        'body' => 'Updated body removing inline image.',
        'featured_image_id' => $featured2->id,
        'tags' => ['laravel'],
        'is_pinned' => false,
        'is_locked' => false,
    ]), 'editor-1');

    expect($updated->author_id)->toBe('author-1')
        ->and($updated->category_id)->toBe($categoryB->id)
        ->and($updated->slug)->toBe('updated-slug')
        ->and($updated->excerpt)->toBe('Custom summary')
        ->and($updated->is_pinned)->toBeTrue()
        ->and($updated->is_locked)->toBeTrue()
        ->and($updated->published_at?->equalTo($publishedAt))->toBeTrue()
        ->and($featured1->fresh()?->imageable_id)->toBeNull()
        ->and($inline1->fresh()?->imageable_id)->toBeNull()
        ->and($featured2->fresh()?->imageable_id)->toBe($post->id)
        ->and($updated->tags->pluck('name')->all())->toBe(['laravel']);

    blogDatabaseHas('blog_slug_redirects', [
        'entity_type' => BlogSlugEntityType::Post->value,
        'entity_id' => $post->id,
        'old_slug' => 'initial-slug',
    ]);

    Event::assertDispatched(BlogPostUpdated::class, static fn (BlogPostUpdated $e): bool => $e->postId === $post->id
        && $e->categoryId === $categoryB->id
        && $e->actorId === 'editor-1'
        && $e->status === BlogContentStatus::Active);

    // Profanity introduced on edit puts post into PendingModeration, and clean edit does not auto-approve
    $moderated = $update($updated, BlogPostInput::fromValidated([
        'category_id' => $categoryB->id,
        'author_id' => 'author-1',
        'title' => 'Updated Title',
        'body' => 'Now mentions viagra spam.',
        'featured_image_id' => $featured2->id,
    ]), 'author-1');

    expect($moderated->status)->toBe(BlogContentStatus::PendingModeration);

    $stillPending = $update($moderated, BlogPostInput::fromValidated([
        'category_id' => $categoryB->id,
        'author_id' => 'author-1',
        'title' => 'Cleaned Title',
        'body' => 'Clean body again.',
        'featured_image_id' => $featured2->id,
    ]), 'author-1');

    expect($stillPending->status)->toBe(BlogContentStatus::PendingModeration);
});

it('publishes, schedules, unpublishes, pins, locks, toggles enabled, and records views idempotently', function (): void {
    $category = BlogCategory::factory()->create();
    $post = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Lifecycle Post',
        'body' => 'Body.',
    ]));

    $view = app(RecordBlogPostViewAction::class);

    // Scheduling draft does not award post_published yet
    $future = Carbon::now()->addDays(3)->startOfSecond();
    Event::fake([BlogPostPublished::class, BlogReputationAwarded::class]);
    $scheduled = app(PublishBlogPostAction::class)($post, 'author-1', $future);
    expect($scheduled->isScheduled())->toBeTrue()
        ->and($scheduled->first_published_awarded)->toBeFalse();
    Event::assertDispatched(BlogPostPublished::class);
    Event::assertNotDispatched(BlogReputationAwarded::class);

    // Idempotent publish with equal timestamp suppresses event
    Event::fake([BlogPostPublished::class]);
    app(PublishBlogPostAction::class)($scheduled, 'author-1', $future);
    Event::assertNotDispatched(BlogPostPublished::class);

    // Publishing now awards post_published once
    Event::fake([BlogPostPublished::class, BlogReputationAwarded::class]);
    $published = app(PublishBlogPostAction::class)($scheduled, 'author-1');
    expect($published->isPublished())->toBeTrue()
        ->and($published->first_published_awarded)->toBeTrue();
    Event::assertDispatched(BlogPostPublished::class);
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->action === 'post_published' && $e->points === 50);

    // Idempotent immediate publish suppresses event and reputation
    Event::fake([BlogPostPublished::class, BlogReputationAwarded::class]);
    app(PublishBlogPostAction::class)($published, 'author-1');
    Event::assertNotDispatched(BlogPostPublished::class);
    Event::assertNotDispatched(BlogReputationAwarded::class);

    // Unpublish clears published_at while preserving first_published_awarded; re-publish does not double-award
    Event::fake([BlogPostUnpublished::class]);
    $unpublished = app(UnpublishBlogPostAction::class)($published, 'author-1');
    expect($unpublished->published_at)->toBeNull()
        ->and($unpublished->first_published_awarded)->toBeTrue();
    Event::assertDispatched(BlogPostUnpublished::class);

    Event::fake([BlogPostUnpublished::class]);
    app(UnpublishBlogPostAction::class)($unpublished, 'author-1');
    Event::assertNotDispatched(BlogPostUnpublished::class);

    Event::fake([BlogPostPublished::class, BlogReputationAwarded::class]);
    app(PublishBlogPostAction::class)($unpublished, 'author-1');
    Event::assertDispatched(BlogPostPublished::class);
    Event::assertNotDispatched(BlogReputationAwarded::class);

    // Pin / Lock / Enable with idempotent suppression
    Event::fake([BlogPostPinned::class, BlogPostLocked::class, BlogPostEnabledToggled::class]);
    app(PinBlogPostAction::class)($published, 'mod-1', true);
    app(LockBlogPostAction::class)($published, 'mod-1', true);
    app(ToggleBlogPostEnabledAction::class)($published, 'mod-1', false);
    Event::assertDispatched(BlogPostPinned::class, static fn (BlogPostPinned $e): bool => $e->isPinned === true);
    Event::assertDispatched(BlogPostLocked::class, static fn (BlogPostLocked $e): bool => $e->isLocked === true);
    Event::assertDispatched(BlogPostEnabledToggled::class, static fn (BlogPostEnabledToggled $e): bool => $e->isEnabled === false);

    Event::fake([BlogPostPinned::class, BlogPostLocked::class, BlogPostEnabledToggled::class]);
    app(PinBlogPostAction::class)($published, 'mod-1', true);
    app(LockBlogPostAction::class)($published, 'mod-1', true);
    app(ToggleBlogPostEnabledAction::class)($published, 'mod-1', false);
    Event::assertNotDispatched(BlogPostPinned::class);
    Event::assertNotDispatched(BlogPostLocked::class);
    Event::assertNotDispatched(BlogPostEnabledToggled::class);

    // PublicAction RecordBlogPostViewAction
    $reflection = new ReflectionClass(RecordBlogPostViewAction::class);
    expect($reflection->getAttributes(PublicAction::class))->toHaveCount(1);

    $view($published);
    $view($published->id);
    expect($published->fresh()?->views_count)->toBe(2);
});

it('deletes a blog post, reverses awarded post_published points, purges polymorphic records and images, and rolls back cleanly', function (): void {
    $category = BlogCategory::factory()->create();
    $stored = app(Images::class)->store(postTestPngBytes(), 'image');
    $image = BlogImage::create([
        'user_id' => 'author-1',
        'disk' => $stored->disk,
        'directory' => $stored->directory,
        'preset' => $stored->preset,
        'width' => $stored->width,
        'height' => $stored->height,
    ]);

    $post = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Post to Delete',
        'body' => 'Body.',
        'featured_image_id' => $image->id,
        'published_at' => now()->subMinute(),
    ]));
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);
    BlogReaction::factory()->create(['reactable_type' => 'post', 'reactable_id' => $post->id]);
    BlogFlag::factory()->create(['flaggable_type' => 'comment', 'flaggable_id' => $comment->id, 'reason' => BlogFlagReason::Spam]);
    BlogSlugRedirect::create(['entity_type' => 'post', 'entity_id' => $post->id, 'old_slug' => 'old-post-slug']);

    $postId = $post->id;

    Event::fake([BlogPostDeleted::class, BlogReputationAwarded::class]);

    try {
        DB::transaction(function () use ($post): void {
            app(DeleteBlogPostAction::class)($post, 'mod-1');
            throw new RuntimeException('Rollback post delete');
        });
    } catch (RuntimeException) {
    }

    Event::assertNotDispatched(BlogPostDeleted::class);
    Event::assertNotDispatched(BlogReputationAwarded::class);
    $persistedPost = BlogPost::query()->findOrFail($postId);
    expect(Storage::disk('public')->exists("{$stored->directory}/{$stored->width}.webp"))->toBeTrue();

    expect(app(DeleteBlogPostAction::class)($persistedPost, 'mod-1'))->toBeTrue()
        ->and(BlogPost::query()->find($post->id))->toBeNull()
        ->and(BlogImage::query()->find($image->id))->toBeNull()
        ->and(BlogReaction::query()->count())->toBe(0)
        ->and(BlogFlag::query()->count())->toBe(0)
        ->and(BlogSlugRedirect::query()->count())->toBe(0)
        ->and(Storage::disk('public')->exists("{$stored->directory}/{$stored->width}.webp"))->toBeFalse();

    $sum = (int) BlogReputationLedger::query()->user('author-1')->sum('points');
    expect($sum)->toBe(0);

    blogDatabaseHas('blog_reputation_ledgers', [
        'user_id' => 'author-1',
        'points' => -50,
        'action' => 'post_deleted',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]);

    Event::assertDispatched(BlogPostDeleted::class, static fn (BlogPostDeleted $e): bool => $e->postId === $post->id
        && $e->categoryId === $category->id
        && $e->authorId === 'author-1'
        && $e->actorId === 'mod-1');
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->action === 'post_deleted' && $e->points === -50);
});

it('enforces authorization, suspension guards, and missing category errors across post actions', function (): void {
    $category = BlogCategory::factory()->create();
    $post = BlogPost::factory()->create(['category_id' => $category->id, 'author_id' => 'author-1']);

    BlogUserSuspension::create(['user_id' => 'suspended', 'reason' => 'Muted']);

    expect(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'suspended',
        'title' => 'Blocked',
        'body' => 'Body.',
    ])))->toThrow(UserSuspendedException::class)
        ->and(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
            'category_id' => 999999,
            'author_id' => 'clean-user',
            'title' => 'Missing Category',
            'body' => 'Body.',
        ])))->toThrow(BlogContentNotFoundException::class)
        ->and(fn () => app(UpdateBlogPostAction::class)($post, BlogPostInput::fromValidated([
            'category_id' => $category->id,
            'author_id' => 'suspended',
            'title' => 'Blocked Edit',
            'body' => 'Body.',
        ]), 'suspended'))->toThrow(UserSuspendedException::class)
        ->and(fn () => app(PublishBlogPostAction::class)($post, 'suspended'))
        ->toThrow(UserSuspendedException::class);

    // Creating a pinned/published post checks optional abilities too
    app()->bind(BlogAuthorizer::class, fn (): BlogAuthorizer => new class implements BlogAuthorizer
    {
        public function allows(BlogAuthorizationContext $context): bool
        {
            return $context->ability === BlogAbility::PostCreate;
        }
    });

    expect(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'clean-user',
        'title' => 'No Publish Perm',
        'body' => 'Body.',
        'published_at' => now(),
    ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
            'category_id' => $category->id,
            'author_id' => 'clean-user',
            'title' => 'No Pin Perm',
            'body' => 'Body.',
            'is_pinned' => true,
        ])))->toThrow(AuthorizationException::class);

    $recorder = new RecordingDenyAuthorizer;
    app()->instance(BlogAuthorizer::class, $recorder);

    expect(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'u1',
        'title' => 'Denied',
        'body' => 'Body.',
    ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateBlogPostAction::class)($post, BlogPostInput::fromValidated([
            'category_id' => $category->id,
            'author_id' => 'u1',
            'title' => 'Denied',
            'body' => 'Body.',
        ]), 'u1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteBlogPostAction::class)($post, 'u1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PublishBlogPostAction::class)($post, 'u1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UnpublishBlogPostAction::class)($post, 'u1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PinBlogPostAction::class)($post, 'u1', true))->toThrow(AuthorizationException::class)
        ->and(fn () => app(LockBlogPostAction::class)($post, 'u1', true))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ToggleBlogPostEnabledAction::class)($post, 'u1', false))->toThrow(AuthorizationException::class);

    $abilities = array_map(static fn ($ctx): BlogAbility => $ctx->ability, $recorder->contexts);
    expect($abilities)->toBe([
        BlogAbility::PostCreate,
        BlogAbility::PostUpdate,
        BlogAbility::PostDelete,
        BlogAbility::PostPublish,
        BlogAbility::PostPublish,
        BlogAbility::PostPin,
        BlogAbility::PostLock,
        BlogAbility::PostEnable,
    ]);
});
