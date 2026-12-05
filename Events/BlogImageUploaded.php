<?php

declare(strict_types=1);

namespace Studeo\Blog\Events;

final readonly class BlogImageUploaded
{
    public function __construct(
        public int $imageId,
        public string $userId,
        public string $directory,
        public string $preset,
        public int $width,
        public int $height,
    ) {}
}
