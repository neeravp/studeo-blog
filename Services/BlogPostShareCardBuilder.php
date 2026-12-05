<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Support\BlogSeoConfig;
use Studeo\Seo\Data\AuthorData;
use Studeo\Seo\Data\ShareCardData;
use Studeo\Seo\Services\OgImageGenerator;
use Studeo\Seo\Services\SeoMetadataBuilder;

final class BlogPostShareCardBuilder
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogGuestAccessService $guestAccess,
        private readonly BlogSeoConfig $seoConfig,
        private readonly BlogFeaturedImageResolver $featuredImages,
        private readonly SeoMetadataBuilder $seoBuilder,
        private readonly OgImageGenerator $ogImages,
    ) {}

    public function isPostPublic(BlogPost $post): bool
    {
        if (! $this->allowsPublicPostDisplay($post)) {
            return false;
        }

        $post->loadMissing(['category']);

        return $this->hasEnabledCategory($post);
    }

    /**
     * @param  array<string, BlogAuthorData>|null  $resolvedAuthors
     */
    public function build(
        BlogPost $post,
        ?int $commentId = null,
        ?string $baseUrl = null,
        ?string $pathPrefix = null,
        bool $generateImage = true,
        ?array $resolvedAuthors = null,
    ): ShareCardData {
        $path = $this->seoConfig->screenPath('post.show', ['post' => $post->slug], $pathPrefix);
        $fragment = $commentId !== null ? "comment-{$commentId}" : null;
        $resolvedBaseUrl = $this->seoConfig->baseUrl($baseUrl);
        $target = $this->resolveTargetContent($post, $commentId);

        if ($target === null) {
            return $this->seoBuilder->buildShareCard($path, $fragment, isPublic: false, baseUrl: $resolvedBaseUrl);
        }

        return $this->buildPublicCard($post, $target, $path, $fragment, $resolvedBaseUrl, $generateImage, $resolvedAuthors);
    }

    public function toSeoAuthor(?BlogAuthorData $author): ?AuthorData
    {
        return $author === null ? null : new AuthorData(name: $author->name, handle: $author->username);
    }

    private function allowsPublicPostDisplay(BlogPost $post): bool
    {
        return $this->guestAccess->allowsGuestReading()
            && (bool) ($post->is_enabled ?? true)
            && $post->isActive()
            && $post->isPublished();
    }

    private function hasEnabledCategory(BlogPost $post): bool
    {
        return $post->category !== null && (bool) ($post->category->is_enabled ?? true);
    }

    /**
     * @return array{markdown: string, excerpt: ?string, author_id: string}|null
     */
    private function resolveTargetContent(BlogPost $post, ?int $commentId): ?array
    {
        if (! $this->isPostPublic($post)) {
            return null;
        }

        $post->loadMissing(['category', 'tags', 'featuredImage']);

        return $commentId !== null
            ? $this->findActiveCommentTarget($post->id, $commentId)
            : ['markdown' => $post->body, 'excerpt' => $this->nonBlankExcerpt($post->excerpt), 'author_id' => $post->author_id];
    }

    /**
     * @return array{markdown: string, excerpt: ?string, author_id: string}|null
     */
    private function findActiveCommentTarget(int $postId, int $commentId): ?array
    {
        $comment = BlogComment::query()->where('post_id', $postId)->whereKey($commentId)->active()->first();

        return $comment === null ? null : ['markdown' => $comment->body, 'excerpt' => null, 'author_id' => $comment->author_id];
    }

    /**
     * @param  array{markdown: string, excerpt: ?string, author_id: string}  $target
     * @param  array<string, BlogAuthorData>|null  $resolvedAuthors
     */
    private function buildPublicCard(
        BlogPost $post,
        array $target,
        string $path,
        ?string $fragment,
        ?string $baseUrl,
        bool $generateImage,
        ?array $resolvedAuthors,
    ): ShareCardData {
        $author = $this->resolveAuthor($target['author_id'], $resolvedAuthors);
        $featuredUrl = $this->featuredImages->resolveUrl($post->featuredImage);
        $card = $this->assemblePublicCard($post, $target, $author, $path, $fragment, $baseUrl, $featuredUrl);

        if (! $this->shouldGenerateOgImage($featuredUrl, $generateImage)) {
            return $card;
        }

        $generatedUrl = $this->ogImages->generateForShareCard($card, true);

        return $generatedUrl !== null ? $this->withImageUrl($card, $generatedUrl) : $card;
    }

    /**
     * @param  array<string, BlogAuthorData>|null  $resolvedAuthors
     */
    private function resolveAuthor(string $authorId, ?array $resolvedAuthors): ?BlogAuthorData
    {
        if ($resolvedAuthors !== null) {
            return $resolvedAuthors[$authorId] ?? null;
        }

        return $this->authors->resolveAuthors([$authorId])[$authorId] ?? null;
    }

    /**
     * @param  array{markdown: string, excerpt: ?string, author_id: string}  $target
     */
    private function assemblePublicCard(
        BlogPost $post,
        array $target,
        ?BlogAuthorData $author,
        string $path,
        ?string $fragment,
        ?string $baseUrl,
        ?string $featuredUrl,
    ): ShareCardData {
        $stats = ['comments' => (int) ($post->comments_count ?? 0), 'likes' => (int) ($post->likes_count ?? 0), 'views' => (int) ($post->views_count ?? 0)];
        $tags = array_values(array_map('strval', $post->tags->pluck('name')->all()));
        $imageUrl = $featuredUrl ?? $this->seoConfig->fallbackImageUrl();

        return $this->seoBuilder->buildShareCard(
            $path, $fragment, $post->title, $target['markdown'], $target['excerpt'], $post->category->name,
            $this->toSeoAuthor($author), $tags, $stats, $imageUrl, $post->title,
            $this->seoConfig->brandName(), $this->seoConfig->theme(), $this->seoConfig->accentColor(),
            true, true, $baseUrl,
        );
    }

    private function shouldGenerateOgImage(?string $featuredUrl, bool $generateImage): bool
    {
        return $featuredUrl === null && $generateImage;
    }

    private function nonBlankExcerpt(?string $excerpt): ?string
    {
        return $excerpt !== null && trim($excerpt) !== '' ? trim($excerpt) : null;
    }

    private function withImageUrl(ShareCardData $card, string $imageUrl): ShareCardData
    {
        return new ShareCardData(
            $card->canonicalUrl, $card->shareUrl, $card->title, $card->excerpt, $card->eyebrow,
            $card->author, $card->tags, $card->stats, $imageUrl, $card->imageAlt, $card->imagePayload, $card->isPublic,
        );
    }
}
