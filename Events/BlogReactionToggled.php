<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

use Studeo\Blog\Enums\BlogReactionType;

final readonly class BlogReactionToggled
{
    public function __construct(
        public string $userId,
        public string $reactableType,
        public int $reactableId,
        public BlogReactionType $type,
        public string $scope,
        public string $action,
    ) {}
}
