<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogUserSuspended
{
    public function __construct(
        public int $suspensionId,
        public string $userId,
        public string $actorId,
        public string $reason,
        public ?string $suspendedUntil,
    ) {}
}
