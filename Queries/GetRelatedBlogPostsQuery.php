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
use Studeo\Blog\Support\Tables;

/**
 * Retrieve related publicly visible blog posts matching the same category or shared tags.
 */
final class GetRelatedBlogPostsQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    /**
     * @return Collection<int, BlogPostData>
     */
    public function __invoke(BlogPost $currentPost, int $limit = 4): Collection
    {
        $currentPost->loadMissing('tags');
        $tagIds = $this->extractTagIds($currentPost);
        $builder = $this->initializeQuery($currentPost);
        $this->applySimilarityCriteria($builder, $currentPost, $tagIds);

        return $this->fetchAndMapResults($builder, $limit);
    }

    /**
     * @return list<int>
     */
    private function extractTagIds(BlogPost $post): array
    {
        return array_values(array_map('intval', $post->tags->pluck('id')->all()));
    }

    /**
     * @return Builder<BlogPost>
     */
    private function initializeQuery(BlogPost $post): Builder
    {
        return BlogPost::query()
            ->with(['category', 'tags', 'featuredImage'])
            ->publiclyVisible()
            ->where('id', '!=', $post->id)
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @param  list<int>  $tagIds
     */
    private function applySimilarityCriteria(Builder $query, BlogPost $post, array $tagIds): void
    {
        $query->where(function (Builder $sub) use ($post, $tagIds): void {
            $sub->where('category_id', $post->category_id);

            if ($tagIds !== []) {
                $sub->orWhereHas('tags', fn (Builder $tagQuery): Builder => $tagQuery->whereIn(Tables::name('tags').'.id', $tagIds));
            }
        });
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
