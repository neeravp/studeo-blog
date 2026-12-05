<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogCategoryEnabledToggled
{
    public function __construct(
        public int $categoryId,
        public string $actorId,
        public bool $isEnabled,
    ) {}
}
