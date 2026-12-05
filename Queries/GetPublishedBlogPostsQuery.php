<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogPostData;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogFeaturedImageResolver;

/**
 * Retrieve publicly visible blog posts with category/tag filtering, sorting, and pagination.
 */
final class GetPublishedBlogPostsQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    /**
     * @return LengthAwarePaginator<int, BlogPostData>
     */
    public function __invoke(
        ?int $categoryId = null,
        ?string $tagSlug = null,
        string $sort = 'latest',
        int $perPage = 20,
        ?int $page = null,
    ): LengthAwarePaginator {
        $builder = $this->initializeQuery();
        $this->applyFilters($builder, $categoryId, $tagSlug);
        $this->applySorting($builder, $sort);

        return $this->fetchAndMapResults($builder, $perPage, $page);
    }

    /**
     * @return Builder<BlogPost>
     */
    private function initializeQuery(): Builder
    {
        return BlogPost::query()
            ->with(['category', 'tags', 'featuredImage'])
            ->publiclyVisible()
            ->orderByDesc('is_pinned');
    }

    /**
     * @param  Builder<BlogPost>  $query
     */
    private function applyFilters(Builder $query, ?int $categoryId, ?string $tagSlug): void
    {
        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        if ($tagSlug !== null) {
            $query->whereHas('tags', fn (Builder $tagQuery): Builder => $tagQuery->where('slug', $tagSlug));
        }
    }

    /**
     * @param  Builder<BlogPost>  $query
     */
    private function applySorting(Builder $query, string $sort): void
    {
        match ($sort) {
            'oldest' => $query->orderBy('published_at')->orderBy('id'),
            'popular' => $query->orderByDesc('likes_count')->orderByDesc('views_count')->orderByDesc('published_at')->orderByDesc('id'),
            'most_commented' => $query->orderByDesc('comments_count')->orderByDesc('published_at')->orderByDesc('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return LengthAwarePaginator<int, BlogPostData>
     */
    private function fetchAndMapResults(Builder $query, int $perPage, ?int $page): LengthAwarePaginator
    {
        $paginator = $query->paginate(perPage: $perPage, page: $page);
        /** @var Collection<int, BlogPost> $posts */
        $posts = collect($paginator->items());
        $authors = $posts->isEmpty() ? [] : $this->resolvePostAuthors($posts);
        $mapped = $posts->map(fn (BlogPost $post): BlogPostData => $this->mapPost($post, $authors));

        return new LengthAwarePaginator(
            $mapped,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()],
        );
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
