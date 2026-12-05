<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogPostPinned
{
    public function __construct(
        public int $postId,
        public string $actorId,
        public bool $isPinned,
    ) {}
}
