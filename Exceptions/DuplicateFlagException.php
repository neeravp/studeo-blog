<?php

declare(strict_types=1);

namespace Studeo\Blog\Exceptions;

final class DuplicateFlagException extends BlogException
{
    public static function alreadyFlagged(): self
    {
        return new self('You have already flagged this content.');
    }
}
