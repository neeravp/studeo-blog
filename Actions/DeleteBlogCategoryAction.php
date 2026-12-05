<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogCategoryDeleted;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Services\BlogContentCleanupService;
use Studeo\Blog\Services\BlogSlugRedirectService;

final class DeleteBlogCategoryAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogSlugRedirectService $slugRedirects,
        private readonly BlogContentCleanupService $cleanup,
    ) {}

    /**
     * Delete a blog category and cascade its owned posts, comments, redirects, and attachments.
     */
    public function __invoke(BlogCategory $category, string $actorId): bool
    {
        $this->authorize($actorId, $category);

        return DB::transaction(function () use ($category, $actorId): bool {
            $categoryId = $category->id;
            $slug = $category->slug;
            $targets = $this->cleanup->snapshotForCategory($category);
            $deleted = (bool) $category->delete();
            $this->finalizeDeletion($categoryId, $slug, $actorId, $targets, $deleted);

            return $deleted;
        });
    }

    /**
     * @param  array{posts: list<int>, comments: list<int>}  $targets
     */
    private function finalizeDeletion(
        int $categoryId,
        string $slug,
        string $actorId,
        array $targets,
        bool $deleted,
    ): void {
        if (! $deleted) {
            return;
        }

        $this->cleanup->purgeTargets($targets);
        $this->slugRedirects->forgetForEntity(BlogSlugEntityType::Category, $categoryId);
        $this->slugRedirects->forgetForEntities(BlogSlugEntityType::Post, $targets['posts']);
        $this->dispatchDeletedEvent($categoryId, $slug, $actorId);
    }

    private function authorize(string $actorId, BlogCategory $category): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::CategoryDelete, $category->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete blog categories.');
        }
    }

    private function dispatchDeletedEvent(int $categoryId, string $slug, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogCategoryDeleted(
            categoryId: $categoryId,
            slug: $slug,
            actorId: $actorId,
        )));
    }
}
