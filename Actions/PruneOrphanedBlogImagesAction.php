<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Support\PublicAction;
use Studeo\Images\Images;

#[PublicAction('Prunes unattached uploaded blog images past the configured orphan TTL.')]
final class PruneOrphanedBlogImagesAction
{
    public function __construct(
        private readonly Images $images,
    ) {}

    public function __invoke(?int $olderThanHours = null): int
    {
        $cutoff = now()->subHours(max(1, $olderThanHours ?? $this->configuredTtlHours()));

        return DB::transaction(function () use ($cutoff): int {
            $stale = $this->findStaleUnattachedImages($cutoff);

            if ($stale->isEmpty()) {
                return 0;
            }

            $stored = $this->extractStoredTargets($stale);
            $this->deleteRecords($stale);
            DB::afterCommit(fn () => $this->deleteStoredImages($stored));

            return count($stored);
        });
    }

    private function configuredTtlHours(): int
    {
        $configured = config('blog.images.orphan_ttl_hours', 24);

        return is_numeric($configured) ? (int) $configured : 24;
    }

    /**
     * @return Collection<int, BlogImage>
     */
    private function findStaleUnattachedImages(mixed $cutoff): Collection
    {
        return BlogImage::query()
            ->unattached()
            ->where('updated_at', '<=', $cutoff)
            ->get(['id', 'directory', 'preset']);
    }

    /**
     * @param  Collection<int, BlogImage>  $stale
     * @return list<array{directory: string, preset: string}>
     */
    private function extractStoredTargets(Collection $stale): array
    {
        return array_values($stale
            ->map(static fn (BlogImage $image): array => ['directory' => $image->directory, 'preset' => $image->preset])
            ->all());
    }

    /**
     * @param  Collection<int, BlogImage>  $stale
     */
    private function deleteRecords(Collection $stale): void
    {
        $ids = $stale->pluck('id')->all();

        BlogImage::query()->whereIn('id', $ids)->delete();
    }

    /**
     * @param  list<array{directory: string, preset: string}>  $stored
     */
    private function deleteStoredImages(array $stored): void
    {
        foreach ($stored as $entry) {
            $this->images->delete($entry['directory'], $entry['preset']);
        }
    }
}
