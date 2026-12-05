<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Support\OutputData;

final readonly class BlogAuthorData extends OutputData
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $username = null,
        public ?string $avatar_url = null,
    ) {}
}
