<?php

declare(strict_types=1);

namespace Studeo\Blog\Exceptions;

final class UnsupportedTargetTypeException extends BlogException
{
    public static function reactable(string $type): self
    {
        return new self("Unsupported reactable type [{$type}].");
    }

    public static function flaggable(string $type): self
    {
        return new self("Unsupported flaggable type [{$type}].");
    }

    public static function moderatable(string $type): self
    {
        return new self("Unsupported moderation target type [{$type}].");
    }
}
