<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Studeo\Blog\Actions\UploadBlogImageAction;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Http\Requests\UploadImageRequest;

final class ImageController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
    ) {}

    public function store(UploadImageRequest $request, UploadBlogImageAction $action): JsonResponse
    {
        $file = $request->file('image');

        if (! $file instanceof UploadedFile) {
            return new JsonResponse(['message' => 'A valid uploaded image file is required.'], 422);
        }

        return $this->responder->handle(function () use ($file, $action): JsonResponse {
            $uploaded = $action($file, $this->actors->requireId());

            return new JsonResponse(['data' => $uploaded], 201);
        });
    }
}
