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
 * Search publicly visible blog posts by keyword across title, excerpt, body, tags, and active comments.
 */
final class SearchBlogPostsQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    /**
     * @return LengthAwarePaginator<int, BlogPostData>
     */
    public function __invoke(string $term, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        if (trim($term) === '') {
            return new LengthAwarePaginator([], 0, $perPage, $page ?? 1);
        }

        $wildcard = $this->prepareSearchWildcard($term);
        $builder = $this->initializeQuery();
        $this->applySearchCriteria($builder, $wildcard);

        return $this->fetchAndMapResults($builder, $perPage, $page);
    }

    private function prepareSearchWildcard(string $term): string
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($term)));

        return '%'.$escaped.'%';
    }

    /**
     * @return Builder<BlogPost>
     */
    private function initializeQuery(): Builder
    {
        return BlogPost::query()
            ->with(['category', 'tags', 'featuredImage'])
            ->publiclyVisible()
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<BlogPost>  $query
     */
    private function applySearchCriteria(Builder $query, string $wildcard): void
    {
        $query->where(function (Builder $sub) use ($wildcard): void {
            $sub->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$wildcard])
                ->orWhereRaw("LOWER(COALESCE(excerpt, '')) LIKE ? ESCAPE '!'", [$wildcard])
                ->orWhereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$wildcard])
                ->orWhereHas('tags', fn (Builder $tagQuery): Builder => $tagQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$wildcard]))
                ->orWhereHas('comments', fn (Builder $commentQuery): Builder => $commentQuery->active()->whereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$wildcard]));
        });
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
