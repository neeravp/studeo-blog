<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder;
use Studeo\Blog\Data\BlogSlugRedirectData;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogSlugRedirect;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Support\BlogSeoConfig;

/**
 * Resolve a retired category, tag, or post slug to its current canonical target path for HTTP 301 redirection.
 */
final class ResolveBlogSlugRedirectQuery
{
    public function __construct(
        private readonly BlogSeoConfig $seoConfig,
    ) {}

    public function __invoke(
        BlogSlugEntityType|string $entityType,
        string $oldSlug,
        bool $onlyPublic = true,
    ): ?BlogSlugRedirectData {
        $resolvedType = $this->resolveEntityType($entityType);

        if ($this->isInvalidLookup($resolvedType, $oldSlug)) {
            return null;
        }

        /** @var BlogSlugEntityType $resolvedType */
        $redirect = $this->findRedirect($resolvedType, $oldSlug);

        if ($redirect === null) {
            return null;
        }

        return $this->buildRedirectData($resolvedType, $redirect, $oldSlug, $onlyPublic);
    }

    private function resolveEntityType(BlogSlugEntityType|string $entityType): ?BlogSlugEntityType
    {
        if ($entityType instanceof BlogSlugEntityType) {
            return $entityType;
        }

        return BlogSlugEntityType::tryFrom(trim($entityType));
    }

    private function isInvalidLookup(?BlogSlugEntityType $entityType, string $oldSlug): bool
    {
        return $entityType === null || trim($oldSlug) === '';
    }

    private function findRedirect(BlogSlugEntityType $entityType, string $oldSlug): ?BlogSlugRedirect
    {
        return BlogSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->where('old_slug', $oldSlug)
            ->first();
    }

    private function buildRedirectData(
        BlogSlugEntityType $entityType,
        BlogSlugRedirect $redirect,
        string $oldSlug,
        bool $onlyPublic,
    ): ?BlogSlugRedirectData {
        $currentSlug = $this->resolveCurrentSlug($entityType, $redirect->entity_id, $onlyPublic);

        if ($this->isUnresolvableTarget($currentSlug, $oldSlug)) {
            return null;
        }

        /** @var string $currentSlug */
        return new BlogSlugRedirectData(
            entity_type: $entityType,
            entity_id: $redirect->entity_id,
            old_slug: $oldSlug,
            current_slug: $currentSlug,
            target_path: $this->targetPath($entityType, $currentSlug),
        );
    }

    private function resolveCurrentSlug(BlogSlugEntityType $entityType, int $entityId, bool $onlyPublic): ?string
    {
        return match ($entityType) {
            BlogSlugEntityType::Category => $this->resolveCategorySlug($entityId, $onlyPublic),
            BlogSlugEntityType::Tag => $this->resolveTagSlug($entityId),
            BlogSlugEntityType::Post => $this->resolvePostSlug($entityId, $onlyPublic),
        };
    }

    private function resolveCategorySlug(int $categoryId, bool $onlyPublic): ?string
    {
        return BlogCategory::query()
            ->when($onlyPublic, static fn (Builder $query): Builder => $query->enabled())
            ->whereKey($categoryId)
            ->first(['slug'])
            ?->slug;
    }

    private function resolveTagSlug(int $tagId): ?string
    {
        return BlogTag::query()
            ->whereKey($tagId)
            ->first(['slug'])
            ?->slug;
    }

    private function resolvePostSlug(int $postId, bool $onlyPublic): ?string
    {
        return BlogPost::query()
            ->when($onlyPublic, static fn (Builder $query): Builder => $query->publiclyVisible())
            ->whereKey($postId)
            ->first(['slug'])
            ?->slug;
    }

    private function isUnresolvableTarget(?string $currentSlug, string $oldSlug): bool
    {
        return $currentSlug === null || trim($currentSlug) === '' || $currentSlug === $oldSlug;
    }

    private function targetPath(BlogSlugEntityType $entityType, string $currentSlug): string
    {
        return match ($entityType) {
            BlogSlugEntityType::Category => $this->seoConfig->screenPath('category', ['category' => $currentSlug]),
            BlogSlugEntityType::Tag => $this->seoConfig->screenPath('tag', ['tag' => $currentSlug]),
            BlogSlugEntityType::Post => $this->seoConfig->screenPath('post.show', ['post' => $currentSlug]),
        };
    }
}
