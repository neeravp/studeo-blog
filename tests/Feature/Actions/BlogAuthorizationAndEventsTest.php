<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Studeo\Blog\Actions\AwardBlogReputationPointsAction;
use Studeo\Blog\Actions\CreateBlogCommentAction;
use Studeo\Blog\Actions\CreateBlogPostAction;
use Studeo\Blog\Actions\DeleteBlogCategoryAction;
use Studeo\Blog\Actions\DeleteBlogCommentAction;
use Studeo\Blog\Actions\DeleteBlogPostAction;
use Studeo\Blog\Actions\DeleteBlogTagAction;
use Studeo\Blog\Actions\FlagBlogContentAction;
use Studeo\Blog\Actions\LockBlogPostAction;
use Studeo\Blog\Actions\ModerateBlogContentAction;
use Studeo\Blog\Actions\PinBlogCategoryAction;
use Studeo\Blog\Actions\PinBlogPostAction;
use Studeo\Blog\Actions\PruneOrphanedBlogImagesAction;
use Studeo\Blog\Actions\PublishBlogPostAction;
use Studeo\Blog\Actions\RecordBlogPostViewAction;
use Studeo\Blog\Actions\SaveBlogCategoryAction;
use Studeo\Blog\Actions\SaveBlogTagAction;
use Studeo\Blog\Actions\SuspendBlogUserAction;
use Studeo\Blog\Actions\ToggleBlogCategoryEnabledAction;
use Studeo\Blog\Actions\ToggleBlogPostEnabledAction;
use Studeo\Blog\Actions\ToggleBlogReactionAction;
use Studeo\Blog\Actions\UnpublishBlogPostAction;
use Studeo\Blog\Actions\UnsuspendBlogUserAction;
use Studeo\Blog\Actions\UpdateBlogCommentAction;
use Studeo\Blog\Actions\UpdateBlogPostAction;
use Studeo\Blog\Actions\UploadBlogImageAction;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogCategoryInput;
use Studeo\Blog\Data\BlogCommentInput;
use Studeo\Blog\Data\BlogFlagInput;
use Studeo\Blog\Data\BlogPostInput;
use Studeo\Blog\Data\BlogReactionInput;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Data\BlogTagInput;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Events\BlogCategoryDeleted;
use Studeo\Blog\Events\BlogCategoryEnabledToggled;
use Studeo\Blog\Events\BlogCategoryPinned;
use Studeo\Blog\Events\BlogCategorySaved;
use Studeo\Blog\Events\BlogCommentCreated;
use Studeo\Blog\Events\BlogCommentDeleted;
use Studeo\Blog\Events\BlogCommentUpdated;
use Studeo\Blog\Events\BlogContentFlagged;
use Studeo\Blog\Events\BlogContentModerated;
use Studeo\Blog\Events\BlogImageUploaded;
use Studeo\Blog\Events\BlogPostCreated;
use Studeo\Blog\Events\BlogPostDeleted;
use Studeo\Blog\Events\BlogPostEnabledToggled;
use Studeo\Blog\Events\BlogPostLocked;
use Studeo\Blog\Events\BlogPostPinned;
use Studeo\Blog\Events\BlogPostPublished;
use Studeo\Blog\Events\BlogPostUnpublished;
use Studeo\Blog\Events\BlogPostUpdated;
use Studeo\Blog\Events\BlogReactionToggled;
use Studeo\Blog\Events\BlogReputationAwarded;
use Studeo\Blog\Events\BlogTagDeleted;
use Studeo\Blog\Events\BlogTagSaved;
use Studeo\Blog\Events\BlogUserSuspended;
use Studeo\Blog\Events\BlogUserUnsuspended;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Support\PublicAction;
use Studeo\Blog\Tests\Support\RecordingDenyAuthorizer;

/**
 * @return list<class-string>
 */
function blogEventClasses(): array
{
    return [
        BlogCategoryDeleted::class,
        BlogCategoryEnabledToggled::class,
        BlogCategoryPinned::class,
        BlogCategorySaved::class,
        BlogCommentCreated::class,
        BlogCommentDeleted::class,
        BlogCommentUpdated::class,
        BlogContentFlagged::class,
        BlogContentModerated::class,
        BlogImageUploaded::class,
        BlogPostCreated::class,
        BlogPostDeleted::class,
        BlogPostEnabledToggled::class,
        BlogPostLocked::class,
        BlogPostPinned::class,
        BlogPostPublished::class,
        BlogPostUnpublished::class,
        BlogPostUpdated::class,
        BlogReactionToggled::class,
        BlogReputationAwarded::class,
        BlogTagDeleted::class,
        BlogTagSaved::class,
        BlogUserSuspended::class,
        BlogUserUnsuspended::class,
    ];
}

/**
 * @return list<class-string>
 */
function blogActionClasses(): array
{
    return [
        AwardBlogReputationPointsAction::class,
        CreateBlogCommentAction::class,
        CreateBlogPostAction::class,
        DeleteBlogCategoryAction::class,
        DeleteBlogCommentAction::class,
        DeleteBlogPostAction::class,
        DeleteBlogTagAction::class,
        FlagBlogContentAction::class,
        LockBlogPostAction::class,
        ModerateBlogContentAction::class,
        PinBlogCategoryAction::class,
        PinBlogPostAction::class,
        PruneOrphanedBlogImagesAction::class,
        PublishBlogPostAction::class,
        RecordBlogPostViewAction::class,
        SaveBlogCategoryAction::class,
        SaveBlogTagAction::class,
        SuspendBlogUserAction::class,
        ToggleBlogCategoryEnabledAction::class,
        ToggleBlogPostEnabledAction::class,
        ToggleBlogReactionAction::class,
        UnpublishBlogPostAction::class,
        UnsuspendBlogUserAction::class,
        UpdateBlogCommentAction::class,
        UpdateBlogPostAction::class,
        UploadBlogImageAction::class,
    ];
}

function matrixPngBytes(): string
{
    $image = new Imagick;
    $image->newImage(100, 80, new ImagickPixel('#0ea5e9'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

beforeEach(function (): void {
    Storage::fake('public');
});

it('declares all 24 domain events as final readonly scalar or enum payloads without Eloquent models', function (): void {
    $expected = blogEventClasses();
    sort($expected);

    $root = dirname(__DIR__, 3);
    $discovered = [];

    foreach (glob("{$root}/Events/*.php") ?: [] as $file) {
        $basename = basename($file, '.php');
        $className = "Studeo\\Blog\\Events\\{$basename}";
        expect(class_exists($className))->toBeTrue();
        /** @var class-string $className */
        $discovered[] = $className;
        $reflection = new ReflectionClass($className);

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue();

        foreach ($reflection->getProperties() as $property) {
            $type = $property->getType();
            expect($type)->toBeInstanceOf(ReflectionNamedType::class);
            /** @var ReflectionNamedType $type */
            $typeName = $type->getName();
            $isScalar = in_array($typeName, ['int', 'string', 'bool'], true);
            $isBlogEnum = enum_exists($typeName) && str_starts_with($typeName, 'Studeo\\Blog\\Enums\\');

            expect($isScalar || $isBlogEnum)->toBeTrue()
                ->and(is_a($typeName, Model::class, true))->toBeFalse()
                ->and(is_a($typeName, DateTimeInterface::class, true))->toBeFalse();
        }
    }

    sort($discovered);
    expect($discovered)->toBe($expected);
});

it('registers all 26 mutating actions cleanly split into 23 authorized actions and 3 PublicAction actions', function (): void {
    $expected = blogActionClasses();
    sort($expected);

    $root = dirname(__DIR__, 3);
    $discovered = [];
    $publicActions = [];

    foreach (glob("{$root}/Actions/*.php") ?: [] as $file) {
        $basename = basename($file, '.php');
        $className = "Studeo\\Blog\\Actions\\{$basename}";
        expect(class_exists($className))->toBeTrue();
        /** @var class-string $className */
        $discovered[] = $className;
        $reflection = new ReflectionClass($className);

        if ($reflection->getAttributes(PublicAction::class) !== []) {
            $publicActions[] = $className;
        }
    }

    sort($discovered);
    sort($publicActions);

    expect($discovered)->toBe($expected)
        ->and($publicActions)->toBe([
            AwardBlogReputationPointsAction::class,
            PruneOrphanedBlogImagesAction::class,
            RecordBlogPostViewAction::class,
        ]);

    // Verify all 23 non-PublicAction classes deny unauthorized actors via BlogAuthorizer
    $category = BlogCategory::factory()->create();
    $tag = BlogTag::factory()->create();
    $post = BlogPost::factory()->create(['category_id' => $category->id]);
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);

    $recorder = new RecordingDenyAuthorizer;
    app()->instance(BlogAuthorizer::class, $recorder);

    $invocations = [
        static fn (): mixed => app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated(['name' => 'A']), 'u1'),
        static fn (): mixed => app(DeleteBlogCategoryAction::class)($category, 'u1'),
        static fn (): mixed => app(PinBlogCategoryAction::class)($category, 'u1', true),
        static fn (): mixed => app(ToggleBlogCategoryEnabledAction::class)($category, 'u1', false),
        static fn (): mixed => app(SaveBlogTagAction::class)(BlogTagInput::fromValidated(['name' => 'T']), 'u1'),
        static fn (): mixed => app(DeleteBlogTagAction::class)($tag, 'u1'),
        static fn (): mixed => app(CreateBlogPostAction::class)(BlogPostInput::fromValidated(['category_id' => $category->id, 'author_id' => 'u1', 'title' => 'P', 'body' => 'B'])),
        static fn (): mixed => app(UpdateBlogPostAction::class)($post, BlogPostInput::fromValidated(['category_id' => $category->id, 'author_id' => 'u1', 'title' => 'P', 'body' => 'B']), 'u1'),
        static fn (): mixed => app(DeleteBlogPostAction::class)($post, 'u1'),
        static fn (): mixed => app(PublishBlogPostAction::class)($post, 'u1'),
        static fn (): mixed => app(UnpublishBlogPostAction::class)($post, 'u1'),
        static fn (): mixed => app(PinBlogPostAction::class)($post, 'u1', true),
        static fn (): mixed => app(LockBlogPostAction::class)($post, 'u1', true),
        static fn (): mixed => app(ToggleBlogPostEnabledAction::class)($post, 'u1', false),
        static fn (): mixed => app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated(['post_id' => $post->id, 'author_id' => 'u1', 'body' => 'C'])),
        static fn (): mixed => app(UpdateBlogCommentAction::class)($comment, 'C2', 'u1'),
        static fn (): mixed => app(DeleteBlogCommentAction::class)($comment, 'u1'),
        static fn (): mixed => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated(['user_id' => 'u1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => BlogReactionType::Like])),
        static fn (): mixed => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated(['user_id' => 'u1', 'flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => BlogFlagReason::Spam])),
        static fn (): mixed => app(ModerateBlogContentAction::class)($post, BlogContentStatus::Active, 'u1'),
        static fn (): mixed => app(SuspendBlogUserAction::class)('u2', 'Abuse', 'u1'),
        static fn (): mixed => app(UnsuspendBlogUserAction::class)('u2', 'u1'),
        static fn (): mixed => app(UploadBlogImageAction::class)(matrixPngBytes(), 'u1'),
    ];

    foreach ($invocations as $invoke) {
        expect($invoke)->toThrow(AuthorizationException::class);
    }
});

it('dispatches all 24 domain events post-commit and suppresses events on rollbacks, failures, and no-ops', function (): void {
    Event::fake(blogEventClasses());

    $category = app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated(['name' => 'Cat', 'slug' => 'cat']), 'admin-1');
    app(PinBlogCategoryAction::class)($category, 'admin-1', true);
    app(ToggleBlogCategoryEnabledAction::class)($category, 'admin-1', false);
    $tag = app(SaveBlogTagAction::class)(BlogTagInput::fromValidated(['name' => 'Tag', 'slug' => 'tag']), 'admin-1');
    app(UploadBlogImageAction::class)(matrixPngBytes(), 'author-1');
    $post = app(CreateBlogPostAction::class)(BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Post',
        'body' => 'Clean body.',
    ]));
    app(UpdateBlogPostAction::class)($post, BlogPostInput::fromValidated([
        'category_id' => $category->id,
        'author_id' => 'author-1',
        'title' => 'Post Updated',
        'body' => 'Clean body updated.',
    ]), 'author-1');
    app(PublishBlogPostAction::class)($post, 'author-1');
    app(PinBlogPostAction::class)($post, 'mod-1', true);
    app(LockBlogPostAction::class)($post, 'mod-1', true);
    app(LockBlogPostAction::class)($post, 'mod-1', false);
    app(ToggleBlogPostEnabledAction::class)($post, 'mod-1', false);
    $comment = app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'commenter-1',
        'body' => 'Comment.',
    ]));
    app(UpdateBlogCommentAction::class)($comment, 'Comment edited.', 'commenter-1');
    app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Like,
    ]));
    app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'comment',
        'flaggable_id' => $comment->id,
        'reason' => BlogFlagReason::Spam,
    ]));
    app(ModerateBlogContentAction::class)($comment, BlogContentStatus::Flagged, 'mod-1');
    app(SuspendBlogUserAction::class)('bad-1', 'Abuse', 'mod-1');
    app(UnsuspendBlogUserAction::class)('bad-1', 'mod-1');
    app(UnpublishBlogPostAction::class)($post, 'author-1');
    app(DeleteBlogCommentAction::class)($comment, 'mod-1');
    app(DeleteBlogPostAction::class)($post, 'mod-1');
    app(DeleteBlogTagAction::class)($tag, 'admin-1');
    app(DeleteBlogCategoryAction::class)($category, 'admin-1');

    foreach (blogEventClasses() as $eventClass) {
        Event::assertDispatched($eventClass);
    }

    // Rollback & no-op suppression check
    $freshCategory = BlogCategory::factory()->create(['is_pinned' => true]);
    $freshPost = BlogPost::factory()->create(['category_id' => $freshCategory->id, 'is_pinned' => true]);

    Event::fake(blogEventClasses());

    try {
        DB::transaction(function () use ($freshCategory): void {
            app(SaveBlogCategoryAction::class)(BlogCategoryInput::fromValidated(['name' => 'Rolled Back']), 'admin');
            app(PinBlogCategoryAction::class)($freshCategory, 'admin', false);
            throw new RuntimeException('Force rollback');
        });
    } catch (RuntimeException) {
    }

    app(PinBlogPostAction::class)($freshPost, 'mod-1', true);
    app(AwardBlogReputationPointsAction::class)(BlogReputationPointInput::fromValidated([
        'user_id' => 'u-zero',
        'points' => 0,
        'action' => 'no_op',
    ]));

    foreach (blogEventClasses() as $eventClass) {
        Event::assertNotDispatched($eventClass);
    }
});
