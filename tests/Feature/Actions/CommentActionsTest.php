<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Studeo\Blog\Actions\CreateBlogCommentAction;
use Studeo\Blog\Actions\DeleteBlogCommentAction;
use Studeo\Blog\Actions\UpdateBlogCommentAction;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogCommentInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Events\BlogCommentCreated;
use Studeo\Blog\Events\BlogCommentDeleted;
use Studeo\Blog\Events\BlogCommentUpdated;
use Studeo\Blog\Events\BlogReputationAwarded;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\PostLockedException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Tests\Support\RecordingDenyAuthorizer;

it('creates active and auto-moderated comments, updates post comments_count, and awards comment_approved once', function (): void {
    $post = BlogPost::factory()->create(['comments_count' => 0]);

    Event::fake([BlogCommentCreated::class, BlogReputationAwarded::class]);
    $active = app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'commenter-1',
        'body' => 'Helpful post with two links: https://a.example.test https://b.example.test',
    ]));

    expect($active->status)->toBe(BlogContentStatus::Active)
        ->and($active->approved_at)->not->toBeNull()
        ->and($post->fresh()?->comments_count)->toBe(1);

    Event::assertDispatched(BlogCommentCreated::class, static fn (BlogCommentCreated $e): bool => $e->commentId === $active->id
        && $e->postId === $post->id
        && $e->authorId === 'commenter-1'
        && $e->status === BlogContentStatus::Active);
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->userId === 'commenter-1'
        && $e->action === 'comment_approved'
        && $e->points === 10
        && $e->referenceId === $active->id);

    Event::fake([BlogCommentCreated::class, BlogReputationAwarded::class]);
    $tooManyLinks = app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'commenter-2',
        'body' => 'Links: https://a.example.test https://b.example.test https://c.example.test',
    ]));

    $profane = app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'commenter-3',
        'body' => 'Check this viagra offer.',
    ]));

    expect($tooManyLinks->status)->toBe(BlogContentStatus::PendingModeration)
        ->and($tooManyLinks->approved_at)->toBeNull()
        ->and($profane->status)->toBe(BlogContentStatus::PendingModeration)
        ->and($post->fresh()?->comments_count)->toBe(1);

    Event::assertNotDispatched(BlogReputationAwarded::class);
});

it('enforces post lock, suspension, and missing post guards on comment creation and updates', function (): void {
    $openPost = BlogPost::factory()->create(['is_locked' => false]);
    $lockedPost = BlogPost::factory()->locked()->create();
    $commentOnLocked = BlogComment::factory()->create(['post_id' => $lockedPost->id]);

    BlogUserSuspension::create(['user_id' => 'suspended', 'reason' => 'Muted']);

    expect(fn () => app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $openPost->id,
        'author_id' => 'suspended',
        'body' => 'Blocked.',
    ])))->toThrow(UserSuspendedException::class)
        ->and(fn () => app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
            'post_id' => 999999,
            'author_id' => 'user-1',
            'body' => 'Missing post.',
        ])))->toThrow(BlogContentNotFoundException::class)
        ->and(fn () => app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
            'post_id' => $lockedPost->id,
            'author_id' => 'user-1',
            'body' => 'Locked post.',
        ])))->toThrow(PostLockedException::class, 'does not accept new comments')
        ->and(fn () => app(UpdateBlogCommentAction::class)($commentOnLocked, 'Edit on locked.', 'user-1'))
        ->toThrow(PostLockedException::class, 'existing comments cannot be edited')
        ->and(fn () => app(UpdateBlogCommentAction::class)(BlogComment::factory()->create(['post_id' => $openPost->id]), 'Suspended edit.', 'suspended'))
        ->toThrow(UserSuspendedException::class);
});

it('updates comments, re-filters active edits, adjusts counters, and deletes with reputation reversal and polymorphic purge', function (): void {
    $post = BlogPost::factory()->create(['comments_count' => 0]);

    $comment = app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'commenter-1',
        'body' => 'Clean initial comment.',
    ]));

    expect($post->fresh()?->comments_count)->toBe(1);

    Event::fake([BlogCommentUpdated::class]);
    $updated = app(UpdateBlogCommentAction::class)($comment, 'Edited clean comment.', 'commenter-1');
    expect($updated->status)->toBe(BlogContentStatus::Active)
        ->and($post->fresh()?->comments_count)->toBe(1);
    Event::assertDispatched(BlogCommentUpdated::class);

    // Introducing >2 links quarantines comment and decrements post.comments_count
    $moderated = app(UpdateBlogCommentAction::class)(
        $updated,
        'Spam https://1.example.test https://2.example.test https://3.example.test',
        'commenter-1',
    );
    expect($moderated->status)->toBe(BlogContentStatus::PendingModeration)
        ->and($post->fresh()?->comments_count)->toBe(0);

    // Clean edit never auto-approves PendingModeration
    $stillPending = app(UpdateBlogCommentAction::class)($moderated, 'Back to clean text.', 'commenter-1');
    expect($stillPending->status)->toBe(BlogContentStatus::PendingModeration)
        ->and($post->fresh()?->comments_count)->toBe(0);

    // Active comment deletion reverses comment_approved points, decrements counter, purges reactions/flags, and respects rollback
    $activeComment = app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'commenter-2',
        'body' => 'Second clean comment.',
    ]));
    BlogReaction::factory()->create(['reactable_type' => 'comment', 'reactable_id' => $activeComment->id]);
    BlogFlag::factory()->create(['flaggable_type' => 'comment', 'flaggable_id' => $activeComment->id, 'reason' => BlogFlagReason::Spam]);

    expect($post->fresh()?->comments_count)->toBe(1);

    $activeCommentId = $activeComment->id;
    Event::fake([BlogCommentDeleted::class, BlogReputationAwarded::class]);

    try {
        DB::transaction(function () use ($activeComment): void {
            app(DeleteBlogCommentAction::class)($activeComment, 'mod-1');
            throw new RuntimeException('Rollback comment delete');
        });
    } catch (RuntimeException) {
    }

    Event::assertNotDispatched(BlogCommentDeleted::class);
    Event::assertNotDispatched(BlogReputationAwarded::class);
    $persistedComment = BlogComment::query()->findOrFail($activeCommentId);
    expect($post->fresh()?->comments_count)->toBe(1);

    expect(app(DeleteBlogCommentAction::class)($persistedComment, 'mod-1'))->toBeTrue()
        ->and(BlogComment::query()->find($activeCommentId))->toBeNull()
        ->and($post->fresh()?->comments_count)->toBe(0)
        ->and(BlogReaction::query()->where('reactable_type', 'comment')->where('reactable_id', $activeCommentId)->count())->toBe(0)
        ->and(BlogFlag::query()->where('flaggable_type', 'comment')->where('flaggable_id', $activeCommentId)->count())->toBe(0)
        ->and((int) BlogReputationLedger::query()->user('commenter-2')->sum('points'))->toBe(0);

    Event::assertDispatched(BlogCommentDeleted::class, static fn (BlogCommentDeleted $e): bool => $e->commentId === $activeCommentId
        && $e->postId === $post->id
        && $e->authorId === 'commenter-2'
        && $e->actorId === 'mod-1');
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->action === 'comment_deleted' && $e->points === -10);
});

it('enforces explicit authorization on comment create, update, and delete actions', function (): void {
    $post = BlogPost::factory()->create();
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);

    $recorder = new RecordingDenyAuthorizer;
    app()->instance(BlogAuthorizer::class, $recorder);

    expect(fn () => app(CreateBlogCommentAction::class)(BlogCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'u1',
        'body' => 'Hello.',
    ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateBlogCommentAction::class)($comment, 'Updated.', 'u1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteBlogCommentAction::class)($comment, 'u1'))->toThrow(AuthorizationException::class);

    $abilities = array_map(static fn ($ctx): BlogAbility => $ctx->ability, $recorder->contexts);
    expect($abilities)->toBe([
        BlogAbility::CommentCreate,
        BlogAbility::CommentUpdate,
        BlogAbility::CommentDelete,
    ]);
});
