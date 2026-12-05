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
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogPostDeleted;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Services\BlogContentCleanupService;
use Studeo\Blog\Services\BlogSlugRedirectService;

final class DeleteBlogPostAction
{
    public function __construct(
        private readonly AwardBlogReputationPointsAction $awardPoints,
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogSlugRedirectService $slugRedirects,
        private readonly BlogContentCleanupService $cleanup,
    ) {}

    /**
     * Delete a blog post, purge owned polymorphic/image records, and reverse first-publish reputation points.
     */
    public function __invoke(BlogPost $post, string $actorId): bool
    {
        $this->authorize($actorId, $post);

        return DB::transaction(fn (): bool => $this->performDeletion($post, $actorId));
    }

    private function performDeletion(BlogPost $post, string $actorId): bool
    {
        $postId = $post->id;
        $categoryId = $post->category_id;
        $authorId = $post->author_id;
        $targets = $this->cleanup->snapshotForPost($post);

        $deleted = (bool) $post->delete();
        $this->finalizeDeletion($postId, $categoryId, $authorId, $actorId, $targets, $deleted);

        return $deleted;
    }

    /**
     * @param  array{posts: list<int>, comments: list<int>}  $targets
     */
    private function finalizeDeletion(
        int $postId,
        int $categoryId,
        string $authorId,
        string $actorId,
        array $targets,
        bool $deleted,
    ): void {
        if (! $deleted) {
            return;
        }

        $this->revertAuthorPostPoints($postId, $authorId);
        $this->cleanup->purgeTargets($targets);
        $this->slugRedirects->forgetForEntity(BlogSlugEntityType::Post, $postId);
        $this->dispatchDeletedEvent($postId, $categoryId, $authorId, $actorId);
    }

    private function authorize(string $actorId, BlogPost $post): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::PostDelete, $post->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete blog posts.');
        }
    }

    private function revertAuthorPostPoints(int $postId, string $authorId): void
    {
        $awarded = BlogReputationLedger::query()
            ->where('user_id', $authorId)
            ->where('action', 'post_published')
            ->where('reference_type', 'post')
            ->where('reference_id', $postId)
            ->orderByDesc('id')
            ->first();

        if ($this->hasNoAwardedPoints($awarded)) {
            return;
        }

        ($this->awardPoints)(BlogReputationPointInput::fromValidated([
            'user_id' => $authorId,
            'points' => -$awarded->points,
            'action' => 'post_deleted',
            'reference_type' => 'post',
            'reference_id' => $postId,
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
        int $postId,
        int $categoryId,
        string $authorId,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostDeleted(
            postId: $postId,
            categoryId: $categoryId,
            authorId: $authorId,
            actorId: $actorId,
        )));
    }
}
