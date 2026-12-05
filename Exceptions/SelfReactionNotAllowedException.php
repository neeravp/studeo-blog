<?php

declare(strict_types=1);

namespace Studeo\Blog\Exceptions;

final class SelfReactionNotAllowedException extends BlogException
{
    public static function forVote(): self
    {
        return new self('You cannot vote or react to your own content.');
    }
}
