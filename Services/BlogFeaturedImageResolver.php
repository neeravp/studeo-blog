<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Models\BlogImage;
use Studeo\Images\Images;
use Throwable;

final class BlogFeaturedImageResolver
{
    public function __construct(
        private readonly Images $images,
    ) {}

    /**
     * Resolve master image URL and srcset for an optional featured image record.
     *
     * @return array{url: ?string, srcset: ?string}
     */
    public function resolve(?BlogImage $image): array
    {
        if ($image === null) {
            return ['url' => null, 'srcset' => null];
        }

        try {
            $urls = $this->images->urls($image->directory, $image->preset);
            $url = $this->pickMasterUrl($urls, $image->width);
            $srcset = $this->images->srcset($image->directory, $image->preset);

            return ['url' => $url, 'srcset' => $srcset !== '' ? $srcset : null];
        } catch (Throwable) {
            return ['url' => null, 'srcset' => null];
        }
    }

    public function resolveUrl(?BlogImage $image): ?string
    {
        return $this->resolve($image)['url'];
    }

    /**
     * @param  array<int, string>  $urls
     */
    private function pickMasterUrl(array $urls, int $preferredWidth): ?string
    {
        if (isset($urls[$preferredWidth])) {
            return $urls[$preferredWidth];
        }

        $fallback = end($urls);

        return $this->hasNonEmptyUrl($fallback) ? $fallback : null;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $url
     */
    private function hasNonEmptyUrl(mixed $url): bool
    {
        return is_string($url) && $url !== '';
    }
}
