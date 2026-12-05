<?php

declare(strict_types=1);

namespace Studeo\Blog\Exceptions;

final class PostLockedException extends BlogException
{
    public static function forComments(): self
    {
        return new self('This post is locked and does not accept new comments.');
    }

    public static function forCommentEdits(): self
    {
        return new self('This post is locked and existing comments cannot be edited.');
    }
}
