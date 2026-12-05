<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogSlugRedirect;

final class BlogSlugRedirectService
{
    public function recordSlugChange(
        BlogSlugEntityType $entityType,
        int $entityId,
        ?string $previousSlug,
        string $currentSlug,
    ): void {
        $this->deleteStaleForSlug($entityType, $currentSlug);

        if (! $this->shouldRecordRedirect($previousSlug, $currentSlug)) {
            return;
        }

        BlogSlugRedirect::query()->updateOrCreate(
            [
                'entity_type' => $entityType->value,
                'old_slug' => (string) $previousSlug,
            ],
            [
                'entity_id' => $entityId,
            ],
        );
    }

    public function forgetForEntity(BlogSlugEntityType $entityType, int $entityId): void
    {
        BlogSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->where('entity_id', $entityId)
            ->delete();
    }

    /**
     * @param  list<int>  $entityIds
     */
    public function forgetForEntities(BlogSlugEntityType $entityType, array $entityIds): void
    {
        if ($entityIds === []) {
            return;
        }

        BlogSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->whereIn('entity_id', $entityIds)
            ->delete();
    }

    private function deleteStaleForSlug(BlogSlugEntityType $entityType, string $slug): void
    {
        BlogSlugRedirect::query()
            ->where('entity_type', $entityType->value)
            ->where('old_slug', $slug)
            ->delete();
    }

    private function shouldRecordRedirect(?string $previousSlug, string $currentSlug): bool
    {
        return $previousSlug !== null && trim($previousSlug) !== '' && $previousSlug !== $currentSlug;
    }
}
