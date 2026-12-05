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
use Studeo\Blog\Events\BlogContentModerated;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogModerationTransitionService;

final class ModerateBlogContentAction
{
    public function __construct(
        private readonly AwardBlogReputationPointsAction $awardPoints,
        private readonly BlogModerationTransitionService $transitions,
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Moderate a blog post or comment, adjusting counters, resolving flags, and awarding first-approval reputation.
     */
    public function __invoke(
        BlogPost|BlogComment $content,
        BlogContentStatus $status,
        string $actorId,
    ): BlogPost|BlogComment {
        $this->authorize($actorId, $content);

        return DB::transaction(fn (): BlogPost|BlogComment => $this->applyModeration($content, $status, $actorId));
    }

    private function applyModeration(
        BlogPost|BlogComment $content,
        BlogContentStatus $status,
        string $actorId,
    ): BlogPost|BlogComment {
        $previousStatus = $content->status;
        $wasNeverApproved = $content->approved_at === null;
        $contentType = $content instanceof BlogPost ? 'post' : 'comment';

        $this->applyStatus($content, $status);
        $resolvedFlags = $this->resolvePendingFlags($contentType, $content->id);
        $this->finalizeModerationEffects($content, $contentType, $actorId, $previousStatus, $status, $wasNeverApproved, $resolvedFlags);

        return $content;
    }

    private function finalizeModerationEffects(
        BlogPost|BlogComment $content,
        string $contentType,
        string $actorId,
        BlogContentStatus $previousStatus,
        BlogContentStatus $status,
        bool $wasNeverApproved,
        int $resolvedFlags,
    ): void {
        $this->transitions->adjustCountersForStatusChange($content, $previousStatus, $status);
        $this->awardFirstApprovalIfEligible($content, $previousStatus, $status, $wasNeverApproved);
        $this->dispatchModeratedEventIfChanged($content, $contentType, $actorId, $previousStatus, $status, $resolvedFlags);
    }

    private function authorize(string $actorId, BlogPost|BlogComment $content): void
    {
        $ability = $content instanceof BlogPost ? BlogAbility::PostModerate : BlogAbility::CommentModerate;
        $context = new BlogAuthorizationContext($actorId, $ability, $content->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to moderate this blog content.');
        }
    }

    private function applyStatus(BlogPost|BlogComment $content, BlogContentStatus $status): void
    {
        $content->status = $status;

        if ($this->shouldApprove($content, $status)) {
            $content->approved_at = now();
        }

        $content->save();
    }

    private function shouldApprove(BlogPost|BlogComment $content, BlogContentStatus $status): bool
    {
        return $status === BlogContentStatus::Active && $content->approved_at === null;
    }

    private function resolvePendingFlags(string $contentType, int $contentId): int
    {
        return BlogFlag::query()
            ->where('flaggable_type', $contentType)
            ->where('flaggable_id', $contentId)
            ->unresolved()
            ->update(['resolved_at' => now()]);
    }

    private function awardFirstApprovalIfEligible(
        BlogPost|BlogComment $content,
        BlogContentStatus $previousStatus,
        BlogContentStatus $newStatus,
        bool $wasNeverApproved,
    ): void {
        $input = $this->transitions->firstApprovalReputationInput($content, $previousStatus, $newStatus, $wasNeverApproved);

        if ($input !== null) {
            ($this->awardPoints)($input);
        }
    }

    private function dispatchModeratedEventIfChanged(
        BlogPost|BlogComment $content,
        string $contentType,
        string $actorId,
        BlogContentStatus $previousStatus,
        BlogContentStatus $status,
        int $resolvedFlags,
    ): void {
        if ($this->wasNoOpTransition($previousStatus, $status, $resolvedFlags)) {
            return;
        }

        $postId = $content instanceof BlogPost ? $content->id : $content->post_id;

        DB::afterCommit(fn () => $this->events->dispatch(new BlogContentModerated(
            contentType: $contentType,
            contentId: $content->id,
            postId: $postId,
            actorId: $actorId,
            previousStatus: $previousStatus,
            status: $status,
        )));
    }

    private function wasNoOpTransition(
        BlogContentStatus $previousStatus,
        BlogContentStatus $status,
        int $resolvedFlags,
    ): bool {
        return $previousStatus === $status && $resolvedFlags === 0;
    }
}
