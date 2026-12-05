<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Exceptions\UserSuspendedException;
use Studeo\Blog\Models\BlogUserSuspension;

final class BlogParticipationGuard
{
    public function ensureNotSuspended(string $userId): void
    {
        $suspension = BlogUserSuspension::query()
            ->where('user_id', $userId)
            ->active()
            ->first();

        if ($suspension !== null) {
            throw UserSuspendedException::forReason($suspension->reason);
        }
    }
}
