<?php

declare(strict_types=1);

namespace Studeo\Blog\Data;

use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Support\OutputData;

final readonly class BlogUploadedImageData extends OutputData
{
    public function __construct(
        public int $id,
        public string $directory,
        public string $url,
        public string $srcset,
        public int $width,
        public int $height,
        public string $preset,
    ) {}

    public static function fromModel(BlogImage $image, string $url, string $srcset): self
    {
        return new self(
            id: $image->id,
            directory: $image->directory,
            url: $url,
            srcset: $srcset,
            width: $image->width,
            height: $image->height,
            preset: $image->preset,
        );
    }
}
