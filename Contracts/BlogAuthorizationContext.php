<?php

declare(strict_types=1);

namespace Studeo\Blog\Contracts;

use Studeo\Blog\Enums\BlogAbility;

final readonly class BlogAuthorizationContext
{
    public function __construct(
        public string $actorId,
        public BlogAbility $ability,
        public mixed $subject = null,
    ) {}
}
