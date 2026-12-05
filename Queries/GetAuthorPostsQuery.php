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
 * Retrieve paginated posts owned by an author filtered by draft, scheduled, published, or all editorial states.
 */
final class GetAuthorPostsQuery
{
    /** @var list<string> */
    private const array SUPPORTED_STATES = ['draft', 'scheduled', 'published', 'all'];

    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    /**
     * @return LengthAwarePaginator<int, BlogPostData>
     */
    public function __invoke(string $authorId, string $state = 'draft', int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        if (! in_array($state, self::SUPPORTED_STATES, true)) {
            return new LengthAwarePaginator([], 0, $perPage, $page ?? 1);
        }

        $builder = $this->initializeQuery($authorId, $state);

        return $this->fetchAndMapResults($builder, $perPage, $page);
    }

    /**
     * @return Builder<BlogPost>
     */
    private function initializeQuery(string $authorId, string $state): Builder
    {
        $query = BlogPost::query()
            ->with(['category', 'tags', 'featuredImage'])
            ->where('author_id', $authorId);

        return match ($state) {
            'draft' => $query->draft()->orderByDesc('updated_at')->orderByDesc('id'),
            'scheduled' => $query->scheduled()->orderBy('published_at')->orderByDesc('id'),
            'published' => $query->published()->orderByDesc('published_at')->orderByDesc('id'),
            default => $query->orderByDesc('updated_at')->orderByDesc('id'),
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
