<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogUserSuspended;
use Studeo\Blog\Models\BlogUserSuspension;

final class SuspendBlogUserAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Suspend a user from blog participation (temporary or permanent).
     */
    public function __invoke(string $userId, string $reason, string $actorId, Carbon|string|null $until = null): BlogUserSuspension
    {
        $this->authorize($actorId, $userId);

        return DB::transaction(function () use ($userId, $reason, $actorId, $until): BlogUserSuspension {
            $expiry = $this->resolveSuspensionExpiry($until);
            $suspension = $this->persistSuspension($userId, $reason, $expiry);
            $this->dispatchSuspendedEvent($suspension, $actorId);

            return $suspension;
        });
    }

    private function authorize(string $actorId, string $userId): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::UserSuspend, $userId);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to suspend blog users.');
        }
    }

    private function resolveSuspensionExpiry(Carbon|string|null $until): ?Carbon
    {
        if ($until === null) {
            return null;
        }

        return $until instanceof Carbon ? $until : Carbon::parse($until);
    }

    private function persistSuspension(string $userId, string $reason, ?Carbon $until): BlogUserSuspension
    {
        return BlogUserSuspension::updateOrCreate(
            ['user_id' => $userId],
            [
                'reason' => $reason,
                'suspended_until' => $until,
            ],
        );
    }

    private function dispatchSuspendedEvent(BlogUserSuspension $suspension, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogUserSuspended(
            suspensionId: $suspension->id,
            userId: $suspension->user_id,
            actorId: $actorId,
            reason: $suspension->reason,
            suspendedUntil: $suspension->suspended_until?->toIso8601String(),
        )));
    }
}
