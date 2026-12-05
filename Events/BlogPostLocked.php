<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogPostLocked
{
    public function __construct(
        public int $postId,
        public string $actorId,
        public bool $isLocked,
    ) {}
}
