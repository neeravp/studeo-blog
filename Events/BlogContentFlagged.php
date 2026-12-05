<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

use Studeo\Blog\Enums\BlogFlagReason;

final readonly class BlogContentFlagged
{
    public function __construct(
        public int $flagId,
        public string $userId,
        public string $flaggableType,
        public int $flaggableId,
        public BlogFlagReason $reason,
        public bool $quarantined,
    ) {}
}
