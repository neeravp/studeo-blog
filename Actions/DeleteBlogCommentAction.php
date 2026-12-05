<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Events\BlogCommentDeleted;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Services\BlogContentCleanupService;
use Studeo\Blog\Services\BlogModerationTransitionService;

final class DeleteBlogCommentAction
{
    public function __construct(
        private readonly BlogModerationTransitionService $transitions,
        private readonly AwardBlogReputationPointsAction $awardPoints,
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogContentCleanupService $cleanup,
    ) {}

    /**
     * Delete a comment, adjust active post comment count, reverse approval points, and purge polymorphic data.
     */
    public function __invoke(BlogComment $comment, string $actorId): bool
    {
        $this->authorize($actorId, $comment);

        return DB::transaction(fn (): bool => $this->performDeletion($comment, $actorId));
    }

    private function performDeletion(BlogComment $comment, string $actorId): bool
    {
        $commentId = $comment->id;
        $postId = $comment->post_id;
        $authorId = $comment->author_id;
        $wasActive = $comment->isActive();
        $deleted = (bool) $comment->delete();

        $this->finalizeDeletion($comment, $commentId, $postId, $authorId, $actorId, $wasActive, $deleted);

        return $deleted;
    }

    private function finalizeDeletion(
        BlogComment $comment,
        int $commentId,
        int $postId,
        string $authorId,
        string $actorId,
        bool $wasActive,
        bool $deleted,
    ): void {
        if (! $deleted) {
            return;
        }

        if ($wasActive) {
            $this->transitions->adjustCountersForStatusChange($comment, BlogContentStatus::Active, BlogContentStatus::Spam);
        }

        $this->revertAuthorCommentPoints($commentId, $authorId);
        $this->cleanup->purgeComment($commentId);
        $this->dispatchDeletedEvent($commentId, $postId, $authorId, $actorId);
    }

    private function authorize(string $actorId, BlogComment $comment): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::CommentDelete, $comment->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete blog comments.');
        }
    }

    private function revertAuthorCommentPoints(int $commentId, string $authorId): void
    {
        $awarded = BlogReputationLedger::query()
            ->where('user_id', $authorId)
            ->where('action', 'comment_approved')
            ->where('reference_type', 'comment')
            ->where('reference_id', $commentId)
            ->orderByDesc('id')
            ->first();

        if ($this->hasNoAwardedPoints($awarded)) {
            return;
        }

        ($this->awardPoints)(BlogReputationPointInput::fromValidated([
            'user_id' => $authorId,
            'points' => -$awarded->points,
            'action' => 'comment_deleted',
            'reference_type' => 'comment',
            'reference_id' => $commentId,
            'is_reversal' => true,
        ]));
    }

    /**
     * @phpstan-assert-if-false BlogReputationLedger $awarded
     */
    private function hasNoAwardedPoints(?BlogReputationLedger $awarded): bool
    {
        return $awarded === null || $awarded->points <= 0;
    }

    private function dispatchDeletedEvent(
        int $commentId,
        int $postId,
        string $authorId,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogCommentDeleted(
            commentId: $commentId,
            postId: $postId,
            authorId: $authorId,
            actorId: $actorId,
        )));
    }
}
