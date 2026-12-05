<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

use Studeo\Blog\Enums\BlogContentStatus;

final readonly class BlogPostCreated
{
    public function __construct(
        public int $postId,
        public int $categoryId,
        public string $authorId,
        public BlogContentStatus $status,
        public ?string $publishedAt,
    ) {}
}
