<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Studeo\Blog\Data\BlogTagData;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;

/**
 * Retrieve blog tags ordered by publicly visible post counts descending and name ascending.
 */
final class GetBlogTagsQuery
{
    /**
     * @return Collection<int, BlogTagData>
     */
    public function __invoke(?int $limit = null): Collection
    {
        $builder = $this->initializeQuery();

        if ($limit !== null) {
            $builder->take($limit);
        }

        return $builder->get()->map(fn (BlogTag $tag): BlogTagData => BlogTagData::fromModel($tag));
    }

    /**
     * @return Builder<BlogTag>
     */
    private function initializeQuery(): Builder
    {
        return BlogTag::query()
            ->withCount(['posts' => fn (Builder $postQuery): Builder => $this->scopePublicPosts($postQuery)])
            ->orderByDesc('posts_count')
            ->orderBy('name');
    }

    /**
     * @param  Builder<BlogPost>  $postQuery
     * @return Builder<BlogPost>
     */
    private function scopePublicPosts(Builder $postQuery): Builder
    {
        return $postQuery->publiclyVisible();
    }
}
