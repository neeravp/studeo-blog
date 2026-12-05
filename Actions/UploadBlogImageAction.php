<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use SplFileInfo;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogUploadedImageData;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogImageUploaded;
use Studeo\Blog\Exceptions\BlogImageException;
use Studeo\Blog\Models\BlogImage;
use Studeo\Blog\Services\BlogParticipationGuard;
use Studeo\Images\Data\StoredImage;
use Studeo\Images\Exceptions\ImageRejected;
use Studeo\Images\Images;
use Throwable;

final class UploadBlogImageAction
{
    /**
     * @var list<BlogAbility>
     */
    private const array AUTHORING_ABILITIES = [
        BlogAbility::PostCreate,
        BlogAbility::PostUpdate,
    ];

    public function __construct(
        private readonly Images $images,
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogParticipationGuard $participation,
    ) {}

    /**
     * Validate, process, and store an uploaded blog post image via studeo/images.
     */
    public function __invoke(string|SplFileInfo $source, string $actorId): BlogUploadedImageData
    {
        $this->authorizeUpload($actorId);
        $this->guardUploadsEnabled();
        $this->participation->ensureNotSuspended($actorId);

        $stored = $this->storeImage($source, $this->resolvePreset());
        $image = $this->persistAndDispatch($stored, $actorId);

        return $this->toUploadedImageData($image, $stored);
    }

    private function authorizeUpload(string $actorId): void
    {
        if (! $this->hasAnyAuthoringAbility($actorId)) {
            throw new AuthorizationException('You are not authorized to upload blog images.');
        }
    }

    private function hasAnyAuthoringAbility(string $actorId): bool
    {
        return array_any(
            self::AUTHORING_ABILITIES,
            fn (BlogAbility $ability): bool => $this->authorizer->allows(new BlogAuthorizationContext($actorId, $ability)),
        );
    }

    private function guardUploadsEnabled(): void
    {
        if (! (bool) config('blog.images.enabled', true)) {
            throw BlogImageException::uploadsDisabled();
        }
    }

    private function resolvePreset(): string
    {
        $preset = config('blog.images.preset', 'image');

        return $this->isValidPreset($preset) ? $preset : 'image';
    }

    /**
     * @phpstan-assert-if-true non-empty-string $preset
     */
    private function isValidPreset(mixed $preset): bool
    {
        return is_string($preset) && $preset !== '';
    }

    private function storeImage(string|SplFileInfo $source, string $preset): StoredImage
    {
        try {
            return $this->images->store($source, $preset);
        } catch (ImageRejected $exception) {
            throw BlogImageException::rejected($exception->reason);
        } catch (Throwable $exception) {
            throw BlogImageException::storageFailed($exception->getMessage());
        }
    }

    private function persistAndDispatch(StoredImage $stored, string $actorId): BlogImage
    {
        try {
            return DB::transaction(function () use ($stored, $actorId): BlogImage {
                $image = $this->createImageRecord($stored, $actorId);
                $this->dispatchUploadedEvent($image);

                return $image;
            });
        } catch (Throwable $exception) {
            $this->images->delete($stored->directory, $stored->preset);

            throw $exception;
        }
    }

    private function createImageRecord(StoredImage $stored, string $actorId): BlogImage
    {
        return BlogImage::create([
            'user_id' => $actorId,
            'disk' => $stored->disk,
            'directory' => $stored->directory,
            'preset' => $stored->preset,
            'width' => $stored->width,
            'height' => $stored->height,
        ]);
    }

    private function dispatchUploadedEvent(BlogImage $image): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogImageUploaded(
            imageId: $image->id,
            userId: $image->user_id,
            directory: $image->directory,
            preset: $image->preset,
            width: $image->width,
            height: $image->height,
        )));
    }

    private function toUploadedImageData(BlogImage $image, StoredImage $stored): BlogUploadedImageData
    {
        $urls = $this->images->urls($stored->directory, $stored->preset);
        $masterUrl = $urls[$stored->width] ?? (reset($urls) ?: '');
        $srcset = $this->images->srcset($stored->directory, $stored->preset);

        return BlogUploadedImageData::fromModel($image, $masterUrl, $srcset);
    }
}
