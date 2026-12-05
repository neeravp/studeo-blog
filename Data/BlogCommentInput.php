<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Support\InputData;

final readonly class BlogCommentInput extends InputData
{
    protected function __construct(
        public int $post_id,
        public string $author_id,
        public string $body,
        public string|BlogContentStatus $status = BlogContentStatus::Active,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            post_id: (int) ($payload['post_id'] ?? 0),
            author_id: (string) ($payload['author_id'] ?? ''),
            body: (string) ($payload['body'] ?? ''),
            status: self::resolveStatus($payload['status'] ?? null),
        );
    }

    private static function resolveStatus(mixed $value): string|BlogContentStatus
    {
        if ($value instanceof BlogContentStatus) {
            return $value;
        }

        if (self::isNonEmptyString($value)) {
            return $value;
        }

        return BlogContentStatus::Active;
    }

    /**
     * @phpstan-assert-if-true string $value
     */
    private static function isNonEmptyString(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
