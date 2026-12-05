<?php

declare(strict_types=1);

namespace Studeo\Blog\Support;

use Illuminate\Contracts\Config\Repository;
use Studeo\Blog\Screens;

final class BlogSeoConfig
{
    public function __construct(
        private readonly Repository $config,
    ) {}

    public function baseUrl(?string $override = null): ?string
    {
        return $this->firstNonBlank([$override, $this->string('blog.seo.base_url')]);
    }

    public function siteName(?string $override = null): ?string
    {
        return $this->firstNonBlank([$override, $this->string('blog.seo.site_name'), $this->string('seo.site_name')]);
    }

    public function brandName(?string $override = null): ?string
    {
        return $this->firstNonBlank([$override, $this->string('blog.seo.brand_name'), $this->string('blog.seo.site_name')]);
    }

    public function theme(?string $override = null): ?string
    {
        return $this->firstNonBlank([$override, $this->string('blog.seo.theme')]);
    }

    public function accentColor(?string $override = null): ?string
    {
        return $this->firstNonBlank([$override, $this->string('blog.seo.accent_color')]);
    }

    public function fallbackImageUrl(?string $override = null): ?string
    {
        return $this->firstNonBlank([
            $override,
            $this->string('blog.seo.fallback_image_url'),
            $this->string('seo.og_images.card.fallback_image_url'),
        ]);
    }

    public function twitterSite(?string $override = null): ?string
    {
        return $this->firstNonBlank([$override, $this->string('blog.seo.twitter_site')]);
    }

    public function screenPrefix(?string $override = null): string
    {
        return Screens::prefix($override);
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    public function screenPath(string $screenKey, array $parameters = [], ?string $pathPrefix = null): string
    {
        return Screens::pathFor($screenKey, $parameters, $pathPrefix);
    }

    public function isPublicScreen(string $screenKey): bool
    {
        return Screens::requires($screenKey) === ['read'];
    }

    /**
     * @param  list<string|null>  $candidates
     */
    private function firstNonBlank(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if ($this->isNonBlank($candidate)) {
                return trim((string) $candidate);
            }
        }

        return null;
    }

    private function string(string $key): ?string
    {
        $value = $this->config->get($key);

        return $this->isNonBlank($value) ? trim((string) $value) : null;
    }

    private function isNonBlank(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
