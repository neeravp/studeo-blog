<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogReputationAwarded
{
    public function __construct(
        public int $ledgerId,
        public string $userId,
        public ?string $actorId,
        public int $points,
        public string $action,
        public ?string $referenceType,
        public ?int $referenceId,
    ) {}
}
