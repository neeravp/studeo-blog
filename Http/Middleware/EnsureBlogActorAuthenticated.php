<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Blog\Contracts\BlogActorResolver;
use Studeo\Blog\Services\BlogGuestAccessService;
use Symfony\Component\HttpFoundation\Response;

final class EnsureBlogActorAuthenticated
{
    public function __construct(
        private readonly BlogActorResolver $actors,
        private readonly BlogGuestAccessService $guestAccess,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->guestAccess->canInteract($this->actors->resolveActorId())) {
            return new JsonResponse(['message' => 'Authentication is required for this blog action.'], 401);
        }

        return $next($request);
    }
}
