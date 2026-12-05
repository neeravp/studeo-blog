<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogPostData;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogFeaturedImageResolver;

/**
 * Retrieve trending publicly visible blog posts using a time-decay gravity algorithm.
 */
final class GetTrendingBlogPostsQuery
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
        $candidates = $this->fetchRecentCandidates();
        $ranked = $this->rankPostsByGravity($candidates, $limit);

        return $this->mapToDataObjects($ranked);
    }

    /**
     * @return Collection<int, BlogPost>
     */
    private function fetchRecentCandidates(): Collection
    {
        return BlogPost::query()
            ->with(['category', 'tags', 'featuredImage'])
            ->publiclyVisible()
            ->where('published_at', '>=', Carbon::now()->subDays(30))
            ->get();
    }

    /**
     * @param  Collection<int, BlogPost>  $posts
     * @return Collection<int, BlogPost>
     */
    private function rankPostsByGravity(Collection $posts, int $limit): Collection
    {
        $gravity = (float) config('blog.search.trending_gravity_decay', 1.5);
        $viewsWeight = (float) config('blog.search.popular_views_weight', 0.1);

        return $posts->sortByDesc(
            fn (BlogPost $post): float => $this->calculateGravityScore($post, $gravity, $viewsWeight)
        )->take($limit)->values();
    }

    private function calculateGravityScore(BlogPost $post, float $gravity, float $viewsWeight): float
    {
        $publishedAt = $post->published_at ?? $post->created_at ?? Carbon::now();
        $ageInHours = max(0.0, (float) $publishedAt->diffInHours(Carbon::now()));
        $numerator = ($post->likes_count * 2) + ($post->comments_count * 3) + ($post->views_count * $viewsWeight);
        $denominator = pow($ageInHours + 2.0, $gravity);

        return $numerator / $denominator;
    }

    /**
     * @param  Collection<int, BlogPost>  $posts
     * @return Collection<int, BlogPostData>
     */
    private function mapToDataObjects(Collection $posts): Collection
    {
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
