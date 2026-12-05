<?php

declare(strict_types=1);

namespace Studeo\Blog\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\BlogException;
use Studeo\Blog\Exceptions\DuplicateFlagException;
use Studeo\Blog\Exceptions\UserSuspendedException;

final class BlogExceptionResponder
{
    /**
     * @param  Closure(): JsonResponse  $callback
     */
    public function handle(Closure $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (BlogException $exception) {
            return $this->respond($exception);
        }
    }

    public function respond(BlogException $exception): JsonResponse
    {
        $status = match (true) {
            $exception instanceof BlogContentNotFoundException => 404,
            $exception instanceof UserSuspendedException => 403,
            $exception instanceof DuplicateFlagException => 409,
            default => 422,
        };

        return new JsonResponse(['message' => $exception->getMessage()], $status);
    }
}
