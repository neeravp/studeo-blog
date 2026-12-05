<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Support\OutputData;

final readonly class BlogCategoryData extends OutputData
{
    public function __construct(
        public string $name,
        public ?string $slug = null,
        public ?string $description = null,
        public int $order = 0,
        public ?int $id = null,
        public int $posts_count = 0,
        public bool $is_pinned = false,
        public bool $is_enabled = true,
    ) {}

    public static function fromModel(BlogCategory $category): self
    {
        return new self(
            name: $category->name,
            slug: $category->slug,
            description: $category->description,
            order: (int) ($category->order ?? 0),
            id: $category->id,
            posts_count: (int) ($category->posts_count ?? 0),
            is_pinned: (bool) ($category->is_pinned ?? false),
            is_enabled: (bool) ($category->is_enabled ?? true),
        );
    }
}
