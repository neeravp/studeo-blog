<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogCommentDeleted
{
    public function __construct(
        public int $commentId,
        public int $postId,
        public string $authorId,
        public string $actorId,
    ) {}
}
