<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Support\BlogSeoConfig;
use Studeo\Seo\Data\BreadcrumbItemData;
use Studeo\Seo\Data\SeoMetaData;
use Studeo\Seo\Data\ShareCardData;
use Studeo\Seo\Enums\RobotsDirective;
use Studeo\Seo\Services\CanonicalUrlNormalizer;
use Studeo\Seo\Services\ExcerptGenerator;
use Studeo\Seo\Services\JsonLdBuilder;
use Studeo\Seo\Services\SeoMetadataBuilder;

final class BlogPostSeoBuilder
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogSeoConfig $seoConfig,
        private readonly BlogPostShareCardBuilder $shareCards,
        private readonly CanonicalUrlNormalizer $urls,
        private readonly ExcerptGenerator $excerpts,
        private readonly JsonLdBuilder $jsonLd,
        private readonly SeoMetadataBuilder $seoBuilder,
    ) {}

    public function build(
        BlogPost $post,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
    ): SeoMetaData {
        $path = $this->seoConfig->screenPath('post.show', ['post' => $post->slug], $pathPrefix);
        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);

        if (! $this->shareCards->isPostPublic($post)) {
            return $this->seoBuilder->buildMeta($path, isPublic: false, baseUrl: $resolvedBaseUrl);
        }

        $post->loadMissing(['category', 'tags', 'featuredImage']);

        return $this->buildPublicMeta($post, $path, $baseUrl, $pathPrefix, $resolvedBaseUrl, $generateImage);
    }

    private function buildPublicMeta(
        BlogPost $post,
        string $path,
        ?string $baseUrl,
        ?string $pathPrefix,
        ?string $resolvedBaseUrl,
        bool $generateImage,
    ): SeoMetaData {
        $authors = $this->authors->resolveAuthors([$post->author_id]);
        $author = $authors[$post->author_id] ?? null;
        $shareCard = $this->shareCards->build($post, baseUrl: $baseUrl, pathPrefix: $pathPrefix, generateImage: $generateImage, resolvedAuthors: $authors);
        $schemas = [
            $this->buildBlogPostingSchema($post, $author, $shareCard),
            $this->buildBreadcrumbs($post, $shareCard->canonicalUrl, $resolvedBaseUrl, $pathPrefix),
        ];

        return $this->seoBuilder->buildMeta(
            canonicalUrlOrPath: $path,
            title: $post->title,
            markdownOrDescription: $post->body,
            description: $this->explicitExcerpt($post),
            robots: RobotsDirective::IndexFollow,
            openGraphType: 'article',
            siteName: $this->seoConfig->siteName(),
            imageUrl: $shareCard->imageUrl,
            imageAlt: $post->title,
            publishedTime: $post->published_at ?? $post->created_at,
            modifiedTime: $post->updated_at ?? $post->published_at ?? $post->created_at,
            tags: $this->tagNames($post),
            twitterSite: $this->seoConfig->twitterSite(),
            twitterCreator: $this->twitterCreatorHandle($author),
            jsonLd: $schemas,
            shareCard: $shareCard,
            isPublic: true,
            baseUrl: $resolvedBaseUrl,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildBlogPostingSchema(BlogPost $post, ?BlogAuthorData $author, ShareCardData $shareCard): ?array
    {
        $description = $this->excerpts->generate($this->explicitExcerpt($post) ?? $post->body);

        return $this->jsonLd->blogPosting(
            headline: $post->title,
            url: $shareCard->canonicalUrl,
            description: $description === '' ? null : $description,
            author: $this->shareCards->toSeoAuthor($author),
            publisherName: $this->seoConfig->siteName(),
            image: $shareCard->imageUrl,
            datePublished: $post->published_at ?? $post->created_at,
            dateModified: $post->updated_at ?? $post->published_at ?? $post->created_at,
            keywords: $this->tagNames($post),
            isPublic: true,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildBreadcrumbs(BlogPost $post, string $canonicalUrl, ?string $baseUrl, ?string $pathPrefix): ?array
    {
        $indexUrl = $this->urls->normalize($this->seoConfig->screenPath('index', [], $pathPrefix), baseUrl: $baseUrl);
        $categoryUrl = $this->urls->normalize($this->seoConfig->screenPath('category', ['category' => $post->category->slug], $pathPrefix), baseUrl: $baseUrl);

        return $this->jsonLd->breadcrumbList([
            new BreadcrumbItemData('Blog', $indexUrl),
            new BreadcrumbItemData($post->category->name, $categoryUrl),
            new BreadcrumbItemData($post->title, $canonicalUrl),
        ], isPublic: true);
    }

    private function explicitExcerpt(BlogPost $post): ?string
    {
        return $post->excerpt !== null && trim($post->excerpt) !== '' ? trim($post->excerpt) : null;
    }

    /**
     * @return list<string>
     */
    private function tagNames(BlogPost $post): array
    {
        return array_values(array_map('strval', $post->tags->pluck('name')->all()));
    }

    private function twitterCreatorHandle(?BlogAuthorData $author): ?string
    {
        $username = $author?->username;

        if ($username === null) {
            return null;
        }

        $trimmed = ltrim(trim($username), '@');

        return $trimmed === '' ? null : '@'.$trimmed;
    }
}
