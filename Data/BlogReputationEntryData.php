<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Carbon\Carbon;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Support\OutputData;

final readonly class BlogReputationEntryData extends OutputData
{
    public function __construct(
        public int $id,
        public string $user_id,
        public ?string $actor_id,
        public int $points,
        public string $action,
        public ?string $reference_type = null,
        public ?int $reference_id = null,
        public Carbon|string|null $created_at = null,
        public ?BlogAuthorData $actor = null,
    ) {}

    public static function fromModel(BlogReputationLedger $ledger, ?BlogAuthorData $actor = null): self
    {
        return new self(
            id: $ledger->id,
            user_id: $ledger->user_id,
            actor_id: $ledger->actor_id,
            points: $ledger->points,
            action: $ledger->action,
            reference_type: $ledger->reference_type,
            reference_id: $ledger->reference_id,
            created_at: $ledger->created_at,
            actor: $actor,
        );
    }
}
