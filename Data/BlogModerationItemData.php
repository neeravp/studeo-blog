<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use InvalidArgumentException;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Support\OutputData;

final readonly class BlogModerationItemData extends OutputData
{
    /**
     * @param  array<int, BlogModerationFlagData>  $flags
     */
    public function __construct(
        public string $content_type,
        public int $content_id,
        public int $post_id,
        public string $author_id,
        public string $body,
        public string $body_html,
        public BlogContentStatus $status,
        public int $unresolved_flags_count,
        public array $flags = [],
        public ?string $post_title = null,
        public ?string $post_slug = null,
        public Carbon|string|null $created_at = null,
        public ?BlogAuthorData $author = null,
    ) {}

    /**
     * @param  array<int, BlogModerationFlagData>  $flags
     */
    public static function fromTarget(
        BlogPost|BlogComment $target,
        string $bodyHtml,
        array $flags,
        ?BlogAuthorData $author,
    ): self {
        return match (true) {
            $target instanceof BlogPost => self::fromPost($target, $bodyHtml, $flags, $author),
            $target instanceof BlogComment => self::fromComment($target, $bodyHtml, $flags, $author),
        };
    }

    /**
     * @param  array<int, BlogModerationFlagData>  $flags
     */
    public static function fromPost(
        BlogPost $post,
        string $bodyHtml,
        array $flags,
        ?BlogAuthorData $author,
    ): self {
        return new self(
            content_type: 'post',
            content_id: $post->id,
            post_id: $post->id,
            author_id: $post->author_id,
            body: $post->body,
            body_html: $bodyHtml,
            status: $post->status,
            unresolved_flags_count: count($flags),
            flags: $flags,
            post_title: $post->title,
            post_slug: $post->slug,
            created_at: $post->created_at,
            author: $author,
        );
    }

    /**
     * @param  array<int, BlogModerationFlagData>  $flags
     */
    public static function fromComment(
        BlogComment $comment,
        string $bodyHtml,
        array $flags,
        ?BlogAuthorData $author,
    ): self {
        if (! self::hasLoadedPost($comment)) {
            throw new InvalidArgumentException('BlogModerationItemData::fromComment() requires the post relation to be eager-loaded.');
        }

        return new self(
            content_type: 'comment',
            content_id: $comment->id,
            post_id: $comment->post_id,
            author_id: $comment->author_id,
            body: $comment->body,
            body_html: $bodyHtml,
            status: $comment->status,
            unresolved_flags_count: count($flags),
            flags: $flags,
            post_title: $comment->post->title,
            post_slug: $comment->post->slug,
            created_at: $comment->created_at,
            author: $author,
        );
    }

    private static function hasLoadedPost(BlogComment $comment): bool
    {
        return $comment->relationLoaded('post') && $comment->post !== null;
    }
}
