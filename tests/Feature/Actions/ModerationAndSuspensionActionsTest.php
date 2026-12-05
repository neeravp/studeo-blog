<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Studeo\Blog\Actions\FlagBlogContentAction;
use Studeo\Blog\Actions\ModerateBlogContentAction;
use Studeo\Blog\Actions\SuspendBlogUserAction;
use Studeo\Blog\Actions\UnsuspendBlogUserAction;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogFlagInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Events\BlogContentFlagged;
use Studeo\Blog\Events\BlogContentModerated;
use Studeo\Blog\Events\BlogReputationAwarded;
use Studeo\Blog\Events\BlogUserSuspended;
use Studeo\Blog\Events\BlogUserUnsuspended;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\DuplicateFlagException;
use Studeo\Blog\Exceptions\UnsupportedTargetTypeException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Tests\Support\RecordingDenyAuthorizer;

it('flags posts and comments, enforces duplicate unresolved checks, and quarantines only Active targets at threshold', function (): void {
    config()->set('blog.moderation.flag_threshold_for_quarantine', 2);

    $post = BlogPost::factory()->create(['comments_count' => 1]);
    $comment = BlogComment::factory()->create(['post_id' => $post->id, 'status' => BlogContentStatus::Active]);

    Event::fake([BlogContentFlagged::class]);

    $flag1 = app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'comment',
        'flaggable_id' => $comment->id,
        'reason' => BlogFlagReason::Spam,
        'notes' => 'Suspicious link',
    ]));

    expect($flag1->reason)->toBe(BlogFlagReason::Spam)
        ->and($comment->fresh()?->status)->toBe(BlogContentStatus::Active)
        ->and($post->fresh()?->comments_count)->toBe(1);

    Event::assertDispatched(BlogContentFlagged::class, static fn (BlogContentFlagged $e): bool => $e->flagId === $flag1->id
        && $e->quarantined === false);

    // Duplicate unresolved flag fails
    expect(fn () => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'comment',
        'flaggable_id' => $comment->id,
        'reason' => BlogFlagReason::Harassment,
    ])))->toThrow(DuplicateFlagException::class);

    // Threshold reached -> quarantines Active comment to Flagged and decrements post.comments_count
    Event::fake([BlogContentFlagged::class]);
    $flag2 = app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-2',
        'flaggable_type' => 'comment',
        'flaggable_id' => $comment->id,
        'reason' => BlogFlagReason::Inappropriate,
    ]));

    expect($comment->fresh()?->status)->toBe(BlogContentStatus::Flagged)
        ->and($post->fresh()?->comments_count)->toBe(0);
    Event::assertDispatched(BlogContentFlagged::class, static fn (BlogContentFlagged $e): bool => $e->flagId === $flag2->id
        && $e->quarantined === true);

    // PendingModeration target reaching threshold must NOT be overwritten to Flagged
    $pendingPost = BlogPost::factory()->pending()->create();
    app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $pendingPost->id,
        'reason' => BlogFlagReason::Spam,
    ]));
    Event::fake([BlogContentFlagged::class]);
    app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-2',
        'flaggable_type' => 'post',
        'flaggable_id' => $pendingPost->id,
        'reason' => BlogFlagReason::Spam,
    ]));

    expect($pendingPost->fresh()?->status)->toBe(BlogContentStatus::PendingModeration);
    Event::assertDispatched(BlogContentFlagged::class, static fn (BlogContentFlagged $e): bool => $e->quarantined === false);

    // Unsupported target, missing target, suspended user
    BlogUserSuspension::create(['user_id' => 'suspended', 'reason' => 'Abuse']);

    expect(fn () => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'category',
        'flaggable_id' => 1,
        'reason' => BlogFlagReason::Spam,
    ])))->toThrow(UnsupportedTargetTypeException::class)
        ->and(fn () => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
            'user_id' => 'reporter-1',
            'flaggable_type' => 'post',
            'flaggable_id' => 999999,
            'reason' => BlogFlagReason::Spam,
        ])))->toThrow(BlogContentNotFoundException::class)
        ->and(fn () => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
            'user_id' => 'suspended',
            'flaggable_type' => 'post',
            'flaggable_id' => $post->id,
            'reason' => BlogFlagReason::Spam,
        ])))->toThrow(UserSuspendedException::class);
});

it('moderates posts and comments, resolves flags, syncs counters, gates first-approval reputation, and suppresses no-op events', function (): void {
    $pendingPublished = BlogPost::factory()->pending()->create([
        'author_id' => 'post-author',
        'published_at' => now()->subMinute(),
        'comments_count' => 0,
    ]);
    $pendingDraft = BlogPost::factory()->pending()->draft()->create([
        'author_id' => 'draft-author',
    ]);
    $pendingComment = BlogComment::factory()->pending()->create([
        'post_id' => $pendingPublished->id,
        'author_id' => 'comment-author',
    ]);

    BlogFlag::factory()->create(['flaggable_type' => 'post', 'flaggable_id' => $pendingPublished->id, 'reason' => BlogFlagReason::Spam]);
    BlogFlag::factory()->create(['flaggable_type' => 'comment', 'flaggable_id' => $pendingComment->id, 'reason' => BlogFlagReason::Spam]);

    // Approving pending published post awards post_published once and resolves flags
    Event::fake([BlogContentModerated::class, BlogReputationAwarded::class]);
    $approvedPost = app(ModerateBlogContentAction::class)($pendingPublished, BlogContentStatus::Active, 'mod-1');
    expect($approvedPost)->toBeInstanceOf(BlogPost::class);
    assert($approvedPost instanceof BlogPost);

    expect($approvedPost->status)->toBe(BlogContentStatus::Active)
        ->and($approvedPost->approved_at)->not->toBeNull()
        ->and($approvedPost->first_published_awarded)->toBeTrue()
        ->and(BlogFlag::query()->where('flaggable_type', 'post')->where('flaggable_id', $pendingPublished->id)->unresolved()->count())->toBe(0)
        ->and((int) BlogReputationLedger::query()->user('post-author')->sum('points'))->toBe(50);

    Event::assertDispatched(BlogContentModerated::class, static fn (BlogContentModerated $e): bool => $e->contentType === 'post'
        && $e->contentId === $pendingPublished->id
        && $e->postId === $pendingPublished->id
        && $e->previousStatus === BlogContentStatus::PendingModeration
        && $e->status === BlogContentStatus::Active);
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->action === 'post_published' && $e->points === 50);

    // Approving pending draft does NOT award post_published yet
    Event::fake([BlogContentModerated::class, BlogReputationAwarded::class]);
    $approvedDraft = app(ModerateBlogContentAction::class)($pendingDraft, BlogContentStatus::Active, 'mod-1');
    expect($approvedDraft)->toBeInstanceOf(BlogPost::class);
    assert($approvedDraft instanceof BlogPost);
    expect($approvedDraft->status)->toBe(BlogContentStatus::Active)
        ->and($approvedDraft->first_published_awarded)->toBeFalse();
    Event::assertNotDispatched(BlogReputationAwarded::class);

    // Approving pending comment increments post.comments_count and awards comment_approved once
    Event::fake([BlogContentModerated::class, BlogReputationAwarded::class]);
    $approvedComment = app(ModerateBlogContentAction::class)($pendingComment, BlogContentStatus::Active, 'mod-1');
    expect($approvedComment->status)->toBe(BlogContentStatus::Active)
        ->and($pendingPublished->fresh()?->comments_count)->toBe(1)
        ->and((int) BlogReputationLedger::query()->user('comment-author')->sum('points'))->toBe(10);

    Event::assertDispatched(BlogContentModerated::class, static fn (BlogContentModerated $e): bool => $e->contentType === 'comment'
        && $e->contentId === $pendingComment->id
        && $e->postId === $pendingPublished->id);
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->action === 'comment_approved' && $e->points === 10);

    // No-op transition with zero unresolved flags suppresses BlogContentModerated
    Event::fake([BlogContentModerated::class]);
    app(ModerateBlogContentAction::class)($approvedComment, BlogContentStatus::Active, 'mod-1');
    Event::assertNotDispatched(BlogContentModerated::class);

    // Moving active comment to Spam decrements post.comments_count; re-approving adjusts counter without double reputation
    app(ModerateBlogContentAction::class)($approvedComment, BlogContentStatus::Spam, 'mod-1');
    expect($pendingPublished->fresh()?->comments_count)->toBe(0);

    Event::fake([BlogReputationAwarded::class]);
    app(ModerateBlogContentAction::class)($approvedComment, BlogContentStatus::Active, 'mod-1');
    expect($pendingPublished->fresh()?->comments_count)->toBe(1)
        ->and((int) BlogReputationLedger::query()->user('comment-author')->sum('points'))->toBe(10);
    Event::assertNotDispatched(BlogReputationAwarded::class);
});

it('suspends and unsuspends users idempotently with rollback safety', function (): void {
    $until = Carbon::now()->addDays(5)->startOfSecond();

    Event::fake([BlogUserSuspended::class, BlogUserUnsuspended::class]);
    $suspension = app(SuspendBlogUserAction::class)('bad-user', 'Spam links', 'mod-1', $until);

    expect($suspension->user_id)->toBe('bad-user')
        ->and($suspension->reason)->toBe('Spam links')
        ->and($suspension->suspended_until?->equalTo($until))->toBeTrue();

    Event::assertDispatched(BlogUserSuspended::class, static fn (BlogUserSuspended $e): bool => $e->suspensionId === $suspension->id
        && $e->userId === 'bad-user'
        && $e->actorId === 'mod-1'
        && $e->reason === 'Spam links'
        && $e->suspendedUntil === $until->toIso8601String());

    // Permanent upsert overwrites reason and sets suspended_until null
    $permanent = app(SuspendBlogUserAction::class)('bad-user', 'Repeated abuse', 'mod-2');
    expect($permanent->id)->toBe($suspension->id)
        ->and($permanent->suspended_until)->toBeNull()
        ->and(BlogUserSuspension::query()->where('user_id', 'bad-user')->count())->toBe(1);

    // Rollback of unsuspend preserves suspension and suppresses event
    Event::fake([BlogUserUnsuspended::class]);
    try {
        DB::transaction(function (): void {
            app(UnsuspendBlogUserAction::class)('bad-user', 'mod-2');
            throw new RuntimeException('Rollback unsuspend');
        });
    } catch (RuntimeException) {
    }
    Event::assertNotDispatched(BlogUserUnsuspended::class);
    expect(BlogUserSuspension::query()->where('user_id', 'bad-user')->active()->exists())->toBeTrue();

    // Real unsuspend lifts suspension and second call is idempotent no-op
    expect(app(UnsuspendBlogUserAction::class)('bad-user', 'mod-2'))->toBeTrue();
    Event::assertDispatched(BlogUserUnsuspended::class, static fn (BlogUserUnsuspended $e): bool => $e->userId === 'bad-user' && $e->actorId === 'mod-2');

    Event::fake([BlogUserUnsuspended::class]);
    expect(app(UnsuspendBlogUserAction::class)('bad-user', 'mod-2'))->toBeFalse();
    Event::assertNotDispatched(BlogUserUnsuspended::class);
});

it('enforces explicit authorization across flag, moderate, suspend, and unsuspend actions', function (): void {
    $post = BlogPost::factory()->create();
    $comment = BlogComment::factory()->create(['post_id' => $post->id]);

    $recorder = new RecordingDenyAuthorizer;
    app()->instance(BlogAuthorizer::class, $recorder);

    expect(fn () => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
        'user_id' => 'u1',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => BlogFlagReason::Spam,
    ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(FlagBlogContentAction::class)(BlogFlagInput::fromValidated([
            'user_id' => 'u1',
            'flaggable_type' => 'comment',
            'flaggable_id' => $comment->id,
            'reason' => BlogFlagReason::Spam,
        ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ModerateBlogContentAction::class)($post, BlogContentStatus::Active, 'u1'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ModerateBlogContentAction::class)($comment, BlogContentStatus::Active, 'u1'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SuspendBlogUserAction::class)('target-user', 'Spam', 'u1'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(UnsuspendBlogUserAction::class)('target-user', 'u1'))
        ->toThrow(AuthorizationException::class);

    $abilities = array_map(static fn ($ctx): BlogAbility => $ctx->ability, $recorder->contexts);
    expect($abilities)->toBe([
        BlogAbility::PostFlag,
        BlogAbility::CommentFlag,
        BlogAbility::PostModerate,
        BlogAbility::CommentModerate,
        BlogAbility::UserSuspend,
        BlogAbility::UserSuspend,
    ]);
});
