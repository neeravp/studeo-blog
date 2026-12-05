<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Studeo\Blog\Actions\AwardBlogReputationPointsAction;
use Studeo\Blog\Actions\ToggleBlogReactionAction;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogReactionInput;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Events\BlogReactionToggled;
use Studeo\Blog\Events\BlogReputationAwarded;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\SelfReactionNotAllowedException;
use Studeo\Blog\Exceptions\UnsupportedTargetTypeException;
use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Support\PublicAction;
use Studeo\Blog\Tests\Support\RecordingDenyAuthorizer;

it('toggles vote and bookmark reactions independently with counters, like_given, and cap-neutral reversals', function (): void {
    $post = BlogPost::factory()->create(['author_id' => 'post-author']);
    $comment = BlogComment::factory()->create(['post_id' => $post->id, 'author_id' => 'comment-author']);

    // Like post -> +5 to author, +1 like_given to voter
    Event::fake([BlogReactionToggled::class, BlogReputationAwarded::class]);
    $added = app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Like,
    ]));

    expect($added->action)->toBe('added')
        ->and($added->reaction)->not->toBeNull()
        ->and($post->fresh()?->likes_count)->toBe(1)
        ->and((int) BlogReputationLedger::query()->user('post-author')->sum('points'))->toBe(5)
        ->and((int) BlogReputationLedger::query()->user('voter-1')->sum('points'))->toBe(1);

    Event::assertDispatched(BlogReactionToggled::class, static fn (BlogReactionToggled $e): bool => $e->action === 'added' && $e->scope === 'vote');
    Event::assertDispatched(BlogReputationAwarded::class, static fn (BlogReputationAwarded $e): bool => $e->userId === 'voter-1' && $e->action === 'like_given');

    // Independent bookmark alongside existing vote
    $bookmarked = app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Bookmark,
    ]));

    expect($bookmarked->action)->toBe('added')
        ->and($post->fresh()?->likes_count)->toBe(1)
        ->and($post->fresh()?->bookmarks_count)->toBe(1);

    // Switch Like -> Dislike
    $switched = app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Dislike,
    ]));

    expect($switched->action)->toBe('switched')
        ->and($post->fresh()?->likes_count)->toBe(0)
        ->and($post->fresh()?->dislikes_count)->toBe(1)
        ->and((int) BlogReputationLedger::query()->user('post-author')->sum('points'))->toBe(-2)
        ->and((int) BlogReputationLedger::query()->user('voter-1')->sum('points'))->toBe(0);

    // Fill post-author's daily cap (5 already gained from like_received -> cap_fill gets 5, sum = -2 + 5 = 3),
    // then remove Dislike -> cap-neutral +2 reversal still succeeds (sum = 5)
    config()->set('blog.reputation.daily_cap', 10);
    app(AwardBlogReputationPointsAction::class)(BlogReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'points' => 10,
        'action' => 'cap_fill',
    ]));

    expect((int) BlogReputationLedger::query()->user('post-author')->sum('points'))->toBe(3);

    $removed = app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'voter-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Dislike,
    ]));

    expect($removed->action)->toBe('removed')
        ->and($removed->reaction)->toBeNull()
        ->and($post->fresh()?->dislikes_count)->toBe(0)
        ->and((int) BlogReputationLedger::query()->user('post-author')->sum('points'))->toBe(5);

    // Verify positive reversal (dislike_removed +2) did NOT consume post-author's daily cap
    config()->set('blog.reputation.daily_cap', 12);
    $afterReversal = app(AwardBlogReputationPointsAction::class)(BlogReputationPointInput::fromValidated([
        'user_id' => 'post-author',
        'points' => 5,
        'action' => 'after_reversal_bonus',
    ]));

    expect($afterReversal?->points)->toBe(2);

    // Comment reaction and self-bookmarking
    $selfBookmark = app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'comment-author',
        'reactable_type' => 'comment',
        'reactable_id' => $comment->id,
        'type' => BlogReactionType::Bookmark,
    ]));

    expect($selfBookmark->action)->toBe('added')
        ->and($comment->fresh()?->bookmarks_count)->toBe(1);
});

it('rejects self-votes, unsupported targets, missing targets, suspended voters, and unauthorized actors on reactions', function (): void {
    $post = BlogPost::factory()->create(['author_id' => 'author-1']);
    $comment = BlogComment::factory()->create(['post_id' => $post->id, 'author_id' => 'author-1']);

    BlogUserSuspension::create(['user_id' => 'suspended', 'reason' => 'Muted']);

    expect(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'author-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Like,
    ])))->toThrow(SelfReactionNotAllowedException::class)
        ->and(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
            'user_id' => 'author-1',
            'reactable_type' => 'comment',
            'reactable_id' => $comment->id,
            'type' => BlogReactionType::Dislike,
        ])))->toThrow(SelfReactionNotAllowedException::class)
        ->and(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
            'user_id' => 'voter-1',
            'reactable_type' => 'answer',
            'reactable_id' => 1,
            'type' => BlogReactionType::Like,
        ])))->toThrow(UnsupportedTargetTypeException::class)
        ->and(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
            'user_id' => 'voter-1',
            'reactable_type' => 'post',
            'reactable_id' => 999999,
            'type' => BlogReactionType::Like,
        ])))->toThrow(BlogContentNotFoundException::class)
        ->and(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
            'user_id' => 'suspended',
            'reactable_type' => 'post',
            'reactable_id' => $post->id,
            'type' => BlogReactionType::Like,
        ])))->toThrow(UserSuspendedException::class);

    $recorder = new RecordingDenyAuthorizer;
    app()->instance(BlogAuthorizer::class, $recorder);

    expect(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
        'user_id' => 'u1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => BlogReactionType::Like,
    ])))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ToggleBlogReactionAction::class)(BlogReactionInput::fromValidated([
            'user_id' => 'u1',
            'reactable_type' => 'comment',
            'reactable_id' => $comment->id,
            'type' => BlogReactionType::Bookmark,
        ])))->toThrow(AuthorizationException::class);

    $abilities = array_map(static fn ($ctx): BlogAbility => $ctx->ability, $recorder->contexts);
    expect($abilities)->toBe([
        BlogAbility::PostReact,
        BlogAbility::CommentReact,
    ]);
});

it('awards reputation points via PublicAction with daily cap, no-op event suppression, and rollback safety', function (): void {
    $reflection = new ReflectionClass(AwardBlogReputationPointsAction::class);
    expect($reflection->getAttributes(PublicAction::class))->toHaveCount(1);

    config()->set('blog.reputation.daily_cap', 20);

    Event::fake([BlogReputationAwarded::class]);
    $first = app(AwardBlogReputationPointsAction::class)(BlogReputationPointInput::fromValidated([
        'user_id' => 'u-cap',
        'points' => 15,
        'action' => 'editorial_bonus',
    ]));
    $capped = app(AwardBlogReputationPointsAction::class)(BlogReputationPointInput::fromValidated([
        'user_id' => 'u-cap',
        'points' => 15,
        'action' => 'second_bonus',
    ]));
    $overCap = app(AwardBlogReputationPointsAction::class)(BlogReputationPointInput::fromValidated([
        'user_id' => 'u-cap',
        'points' => 10,
        'action' => 'third_bonus',
    ]));

    expect($first?->points)->toBe(15)
        ->and($capped?->points)->toBe(5)
        ->and($overCap)->toBeNull();

    Event::assertDispatchedTimes(BlogReputationAwarded::class, 2);

    // Rollback suppresses ledger row and event
    Event::fake([BlogReputationAwarded::class]);
    try {
        DB::transaction(function (): void {
            app(AwardBlogReputationPointsAction::class)(BlogReputationPointInput::fromValidated([
                'user_id' => 'u-rollback',
                'points' => 25,
                'action' => 'rollback_bonus',
            ]));
            throw new RuntimeException('Rollback reputation');
        });
    } catch (RuntimeException) {
    }

    expect(BlogReputationLedger::query()->user('u-rollback')->count())->toBe(0);
    Event::assertNotDispatched(BlogReputationAwarded::class);
});
