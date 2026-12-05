<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Events\BlogCommentUpdated;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\PostLockedException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogModerationTransitionService;
use Studeo\Blog\Services\BlogParticipationGuard;
use Studeo\Blog\Services\BlogProfanityFilterService;

final class UpdateBlogCommentAction
{
    public function __construct(
        private readonly BlogProfanityFilterService $filter,
        private readonly BlogModerationTransitionService $transitions,
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogParticipationGuard $participation,
    ) {}

    /**
     * Update a comment body while preserving authorship/target and re-filtering active edits.
     */
    public function __invoke(BlogComment $comment, string $body, string $actorId): BlogComment
    {
        $this->authorize($actorId, $comment);

        return DB::transaction(function () use ($comment, $body, $actorId): BlogComment {
            $this->participation->ensureNotSuspended($actorId);
            $this->guardPostIsOpen($comment->post_id);

            $previousStatus = $comment->status;
            $newStatus = $this->resolveUpdatedStatus($previousStatus, $body);
            $this->persistCommentUpdate($comment, $body, $newStatus);
            $this->transitions->adjustCountersForStatusChange($comment, $previousStatus, $newStatus);
            $this->dispatchUpdatedEvent($comment, $actorId, $newStatus);

            return $comment;
        });
    }

    private function authorize(string $actorId, BlogComment $comment): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::CommentUpdate, $comment->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update blog comments.');
        }
    }

    private function guardPostIsOpen(int $postId): void
    {
        $post = BlogPost::query()->find($postId);

        if ($post === null) {
            throw BlogContentNotFoundException::post();
        }

        if ($post->is_locked) {
            throw PostLockedException::forCommentEdits();
        }
    }

    private function resolveUpdatedStatus(BlogContentStatus $currentStatus, string $body): BlogContentStatus
    {
        if ($this->requiresModeration($body)) {
            return BlogContentStatus::PendingModeration;
        }

        return $currentStatus;
    }

    private function requiresModeration(string $body): bool
    {
        return $this->filter->containsProfanity($body) || $this->filter->exceedsLinkLimit($body);
    }

    private function persistCommentUpdate(BlogComment $comment, string $body, BlogContentStatus $status): void
    {
        $comment->body = $body;
        $comment->status = $status;
        $comment->save();
    }

    private function dispatchUpdatedEvent(BlogComment $comment, string $actorId, BlogContentStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogCommentUpdated(
            commentId: $comment->id,
            postId: $comment->post_id,
            actorId: $actorId,
            status: $status,
        )));
    }
}
