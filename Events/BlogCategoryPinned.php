<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogCategoryPinned
{
    public function __construct(
        public int $categoryId,
        public string $actorId,
        public bool $isPinned,
    ) {}
}
