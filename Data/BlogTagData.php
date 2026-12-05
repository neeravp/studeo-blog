<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Support\OutputData;

final readonly class BlogTagData extends OutputData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public int $posts_count = 0,
    ) {}

    public static function fromModel(BlogTag $tag): self
    {
        return new self(
            id: $tag->id,
            name: $tag->name,
            slug: $tag->slug,
            posts_count: (int) ($tag->posts_count ?? 0),
        );
    }
}
