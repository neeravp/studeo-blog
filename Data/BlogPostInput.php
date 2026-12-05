<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use DateTimeInterface;
use Studeo\Blog\Support\InputData;

final readonly class BlogPostInput extends InputData
{
    /**
     * @param  list<string>  $tags
     */
    protected function __construct(
        public int $category_id,
        public string $author_id,
        public string $title,
        public string $body,
        public ?string $slug = null,
        public ?string $excerpt = null,
        public ?int $featured_image_id = null,
        public ?Carbon $published_at = null,
        public array $tags = [],
        public bool $is_pinned = false,
        public bool $is_locked = false,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            category_id: (int) ($payload['category_id'] ?? 0),
            author_id: (string) ($payload['author_id'] ?? ''),
            title: (string) ($payload['title'] ?? ''),
            body: (string) ($payload['body'] ?? ''),
            slug: self::nullableString($payload['slug'] ?? null),
            excerpt: self::nullableString($payload['excerpt'] ?? null),
            featured_image_id: self::nullableInt($payload['featured_image_id'] ?? null),
            published_at: self::parsePublishedAt($payload['published_at'] ?? null),
            tags: self::extractTags($payload['tags'] ?? []),
            is_pinned: (bool) ($payload['is_pinned'] ?? false),
            is_locked: (bool) ($payload['is_locked'] ?? false),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function parsePublishedAt(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (self::isNonBlankString($value)) {
            return Carbon::parse($value);
        }

        return null;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private static function isNonBlankString(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    /**
     * @return list<string>
     */
    private static function extractTags(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn (mixed $tag): bool => is_string($tag)));
    }
}
