<?php

declare(strict_types=1);

namespace Studeo\Blog\Contracts;

interface BlogActorResolver
{
    /**
     * Resolve the current authenticated actor scalar ID for HTTP requests, or null for guests.
     */
    public function resolveActorId(): ?string;
}
