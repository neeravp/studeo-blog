<?php

declare(strict_types=1);

namespace Studeo\Blog\Exceptions;

final class BlogContentNotFoundException extends BlogException
{
    public static function category(): self
    {
        return new self('Blog category not found.');
    }

    public static function tag(): self
    {
        return new self('Blog tag not found.');
    }

    public static function post(): self
    {
        return new self('Blog post not found.');
    }

    public static function comment(): self
    {
        return new self('Blog comment not found.');
    }

    public static function image(): self
    {
        return new self('Blog image not found.');
    }

    public static function reactable(string $type, int $id): self
    {
        return new self("Reactable target {$type} #{$id} not found.");
    }

    public static function flaggable(string $type, int $id): self
    {
        return new self("Flaggable target {$type} #{$id} not found.");
    }
}
