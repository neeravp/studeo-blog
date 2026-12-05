<?php

declare(strict_types=1);

namespace Studeo\Blog\Http;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Studeo\Blog\Contracts\BlogActorResolver;

final class DefaultBlogActorResolver implements BlogActorResolver
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function resolveActorId(): ?string
    {
        $request = $this->resolveRequest();
        $user = $request?->user();

        if (! $user instanceof Authenticatable) {
            return null;
        }

        return $this->normalizeIdentifier($user->getAuthIdentifier());
    }

    private function resolveRequest(): ?Request
    {
        if (! $this->container->bound('request')) {
            return null;
        }

        $request = $this->container->make('request');

        return $request instanceof Request ? $request : null;
    }

    private function normalizeIdentifier(mixed $identifier): ?string
    {
        if (! $this->isScalarIdentifier($identifier)) {
            return null;
        }

        $value = trim((string) $identifier);

        return $value === '' ? null : $value;
    }

    private function isScalarIdentifier(mixed $identifier): bool
    {
        return is_string($identifier) || is_int($identifier);
    }
}
