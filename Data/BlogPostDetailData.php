<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use InvalidArgumentException;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Support\BlogReadingTime;
use Studeo\Blog\Support\OutputData;

final readonly class BlogPostDetailData extends OutputData
{
    /**
     * @param  array<int, string>  $tags
     * @param  array<int, BlogCommentData>  $comments
     */
    public function __construct(
        public int $id,
        public int $category_id,
        public string $category_name,
        public string $category_slug,
        public string $author_id,
        public string $title,
        public string $slug,
        public ?string $excerpt,
        public string $body,
        public string $body_html,
        public ?int $featured_image_id = null,
        public ?string $featured_image_url = null,
        public ?string $featured_image_srcset = null,
        public array $tags = [],
        public string|BlogContentStatus $status = BlogContentStatus::Active,
        public bool $is_enabled = true,
        public bool $is_pinned = false,
        public bool $is_locked = false,
        public int $views_count = 0,
        public int $likes_count = 0,
        public int $dislikes_count = 0,
        public int $bookmarks_count = 0,
        public int $comments_count = 0,
        public int $reading_time_minutes = 1,
        public Carbon|string|null $published_at = null,
        public Carbon|string|null $approved_at = null,
        public Carbon|string|null $created_at = null,
        public Carbon|string|null $updated_at = null,
        public ?BlogAuthorData $author = null,
        public ?BlogReactionType $viewer_vote = null,
        public bool $viewer_bookmarked = false,
        public array $comments = [],
    ) {}

    /**
     * @param  array<int, BlogCommentData>  $comments
     */
    public static function fromModel(
        BlogPost $post,
        string $bodyHtml = '',
        ?BlogAuthorData $author = null,
        array $comments = [],
        ?string $featuredImageUrl = null,
        ?string $featuredImageSrcset = null,
        ?BlogReactionType $viewerVote = null,
        bool $viewerBookmarked = false,
    ): self {
        if (! self::hasLoadedCategory($post)) {
            throw new InvalidArgumentException('BlogPostDetailData::fromModel() requires the category relation to be eager-loaded.');
        }

        return new self(
            id: $post->id,
            category_id: $post->category_id,
            category_name: $post->category->name,
            category_slug: $post->category->slug,
            author_id: $post->author_id,
            title: $post->title,
            slug: $post->slug,
            excerpt: $post->excerpt,
            body: $post->body,
            body_html: $bodyHtml,
            featured_image_id: $post->featured_image_id,
            featured_image_url: $featuredImageUrl,
            featured_image_srcset: $featuredImageSrcset,
            tags: self::resolveTagNames($post),
            status: $post->status ?? BlogContentStatus::Active,
            is_enabled: (bool) ($post->is_enabled ?? true),
            is_pinned: (bool) ($post->is_pinned ?? false),
            is_locked: (bool) ($post->is_locked ?? false),
            views_count: (int) ($post->views_count ?? 0),
            likes_count: (int) ($post->likes_count ?? 0),
            dislikes_count: (int) ($post->dislikes_count ?? 0),
            bookmarks_count: (int) ($post->bookmarks_count ?? 0),
            comments_count: (int) ($post->comments_count ?? 0),
            reading_time_minutes: BlogReadingTime::estimate($post->body),
            published_at: $post->published_at,
            approved_at: $post->approved_at,
            created_at: $post->created_at,
            updated_at: $post->updated_at,
            author: $author,
            viewer_vote: $viewerVote,
            viewer_bookmarked: $viewerBookmarked,
            comments: $comments,
        );
    }

    private static function hasLoadedCategory(BlogPost $post): bool
    {
        return $post->relationLoaded('category') && $post->category !== null;
    }

    /**
     * @return list<string>
     */
    private static function resolveTagNames(BlogPost $post): array
    {
        if (! $post->relationLoaded('tags')) {
            return [];
        }

        return array_values(array_map('strval', $post->tags->pluck('name')->all()));
    }
}
