<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

use Studeo\Blog\Enums\BlogContentStatus;

final readonly class BlogContentModerated
{
    public function __construct(
        public string $contentType,
        public int $contentId,
        public int $postId,
        public string $actorId,
        public BlogContentStatus $previousStatus,
        public BlogContentStatus $status,
    ) {}
}
