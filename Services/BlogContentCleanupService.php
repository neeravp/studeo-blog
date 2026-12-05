<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Images\Images;

final class BlogContentCleanupService
{
    public function __construct(
        private readonly Images $images,
    ) {}

    /**
     * @return array{posts: list<int>, comments: list<int>}
     */
    public function snapshotForCategory(BlogCategory $category): array
    {
        $postIds = $this->intList($category->posts()->pluck('id')->all());

        if ($postIds === []) {
            return $this->emptySnapshot();
        }

        return [
            'posts' => $postIds,
            'comments' => $this->commentIdsForPosts($postIds),
        ];
    }

    /**
     * @return array{posts: list<int>, comments: list<int>}
     */
    public function snapshotForPost(BlogPost $post): array
    {
        $postIds = [$post->id];

        return [
            'posts' => $postIds,
            'comments' => $this->commentIdsForPosts($postIds),
        ];
    }

    /**
     * @param  array{posts: list<int>, comments: list<int>}  $targets
     */
    public function purgeTargets(array $targets): void
    {
        $storedImages = $this->deleteAttachedImages($targets['posts']);
        $this->purgePolymorphicRecords($targets);
        $this->scheduleStoredImageCleanup($storedImages);
    }

    public function purgeComment(int $commentId): void
    {
        $this->purgeTargets(['posts' => [], 'comments' => [$commentId]]);
    }

    /**
     * @param  array{posts: list<int>, comments: list<int>}  $targets
     */
    private function purgePolymorphicRecords(array $targets): void
    {
        $this->purgeByType('post', $targets['posts']);
        $this->purgeByType('comment', $targets['comments']);
    }

    /**
     * @param  list<int>  $postIds
     * @return list<array{directory: string, preset: string}>
     */
    private function deleteAttachedImages(array $postIds): array
    {
        $postImages = $this->collectImagesForPosts($postIds);

        if ($postImages['ids'] !== []) {
            BlogImage::query()->whereIn('id', $postImages['ids'])->delete();
        }

        return $postImages['stored'];
    }

    /**
     * @param  list<int>  $postIds
     * @return array{ids: list<int>, stored: list<array{directory: string, preset: string}>}
     */
    private function collectImagesForPosts(array $postIds): array
    {
        if ($postIds === []) {
            return ['ids' => [], 'stored' => []];
        }

        /** @var Collection<int, BlogImage> $rows */
        $rows = BlogImage::query()
            ->where('imageable_type', 'post')
            ->whereIn('imageable_id', $postIds)
            ->get(['id', 'directory', 'preset']);

        return [
            'ids' => array_values($rows->pluck('id')->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all()),
            'stored' => array_values($rows->map(static fn (BlogImage $image): array => ['directory' => $image->directory, 'preset' => $image->preset])->all()),
        ];
    }

    /**
     * @param  list<array{directory: string, preset: string}>  $storedImages
     */
    private function scheduleStoredImageCleanup(array $storedImages): void
    {
        if ($storedImages === []) {
            return;
        }

        DB::afterCommit(fn () => $this->deleteStoredImages($storedImages));
    }

    /**
     * @param  list<array{directory: string, preset: string}>  $storedImages
     */
    private function deleteStoredImages(array $storedImages): void
    {
        foreach ($storedImages as $entry) {
            $this->images->delete($entry['directory'], $entry['preset']);
        }
    }

    /**
     * @param  list<int>  $postIds
     * @return list<int>
     */
    private function commentIdsForPosts(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }

        return $this->intList(BlogComment::query()->whereIn('post_id', $postIds)->pluck('id')->all());
    }

    /**
     * @param  list<int>  $ids
     */
    private function purgeByType(string $type, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        BlogReaction::query()->where('reactable_type', $type)->whereIn('reactable_id', $ids)->delete();
        BlogFlag::query()->where('flaggable_type', $type)->whereIn('flaggable_id', $ids)->delete();
    }

    /**
     * @return array{posts: list<int>, comments: list<int>}
     */
    private function emptySnapshot(): array
    {
        return ['posts' => [], 'comments' => []];
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<int>
     */
    private function intList(array $values): array
    {
        return array_values(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $values));
    }
}
