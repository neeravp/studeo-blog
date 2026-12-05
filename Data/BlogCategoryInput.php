<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Support\InputData;

final readonly class BlogCategoryInput extends InputData
{
    protected function __construct(
        public string $name,
        public ?string $slug = null,
        public ?string $description = null,
        public int $order = 0,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            name: (string) ($payload['name'] ?? ''),
            slug: self::nullableString($payload['slug'] ?? null),
            description: self::nullableString($payload['description'] ?? null),
            order: (int) ($payload['order'] ?? 0),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
