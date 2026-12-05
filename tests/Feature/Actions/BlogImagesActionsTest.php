<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Actions\CreateBlogPostAction;
use Studeo\Blog\Actions\DeleteBlogPostAction;
use Studeo\Blog\Actions\PruneOrphanedBlogImagesAction;
use Studeo\Blog\Actions\UpdateBlogPostAction;
use Studeo\Blog\Actions\UploadBlogImageAction;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogPostInput;
use Studeo\Blog\Data\BlogUploadedImageData;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogImageUploaded;
use Studeo\Blog\Exceptions\BlogImageException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Support\PublicAction;

function blogImageTestPngBytes(int $width = 160, int $height = 120): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#2563eb'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

/**
 * @param  list<BlogAbility>  $abilities
 */
function bindBlogImageAbilities(array $abilities): void
{
    app()->bind(BlogAuthorizer::class, fn (): BlogAuthorizer => new class($abilities) implements BlogAuthorizer
    {
        /**
         * @param  list<BlogAbility>  $abilities
         */
        public function __construct(private readonly array $abilities) {}

        public function allows(BlogAuthorizationContext $context): bool
        {
            return in_array($context->ability, $this->abilities, true);
        }
    });
}

beforeEach(function (): void {
    Storage::fake('public');
});

it('uploads a blog image via studeo/images, stores an unattached BlogImage row, and dispatches BlogImageUploaded post-commit', function (): void {
    Event::fake([BlogImageUploaded::class]);

    $result = app(UploadBlogImageAction::class)(blogImageTestPngBytes(160, 120), 'author-1');

    expect($result)->toBeInstanceOf(BlogUploadedImageData::class)
        ->and($result->directory)->toStartWith('images/')
        ->and($result->preset)->toBe('image')
        ->and($result->width)->toBe(160)
        ->and($result->height)->toBe(120)
        ->and($result->url)->toContain("{$result->directory}/160.webp")
        ->and($result->srcset)->toContain("{$result->directory}/160.webp 160w")
        ->and(Storage::disk('public')->exists("{$result->directory}/160.webp"))->toBeTrue();

    $record = BlogImage::query()->findOrFail($result->id);

    expect($record->user_id)->toBe('author-1')
        ->and($record->disk)->toBe('public')
        ->and($record->directory)->toBe($result->directory)
        ->and($record->imageable_type)->toBeNull()
        ->and($record->imageable_id)->toBeNull();

    Event::assertDispatched(BlogImageUploaded::class, static fn (BlogImageUploaded $e): bool => $e->imageId === $record->id
        && $e->userId === 'author-1'
        && $e->directory === $result->directory
        && $e->preset === 'image'
        && $e->width === 160
        && $e->height === 120);
});

it('suppresses BlogImageUploaded and rolls back DB rows when enclosing transaction rolls back', function (): void {
    Event::fake([BlogImageUploaded::class]);

    try {
        DB::transaction(function (): void {
            app(UploadBlogImageAction::class)(blogImageTestPngBytes(), 'author-1');

            throw new RuntimeException('Rollback upload');
        });
    } catch (RuntimeException) {
    }

    expect(BlogImage::query()->count())->toBe(0);
    Event::assertNotDispatched(BlogImageUploaded::class);
});

it('allows image upload with PostCreate or PostUpdate and denies actors lacking authoring abilities', function (): void {
    foreach ([BlogAbility::PostCreate, BlogAbility::PostUpdate] as $ability) {
        bindBlogImageAbilities([$ability]);
        $uploaded = app(UploadBlogImageAction::class)(blogImageTestPngBytes(), 'author-1');
        expect($uploaded->id)->toBeGreaterThan(0);
    }

    bindBlogImageAbilities([BlogAbility::PostReact]);

    expect(fn () => app(UploadBlogImageAction::class)(blogImageTestPngBytes(), 'author-1'))
        ->toThrow(AuthorizationException::class);
});

it('rejects uploads when disabled, suspended, or given non-image bytes without leaving orphan files or rows', function (): void {
    config()->set('blog.images.enabled', false);

    expect(fn () => app(UploadBlogImageAction::class)(blogImageTestPngBytes(), 'author-1'))
        ->toThrow(BlogImageException::class);

    config()->set('blog.images.enabled', true);

    BlogUserSuspension::create(['user_id' => 'suspended-user', 'reason' => 'Abuse']);

    expect(fn () => app(UploadBlogImageAction::class)(blogImageTestPngBytes(), 'suspended-user'))
        ->toThrow(UserSuspendedException::class);

    expect(fn () => app(UploadBlogImageAction::class)('<svg><script>alert(1)</script></svg>', 'author-1'))
        ->toThrow(BlogImageException::class);

    expect(BlogImage::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('reconciles uploaded featured and inline images across post create, update, and delete', function (): void {
    $category = BlogCategory::factory()->create();

    $featured = app(UploadBlogImageAction::class)(blogImageTestPngBytes(120, 90), 'author-1');
    $inline1 = app(UploadBlogImageAction::class)(blogImageTestPngBytes(120, 90), 'author-1');
    $inline2 = app(UploadBlogImageAction::class)(blogImageTestPngBytes(120, 90), 'author-1');
    $otherUserImg = app(UploadBlogImageAction::class)(blogImageTestPngBytes(120, 90), 'author-2');

    // Reject hijacked featured image on create
    expect(fn () => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Hijack attempt',
        'body' => 'Body.',
        'featured_image_id' => $otherUserImg->id,
    ])))->toThrow(BlogImageException::class);

    $post = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Post with real uploaded images',
        'body' => "Inline ![one]({$inline1->url}) and stolen ![two]({$otherUserImg->url})",
        'featured_image_id' => $featured->id,
    ]));

    expect(BlogImage::query()->findOrFail($featured->id)->imageable_id)->toBe($post->id)
        ->and(BlogImage::query()->findOrFail($inline1->id)->imageable_id)->toBe($post->id)
        ->and(BlogImage::query()->findOrFail($otherUserImg->id)->imageable_id)->toBeNull();

    // Update: swap inline1 -> inline2 while preserving featured
    app(UpdateBlogPostAction::class)($post, BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Updated post images',
        'body' => "Inline ![new]({$inline2->url})",
        'featured_image_id' => $featured->id,
    ]), 'author-1');

    expect(BlogImage::query()->findOrFail($featured->id)->imageable_id)->toBe($post->id)
        ->and(BlogImage::query()->findOrFail($inline1->id)->imageable_id)->toBeNull()
        ->and(BlogImage::query()->findOrFail($inline2->id)->imageable_id)->toBe($post->id);

    // Delete post: purges remaining attached images from DB and disk post-commit
    app(DeleteBlogPostAction::class)(BlogPost::query()->findOrFail($post->id), 'author-1');

    expect(BlogImage::query()->find($featured->id))->toBeNull()
        ->and(BlogImage::query()->find($inline2->id))->toBeNull()
        ->and(Storage::disk('public')->exists("{$featured->directory}/120.webp"))->toBeFalse()
        ->and(Storage::disk('public')->exists("{$inline2->directory}/120.webp"))->toBeFalse()
        ->and(Storage::disk('public')->exists("{$inline1->directory}/120.webp"))->toBeTrue();
});

it('prunes expired unattached draft images via PublicAction while preserving recent drafts, attached images, and rolled-back runs', function (): void {
    $reflection = new ReflectionClass(PruneOrphanedBlogImagesAction::class);
    expect($reflection->getAttributes(PublicAction::class))->toHaveCount(1);

    $category = BlogCategory::factory()->create();

    $attached = app(UploadBlogImageAction::class)(blogImageTestPngBytes(120, 90), 'author-1');
    app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Attached image stays forever',
        'body' => "![keep]({$attached->url})",
    ]));
    BlogImage::query()->whereKey($attached->id)->update(['updated_at' => now()->subDays(10)]);

    $staleOrphan = app(UploadBlogImageAction::class)(blogImageTestPngBytes(120, 90), 'author-1');
    BlogImage::query()->whereKey($staleOrphan->id)->update(['updated_at' => now()->subHours(30)]);

    $freshOrphan = app(UploadBlogImageAction::class)(blogImageTestPngBytes(120, 90), 'author-1');

    // Rollback preserves stale orphan on disk and DB
    try {
        DB::transaction(function (): void {
            app(PruneOrphanedBlogImagesAction::class)();
            throw new RuntimeException('Rollback prune');
        });
    } catch (RuntimeException) {
    }

    expect(BlogImage::query()->find($staleOrphan->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$staleOrphan->directory}/120.webp"))->toBeTrue();

    $pruned = app(PruneOrphanedBlogImagesAction::class)();

    expect($pruned)->toBe(1)
        ->and(BlogImage::query()->find($staleOrphan->id))->toBeNull()
        ->and(Storage::disk('public')->exists("{$staleOrphan->directory}/120.webp"))->toBeFalse()
        ->and(BlogImage::query()->find($attached->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$attached->directory}/120.webp"))->toBeTrue()
        ->and(BlogImage::query()->find($freshOrphan->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$freshOrphan->directory}/120.webp"))->toBeTrue();
});
