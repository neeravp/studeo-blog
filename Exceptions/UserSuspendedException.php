<?php

declare(strict_types=1);

namespace Studeo\Blog\Exceptions;

final class UserSuspendedException extends BlogException
{
    public static function forReason(string $reason): self
    {
        return new self("Your account is currently suspended from participating in the blog. Reason: {$reason}");
    }
}
