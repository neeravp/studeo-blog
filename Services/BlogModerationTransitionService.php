<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;

final class BlogModerationTransitionService
{
    public function adjustCountersForStatusChange(
        BlogPost|BlogComment $content,
        BlogContentStatus $previousStatus,
        BlogContentStatus $newStatus,
    ): void {
        if (! $content instanceof BlogComment) {
            return;
        }

        $wasActive = $previousStatus === BlogContentStatus::Active;
        $isActive = $newStatus === BlogContentStatus::Active;

        if ($wasActive === $isActive) {
            return;
        }

        $this->adjustPostCommentCount($content->post_id, $isActive);
    }

    public function decrementCounterForTarget(string $type, int $id): void
    {
        if ($type !== 'comment') {
            return;
        }

        $comment = BlogComment::query()->find($id);

        if ($comment !== null) {
            $this->adjustPostCommentCount($comment->post_id, false);
        }
    }

    public function claimFirstPublishReputationInput(BlogPost $post): ?BlogReputationPointInput
    {
        if (! $this->isEligibleForFirstPublishAward($post)) {
            return null;
        }

        $claimed = BlogPost::query()
            ->whereKey($post->id)
            ->where('first_published_awarded', false)
            ->update(['first_published_awarded' => true]);

        if ($claimed === 0) {
            return null;
        }

        $post->first_published_awarded = true;

        return $this->postPublishedReputationInput($post);
    }

    public function firstApprovalReputationInput(
        BlogPost|BlogComment $content,
        BlogContentStatus $previousStatus,
        BlogContentStatus $newStatus,
        bool $wasNeverApproved,
    ): ?BlogReputationPointInput {
        if ($content instanceof BlogPost) {
            return $newStatus === BlogContentStatus::Active
                ? $this->claimFirstPublishReputationInput($content)
                : null;
        }

        if (! $this->shouldAwardCommentApproval($previousStatus, $newStatus, $wasNeverApproved)) {
            return null;
        }

        return $this->commentApprovedReputationInput($content);
    }

    public function commentApprovedReputationInput(BlogComment $comment): BlogReputationPointInput
    {
        return BlogReputationPointInput::fromValidated([
            'user_id' => $comment->author_id,
            'points' => (int) config('blog.reputation.points.comment_approved', 10),
            'action' => 'comment_approved',
            'reference_type' => 'comment',
            'reference_id' => $comment->id,
        ]);
    }

    private function adjustPostCommentCount(int $postId, bool $increment): void
    {
        if ($increment) {
            BlogPost::query()->where('id', $postId)->increment('comments_count');

            return;
        }

        BlogPost::query()
            ->where('id', $postId)
            ->where('comments_count', '>', 0)
            ->decrement('comments_count');
    }

    private function isEligibleForFirstPublishAward(BlogPost $post): bool
    {
        return $post->isActive() && $post->isPublished() && ! $post->first_published_awarded;
    }

    private function shouldAwardCommentApproval(
        BlogContentStatus $previousStatus,
        BlogContentStatus $newStatus,
        bool $wasNeverApproved,
    ): bool {
        return $wasNeverApproved
            && $newStatus === BlogContentStatus::Active
            && $previousStatus !== BlogContentStatus::Active;
    }

    private function postPublishedReputationInput(BlogPost $post): BlogReputationPointInput
    {
        return BlogReputationPointInput::fromValidated([
            'user_id' => $post->author_id,
            'points' => (int) config('blog.reputation.points.post_published', 50),
            'action' => 'post_published',
            'reference_type' => 'post',
            'reference_id' => $post->id,
        ]);
    }
}
