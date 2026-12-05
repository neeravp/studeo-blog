<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Support\InputData;

final readonly class BlogReactionInput extends InputData
{
    protected function __construct(
        public string $user_id,
        public string $reactable_type,
        public int $reactable_id,
        public string|BlogReactionType $type,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            user_id: (string) ($payload['user_id'] ?? ''),
            reactable_type: (string) ($payload['reactable_type'] ?? ''),
            reactable_id: (int) ($payload['reactable_id'] ?? 0),
            type: self::resolveType($payload['type'] ?? ''),
        );
    }

    private static function resolveType(mixed $value): string|BlogReactionType
    {
        return $value instanceof BlogReactionType ? $value : (string) $value;
    }
}
