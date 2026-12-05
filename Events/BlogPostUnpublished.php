<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogPostUnpublished
{
    public function __construct(
        public int $postId,
        public string $actorId,
    ) {}
}
