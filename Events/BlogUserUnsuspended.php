<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogUserUnsuspended
{
    public function __construct(
        public string $userId,
        public string $actorId,
    ) {}
}
