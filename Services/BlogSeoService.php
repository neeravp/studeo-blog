<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Data\BlogSlugRedirectData;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Support\BlogSeoConfig;
use Studeo\Seo\Data\SeoMetaData;
use Studeo\Seo\Data\ShareCardData;
use Studeo\Seo\Services\CanonicalUrlNormalizer;
use Studeo\Seo\Services\JsonLdSerializer;

final class BlogSeoService
{
    public function __construct(
        private readonly BlogGuestAccessService $guestAccess,
        private readonly BlogSeoConfig $seoConfig,
        private readonly BlogPostSeoBuilder $postSeo,
        private readonly BlogPostShareCardBuilder $shareCards,
        private readonly BlogListingSeoBuilder $listings,
        private readonly CanonicalUrlNormalizer $urls,
        private readonly JsonLdSerializer $serializer,
    ) {}

    public function forPost(BlogPost $post, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData
    {
        return $this->postSeo->build($post, $baseUrl, $pathPrefix, $generateImage);
    }

    public function forPostShareCard(
        BlogPost $post,
        ?int $commentId = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): ShareCardData {
        return $this->shareCards->build($post, $commentId, $baseUrl, $pathPrefix, $generateImage);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forIndex(
        array $query = [],
        ?string $title = null,
        ?string $description = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        return $this->listings->buildListing(
            $this->seoConfig->screenPath('index', [], $pathPrefix), $query, 'latest', 'sort',
            $title ?? ($this->seoConfig->siteName() ?? 'Blog'), $description,
            $this->guestAccess->allowsGuestReading(), $baseUrl, [], $generateImage,
        );
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forCategory(
        BlogCategory $category,
        array $query = [],
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        $path = $this->seoConfig->screenPath('category', ['category' => $category->slug], $pathPrefix);

        return $this->listings->buildListing(
            $path, $query, 'latest', 'sort', $category->name, $category->description,
            $this->allowsCategoryDisplay($category), $baseUrl,
            [$this->listings->breadcrumbs($category->name, $path, $baseUrl, $pathPrefix)], $generateImage,
        );
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forTag(
        BlogTag $tag,
        array $query = [],
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        $path = $this->seoConfig->screenPath('tag', ['tag' => $tag->slug], $pathPrefix);

        return $this->listings->buildListing(
            $path, $query, 'latest', 'sort', $tag->name, null,
            $this->guestAccess->allowsGuestReading(), $baseUrl,
            [$this->listings->breadcrumbs($tag->name, $path, $baseUrl, $pathPrefix)], $generateImage,
        );
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function forLeaderboard(
        array $query = [],
        ?string $title = null,
        ?string $description = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        return $this->listings->buildListing(
            $this->seoConfig->screenPath('leaderboard', [], $pathPrefix), $query, 'all_time', 'period',
            $title ?? 'Leaderboard', $description, $this->guestAccess->allowsGuestReading(),
            $baseUrl, [], $generateImage,
        );
    }

    public function forSearch(?string $title = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData
    {
        return $this->listings->buildSearch($title, $baseUrl, $pathPrefix);
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    public function forScreen(
        string $screenKey,
        array $parameters = [],
        ?string $title = null,
        ?string $description = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
    ): SeoMetaData {
        return $this->listings->buildScreen($screenKey, $parameters, $title, $description, $baseUrl, $pathPrefix);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function canonicalPostUrl(BlogPost|string $postOrSlug, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null): string
    {
        return $this->urls->normalize($this->postPath($postOrSlug, $pathPrefix), $query, $this->seoConfig->baseUrl($baseUrl));
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function postShareUrl(
        BlogPost|string $postOrSlug,
        ?int $commentId = null,
        array $query = [],
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
    ): string {
        $fragment = $commentId !== null ? "comment-{$commentId}" : null;

        return $this->urls->normalizeShareUrl($this->postPath($postOrSlug, $pathPrefix), $fragment, $query, $this->seoConfig->baseUrl($baseUrl));
    }

    public function canonicalUrlForRedirect(BlogSlugRedirectData $redirect, ?string $baseUrl = null, ?string $pathPrefix = null): string
    {
        $path = $this->seoConfig->screenPath($this->screenKeyForEntity($redirect), [$redirect->entity_type->value => $redirect->current_slug], $pathPrefix);

        return $this->urls->normalize($path, baseUrl: $this->seoConfig->baseUrl($baseUrl));
    }

    public function serializeJsonLd(SeoMetaData $meta): ?string
    {
        return $this->serializer->encodeGraph($meta->jsonLd, $meta->isPublic);
    }

    private function allowsCategoryDisplay(BlogCategory $category): bool
    {
        return $this->guestAccess->allowsGuestReading() && (bool) ($category->is_enabled ?? true);
    }

    private function postPath(BlogPost|string $postOrSlug, ?string $pathPrefix): string
    {
        $slug = $postOrSlug instanceof BlogPost ? $postOrSlug->slug : $postOrSlug;

        return $this->seoConfig->screenPath('post.show', ['post' => $slug], $pathPrefix);
    }

    private function screenKeyForEntity(BlogSlugRedirectData $redirect): string
    {
        return match ($redirect->entity_type->value) {
            'category' => 'category',
            'tag' => 'tag',
            default => 'post.show',
        };
    }
}
