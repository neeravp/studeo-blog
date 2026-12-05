<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogTagSaved
{
    public function __construct(
        public int $tagId,
        public string $slug,
        public string $actorId,
        public bool $isCreated,
    ) {}
}
