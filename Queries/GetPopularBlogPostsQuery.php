<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogPostData;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogFeaturedImageResolver;

/**
 * Retrieve most popular publicly visible blog posts ordered by likes and views descending.
 */
final class GetPopularBlogPostsQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    /**
     * @return Collection<int, BlogPostData>
     */
    public function __invoke(int $limit = 5): Collection
    {
        $builder = $this->initializeQuery();

        return $this->fetchAndMapResults($builder, $limit);
    }

    /**
     * @return Builder<BlogPost>
     */
    private function initializeQuery(): Builder
    {
        return BlogPost::query()
            ->with(['category', 'tags', 'featuredImage'])
            ->publiclyVisible()
            ->orderByDesc('likes_count')
            ->orderByDesc('views_count')
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Collection<int, BlogPostData>
     */
    private function fetchAndMapResults(Builder $query, int $limit): Collection
    {
        $posts = $query->take($limit)->get();

        if ($posts->isEmpty()) {
            return collect();
        }

        $authors = $this->resolvePostAuthors($posts);

        return $posts->map(fn (BlogPost $post): BlogPostData => $this->mapPost($post, $authors));
    }

    /**
     * @param  Collection<int, BlogPost>  $posts
     * @return array<string, BlogAuthorData>
     */
    private function resolvePostAuthors(Collection $posts): array
    {
        /** @var list<string> $authorIds */
        $authorIds = array_values(array_unique($posts->pluck('author_id')->all()));

        return $authorIds === [] ? [] : $this->authors->resolveAuthors($authorIds);
    }

    /**
     * @param  array<string, BlogAuthorData>  $authors
     */
    private function mapPost(BlogPost $post, array $authors): BlogPostData
    {
        $image = $this->featuredImages->resolve($post->featuredImage);

        return BlogPostData::fromModel(
            post: $post,
            bodyHtml: $this->markdown->render($post->body),
            author: $authors[$post->author_id] ?? null,
            featuredImageUrl: $image['url'],
            featuredImageSrcset: $image['srcset'],
        );
    }
}
