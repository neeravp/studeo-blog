<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogPostDeleted
{
    public function __construct(
        public int $postId,
        public int $categoryId,
        public string $authorId,
        public string $actorId,
    ) {}
}
