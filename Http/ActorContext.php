<?php

declare(strict_types=1);

namespace Studeo\Blog\Http;

use Illuminate\Contracts\Container\Container;
use Studeo\Blog\Contracts\BlogActorResolver;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ActorContext
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function optionalId(): ?string
    {
        /** @var BlogActorResolver $actors */
        $actors = $this->container->make(BlogActorResolver::class);
        $actorId = $actors->resolveActorId();

        if ($actorId === null) {
            return null;
        }

        $trimmed = trim($actorId);

        return $trimmed === '' ? null : $trimmed;
    }

    public function requireId(): string
    {
        return $this->optionalId() ?? throw new HttpException(401, 'Authentication is required for this blog action.');
    }
}
