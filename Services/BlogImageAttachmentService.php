<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Illuminate\Database\Eloquent\Collection;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\BlogImageException;
use Studeo\Blog\Models\BlogImage;

final class BlogImageAttachmentService
{
    public function validateFeaturedImage(?int $featuredImageId, string $uploaderId, ?int $postId = null): void
    {
        if ($featuredImageId === null) {
            return;
        }

        $image = $this->findFeaturedImage($featuredImageId);

        if (! $this->canUseFeaturedImage($image, $uploaderId, $postId)) {
            throw BlogImageException::notOwned();
        }
    }

    /**
     * Reconcile featured image and uploader-owned inline body images for a blog post.
     */
    public function syncForPost(int $postId, string $body, ?int $featuredImageId, string $uploaderId): void
    {
        $this->detachRemovedImages($postId, $body, $featuredImageId);
        $this->attachFeaturedImage($postId, $featuredImageId);
        $this->attachMatchingDraftImages($postId, $body, $uploaderId);
    }

    private function findFeaturedImage(int $featuredImageId): BlogImage
    {
        $image = BlogImage::query()->find($featuredImageId);

        if ($image === null) {
            throw BlogContentNotFoundException::image();
        }

        return $image;
    }

    private function canUseFeaturedImage(BlogImage $image, string $uploaderId, ?int $postId): bool
    {
        return $this->isAlreadyAttachedToPost($image, $postId) || $this->isOwnedUnattachedDraft($image, $uploaderId);
    }

    private function isAlreadyAttachedToPost(BlogImage $image, ?int $postId): bool
    {
        return $postId !== null && $image->imageable_type === 'post' && $image->imageable_id === $postId;
    }

    private function isOwnedUnattachedDraft(BlogImage $image, string $uploaderId): bool
    {
        return $image->user_id === $uploaderId && $image->imageable_id === null;
    }

    private function detachRemovedImages(int $postId, string $body, ?int $featuredImageId): void
    {
        $attached = BlogImage::query()->attachedTo('post', $postId)->get(['id', 'directory']);
        $detachIds = $this->unreferencedImageIds($attached, $body, $featuredImageId);

        if ($detachIds === []) {
            return;
        }

        BlogImage::query()
            ->whereIn('id', $detachIds)
            ->update([
                'imageable_type' => null,
                'imageable_id' => null,
                'updated_at' => now(),
            ]);
    }

    private function attachFeaturedImage(int $postId, ?int $featuredImageId): void
    {
        if ($featuredImageId === null) {
            return;
        }

        BlogImage::query()
            ->whereKey($featuredImageId)
            ->whereNull('imageable_id')
            ->update([
                'imageable_type' => 'post',
                'imageable_id' => $postId,
                'updated_at' => now(),
            ]);
    }

    private function attachMatchingDraftImages(int $postId, string $body, string $uploaderId): void
    {
        if (! $this->mayContainImagePath($body)) {
            return;
        }

        $drafts = BlogImage::query()->where('user_id', $uploaderId)->unattached()->get(['id', 'directory']);
        $attachIds = $this->referencedImageIds($drafts, $body);

        if ($attachIds === []) {
            return;
        }

        BlogImage::query()
            ->whereIn('id', $attachIds)
            ->update([
                'imageable_type' => 'post',
                'imageable_id' => $postId,
                'updated_at' => now(),
            ]);
    }

    private function mayContainImagePath(string $body): bool
    {
        return $body !== '' && str_contains($body, '/');
    }

    /**
     * @param  Collection<int, BlogImage>  $images
     * @return list<int>
     */
    private function unreferencedImageIds(Collection $images, string $body, ?int $featuredImageId): array
    {
        return array_values(array_map(
            static fn (BlogImage $image): int => $image->id,
            $images->filter(fn (BlogImage $image): bool => $this->shouldDetachImage($image, $body, $featuredImageId))->all(),
        ));
    }

    private function shouldDetachImage(BlogImage $image, string $body, ?int $featuredImageId): bool
    {
        return $image->id !== $featuredImageId && ! str_contains($body, $image->directory);
    }

    /**
     * @param  Collection<int, BlogImage>  $images
     * @return list<int>
     */
    private function referencedImageIds(Collection $images, string $body): array
    {
        return array_values(array_map(
            static fn (BlogImage $image): int => $image->id,
            $images->filter(static fn (BlogImage $image): bool => str_contains($body, $image->directory))->all(),
        ));
    }
}
