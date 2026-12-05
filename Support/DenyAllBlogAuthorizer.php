<?php

declare(strict_types=1);

namespace Studeo\Blog\Support;

use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;

final class DenyAllBlogAuthorizer implements BlogAuthorizer
{
    public function allows(BlogAuthorizationContext $context): bool
    {
        return false;
    }
}
