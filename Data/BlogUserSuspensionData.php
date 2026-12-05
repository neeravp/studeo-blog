<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use Studeo\Blog\Models\BlogUserSuspension;
use Studeo\Blog\Support\OutputData;

final readonly class BlogUserSuspensionData extends OutputData
{
    public function __construct(
        public int $id,
        public string $user_id,
        public string $reason,
        public Carbon|string|null $suspended_until = null,
        public Carbon|string|null $created_at = null,
        public ?BlogAuthorData $user = null,
    ) {}

    public static function fromModel(BlogUserSuspension $suspension, ?BlogAuthorData $user = null): self
    {
        return new self(
            id: $suspension->id,
            user_id: $suspension->user_id,
            reason: $suspension->reason,
            suspended_until: $suspension->suspended_until,
            created_at: $suspension->created_at,
            user: $user,
        );
    }
}
