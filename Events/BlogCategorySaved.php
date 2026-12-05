<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogCategorySaved
{
    public function __construct(
        public int $categoryId,
        public string $slug,
        public string $actorId,
        public bool $isCreated,
    ) {}
}
