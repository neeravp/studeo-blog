<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Support\OutputData;

final readonly class BlogLeaderboardData extends OutputData
{
    public function __construct(
        public string $user_id,
        public int $total_points,
        public int $activity_count = 0,
        public ?BlogAuthorData $author = null,
    ) {}
}
