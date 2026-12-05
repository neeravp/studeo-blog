<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Studeo\Blog\Data\BlogCategoryData;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogPost;

/**
 * Retrieve blog categories ordered by pinned state, sort order, and name with publicly visible post counts.
 */
final class GetBlogCategoriesQuery
{
    /**
     * @return Collection<int, BlogCategoryData>
     */
    public function __invoke(bool $includeDisabled = false): Collection
    {
        $builder = $this->initializeQuery($includeDisabled);

        return $this->fetchAndMapResults($builder);
    }

    /**
     * @return Builder<BlogCategory>
     */
    private function initializeQuery(bool $includeDisabled): Builder
    {
        $query = BlogCategory::query()
            ->withCount(['posts' => fn (Builder $postQuery): Builder => $this->scopePublicPosts($postQuery)])
            ->ordered();

        if (! $includeDisabled) {
            $query->enabled();
        }

        return $query;
    }

    /**
     * @param  Builder<BlogPost>  $postQuery
     * @return Builder<BlogPost>
     */
    private function scopePublicPosts(Builder $postQuery): Builder
    {
        return $postQuery->publiclyVisible();
    }

    /**
     * @param  Builder<BlogCategory>  $query
     * @return Collection<int, BlogCategoryData>
     */
    private function fetchAndMapResults(Builder $query): Collection
    {
        return $query->get()->map(fn (BlogCategory $category): BlogCategoryData => BlogCategoryData::fromModel($category));
    }
}
