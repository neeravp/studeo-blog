<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Support\OutputData;

final readonly class BlogSlugRedirectData extends OutputData
{
    public function __construct(
        public BlogSlugEntityType $entity_type,
        public int $entity_id,
        public string $old_slug,
        public string $current_slug,
        public string $target_path,
        public int $status_code = 301,
    ) {}
}
