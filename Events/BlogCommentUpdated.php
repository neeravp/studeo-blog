<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

use Studeo\Blog\Enums\BlogContentStatus;

final readonly class BlogCommentUpdated
{
    public function __construct(
        public int $commentId,
        public int $postId,
        public string $actorId,
        public BlogContentStatus $status,
    ) {}
}
