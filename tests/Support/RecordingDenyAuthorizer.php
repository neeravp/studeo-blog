<?php

declare(strict_types=1);

namespace Studeo\Blog\Tests\Support;

use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;

final class RecordingDenyAuthorizer implements BlogAuthorizer
{
    /**
     * @var list<BlogAuthorizationContext>
     */
    public array $contexts = [];

    public function allows(BlogAuthorizationContext $context): bool
    {
        $this->contexts[] = $context;

        return false;
    }
}
