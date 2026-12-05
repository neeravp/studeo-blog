<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogPostPublished;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogModerationTransitionService;
use Studeo\Blog\Services\BlogParticipationGuard;

final class PublishBlogPostAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogParticipationGuard $participation,
        private readonly BlogModerationTransitionService $transitions,
        private readonly AwardBlogReputationPointsAction $awardPoints,
    ) {}

    /**
     * Publish a blog post immediately or schedule it for a target timestamp.
     */
    public function __invoke(BlogPost $post, string $actorId, Carbon|string|null $publishedAt = null): BlogPost
    {
        $this->authorize($actorId, $post);
        $this->participation->ensureNotSuspended($actorId);

        if ($this->isAlreadyInRequestedPublishState($post, $publishedAt)) {
            return $post;
        }

        return DB::transaction(fn (): BlogPost => $this->applyPublish($post, $actorId, $publishedAt));
    }

    private function authorize(string $actorId, BlogPost $post): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::PostPublish, $post->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to publish blog posts.');
        }
    }

    private function isAlreadyInRequestedPublishState(BlogPost $post, Carbon|string|null $publishedAt): bool
    {
        if ($publishedAt === null) {
            return $post->isPublished();
        }

        return $this->hasEqualTimestamp($post, $this->resolvePublishedAt($publishedAt));
    }

    private function hasEqualTimestamp(BlogPost $post, Carbon $target): bool
    {
        return $post->published_at !== null && $post->published_at->equalTo($target);
    }

    private function applyPublish(BlogPost $post, string $actorId, Carbon|string|null $publishedAt): BlogPost
    {
        $target = $this->resolvePublishedAt($publishedAt);
        $post->published_at = $target;
        $post->save();
        $this->awardFirstPublishIfEligible($post);
        $this->dispatchPublishedEvent($post, $actorId, $target);

        return $post;
    }

    private function resolvePublishedAt(Carbon|string|null $publishedAt): Carbon
    {
        if ($publishedAt === null) {
            return now();
        }

        return $publishedAt instanceof Carbon ? $publishedAt : Carbon::parse($publishedAt);
    }

    private function awardFirstPublishIfEligible(BlogPost $post): void
    {
        $input = $this->transitions->claimFirstPublishReputationInput($post);

        if ($input !== null) {
            ($this->awardPoints)($input);
        }
    }

    private function dispatchPublishedEvent(BlogPost $post, string $actorId, Carbon $publishedAt): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostPublished(
            postId: $post->id,
            actorId: $actorId,
            publishedAt: $publishedAt->toIso8601String(),
        )));
    }
}
