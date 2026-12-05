<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogCommentInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Events\BlogCommentCreated;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\PostLockedException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogModerationTransitionService;
use Studeo\Blog\Services\BlogParticipationGuard;
use Studeo\Blog\Services\BlogProfanityFilterService;

final class CreateBlogCommentAction
{
    public function __construct(
        private readonly BlogProfanityFilterService $filter,
        private readonly BlogModerationTransitionService $transitions,
        private readonly AwardBlogReputationPointsAction $awardPoints,
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogParticipationGuard $participation,
    ) {}

    /**
     * Create a flat blog comment on an open post, filter links/profanity, and award approval reputation.
     */
    public function __invoke(BlogCommentInput $data): BlogComment
    {
        $this->authorizeCommentCreation($data);

        return DB::transaction(function () use ($data): BlogComment {
            $this->participation->ensureNotSuspended($data->author_id);
            $post = $this->resolveOpenPost($data->post_id);

            $status = $this->determineInitialStatus($data->body);
            $comment = $this->createCommentRecord($post, $data, $status);
            $this->finalizeCommentCreation($comment, $post, $status);

            return $comment;
        });
    }

    private function authorizeCommentCreation(BlogCommentInput $data): void
    {
        $context = new BlogAuthorizationContext(
            actorId: $data->author_id,
            ability: BlogAbility::CommentCreate,
            subject: $data->post_id,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create blog comments.');
        }
    }

    private function resolveOpenPost(int $postId): BlogPost
    {
        $post = BlogPost::query()->find($postId);

        if ($post === null) {
            throw BlogContentNotFoundException::post();
        }

        if ($post->is_locked) {
            throw PostLockedException::forComments();
        }

        return $post;
    }

    private function determineInitialStatus(string $body): BlogContentStatus
    {
        return $this->requiresModeration($body)
            ? BlogContentStatus::PendingModeration
            : BlogContentStatus::Active;
    }

    private function requiresModeration(string $body): bool
    {
        return $this->filter->containsProfanity($body) || $this->filter->exceedsLinkLimit($body);
    }

    private function createCommentRecord(
        BlogPost $post,
        BlogCommentInput $data,
        BlogContentStatus $status,
    ): BlogComment {
        return BlogComment::create([
            'post_id' => $post->id,
            'author_id' => $data->author_id,
            'body' => $data->body,
            'status' => $status,
            'approved_at' => $status === BlogContentStatus::Active ? now() : null,
        ]);
    }

    private function finalizeCommentCreation(
        BlogComment $comment,
        BlogPost $post,
        BlogContentStatus $status,
    ): void {
        $this->applyActiveCreationEffects($comment, $post, $status);
        $this->dispatchCreatedEvent($comment, $status);
    }

    private function applyActiveCreationEffects(
        BlogComment $comment,
        BlogPost $post,
        BlogContentStatus $status,
    ): void {
        if ($status !== BlogContentStatus::Active) {
            return;
        }

        BlogPost::query()->where('id', $post->id)->increment('comments_count');
        ($this->awardPoints)($this->transitions->commentApprovedReputationInput($comment));
    }

    private function dispatchCreatedEvent(BlogComment $comment, BlogContentStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogCommentCreated(
            commentId: $comment->id,
            postId: $comment->post_id,
            authorId: $comment->author_id,
            status: $status,
        )));
    }
}
