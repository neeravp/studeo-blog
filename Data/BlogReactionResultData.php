<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Support\OutputData;

final readonly class BlogReactionResultData extends OutputData
{
    public function __construct(
        public string $action,
        public ?BlogReaction $reaction = null,
    ) {}
}
