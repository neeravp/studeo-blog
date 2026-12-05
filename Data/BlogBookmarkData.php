<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use InvalidArgumentException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Support\OutputData;

final readonly class BlogBookmarkData extends OutputData
{
    public function __construct(
        public int $reaction_id,
        public string $reactable_type,
        public int $reactable_id,
        public int $post_id,
        public string $post_title,
        public string $post_slug,
        public string $author_id,
        public string $body,
        public string $body_html,
        public Carbon|string|null $bookmarked_at = null,
        public ?BlogAuthorData $author = null,
    ) {}

    public static function fromTarget(
        BlogReaction $reaction,
        BlogPost|BlogComment $target,
        string $bodyHtml,
        ?BlogAuthorData $author,
    ): self {
        return match (true) {
            $target instanceof BlogPost => self::fromPost($reaction, $target, $bodyHtml, $author),
            $target instanceof BlogComment => self::fromComment($reaction, $target, $bodyHtml, $author),
        };
    }

    public static function fromPost(
        BlogReaction $reaction,
        BlogPost $post,
        string $bodyHtml,
        ?BlogAuthorData $author,
    ): self {
        return new self(
            reaction_id: $reaction->id,
            reactable_type: 'post',
            reactable_id: $post->id,
            post_id: $post->id,
            post_title: $post->title,
            post_slug: $post->slug,
            author_id: $post->author_id,
            body: $post->body,
            body_html: $bodyHtml,
            bookmarked_at: $reaction->created_at,
            author: $author,
        );
    }

    public static function fromComment(
        BlogReaction $reaction,
        BlogComment $comment,
        string $bodyHtml,
        ?BlogAuthorData $author,
    ): self {
        if (! self::hasLoadedPost($comment)) {
            throw new InvalidArgumentException('BlogBookmarkData::fromComment() requires the post relation to be eager-loaded.');
        }

        return new self(
            reaction_id: $reaction->id,
            reactable_type: 'comment',
            reactable_id: $comment->id,
            post_id: $comment->post_id,
            post_title: $comment->post->title,
            post_slug: $comment->post->slug,
            author_id: $comment->author_id,
            body: $comment->body,
            body_html: $bodyHtml,
            bookmarked_at: $reaction->created_at,
            author: $author,
        );
    }

    private static function hasLoadedPost(BlogComment $comment): bool
    {
        return $comment->relationLoaded('post') && $comment->post !== null;
    }
}
