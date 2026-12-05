<?php

declare(strict_types=1);

namespace Studeo\Blog\Contracts;

interface BlogAuthorizer
{
    public function allows(BlogAuthorizationContext $context): bool;
}
