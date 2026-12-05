<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Support\OutputData;

final readonly class BlogCommentData extends OutputData
{
    public function __construct(
        public int $post_id,
        public string $author_id,
        public string $body,
        public ?int $id = null,
        public string|BlogContentStatus $status = BlogContentStatus::Active,
        public int $likes_count = 0,
        public int $dislikes_count = 0,
        public int $bookmarks_count = 0,
        public Carbon|string|null $approved_at = null,
        public Carbon|string|null $created_at = null,
        public Carbon|string|null $updated_at = null,
        public string $body_html = '',
        public ?BlogAuthorData $author = null,
        public ?BlogReactionType $viewer_vote = null,
        public bool $viewer_bookmarked = false,
    ) {}

    public static function fromModel(
        BlogComment $comment,
        string $bodyHtml = '',
        ?BlogAuthorData $author = null,
        ?BlogReactionType $viewerVote = null,
        bool $viewerBookmarked = false,
    ): self {
        return new self(
            post_id: $comment->post_id,
            author_id: $comment->author_id,
            body: $comment->body,
            id: $comment->id,
            status: $comment->status ?? BlogContentStatus::Active,
            likes_count: (int) ($comment->likes_count ?? 0),
            dislikes_count: (int) ($comment->dislikes_count ?? 0),
            bookmarks_count: (int) ($comment->bookmarks_count ?? 0),
            approved_at: $comment->approved_at,
            created_at: $comment->created_at,
            updated_at: $comment->updated_at,
            body_html: $bodyHtml,
            author: $author,
            viewer_vote: $viewerVote,
            viewer_bookmarked: $viewerBookmarked,
        );
    }
}
