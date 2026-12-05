<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Support\OutputData;

final readonly class BlogModerationFlagData extends OutputData
{
    public function __construct(
        public int $id,
        public string $user_id,
        public BlogFlagReason $reason,
        public ?string $notes = null,
        public Carbon|string|null $created_at = null,
    ) {}

    public static function fromModel(BlogFlag $flag): self
    {
        return new self(
            id: $flag->id,
            user_id: $flag->user_id,
            reason: $flag->reason,
            notes: $flag->notes,
            created_at: $flag->created_at,
        );
    }
}
