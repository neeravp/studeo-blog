<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogUserUnsuspended;
use Studeo\Blog\Models\BlogUserSuspension;

final class UnsuspendBlogUserAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Lift active suspensions for a blog user idempotently.
     */
    public function __invoke(string $userId, string $actorId): bool
    {
        $this->authorize($actorId, $userId);

        return DB::transaction(function () use ($userId, $actorId): bool {
            $removed = BlogUserSuspension::query()
                ->where('user_id', $userId)
                ->active()
                ->delete();

            if ($removed === 0) {
                return false;
            }

            $this->dispatchUnsuspendedEvent($userId, $actorId);

            return true;
        });
    }

    private function authorize(string $actorId, string $userId): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::UserSuspend, $userId);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to lift blog user suspensions.');
        }
    }

    private function dispatchUnsuspendedEvent(string $userId, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogUserUnsuspended(
            userId: $userId,
            actorId: $actorId,
        )));
    }
}
