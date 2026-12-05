<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Support\InputData;

final readonly class BlogFlagInput extends InputData
{
    protected function __construct(
        public string $user_id,
        public string $flaggable_type,
        public int $flaggable_id,
        public string|BlogFlagReason $reason,
        public ?string $notes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            user_id: (string) ($payload['user_id'] ?? ''),
            flaggable_type: (string) ($payload['flaggable_type'] ?? ''),
            flaggable_id: (int) ($payload['flaggable_id'] ?? 0),
            reason: self::resolveReason($payload['reason'] ?? ''),
            notes: self::nullableString($payload['notes'] ?? null),
        );
    }

    private static function resolveReason(mixed $value): string|BlogFlagReason
    {
        return $value instanceof BlogFlagReason ? $value : (string) $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
