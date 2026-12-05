<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Blog\Actions\DeleteBlogTagAction;
use Studeo\Blog\Actions\SaveBlogTagAction;
use Studeo\Blog\Data\BlogTagData;
use Studeo\Blog\Data\BlogTagInput;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Http\Requests\SaveTagRequest;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Queries\GetBlogTagsQuery;

final class TagController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
    ) {}

    public function index(Request $request, GetBlogTagsQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : null;

        return new JsonResponse(['data' => $query($limit)->values()->all()]);
    }

    public function store(SaveTagRequest $request, SaveBlogTagAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $tag = $action(BlogTagInput::fromValidated($request->validated()), $this->actors->requireId());

            return new JsonResponse(['data' => BlogTagData::fromModel($tag)], 201);
        });
    }

    public function update(SaveTagRequest $request, BlogTag $tag, SaveBlogTagAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $tag, $action): JsonResponse {
            $updated = $action(BlogTagInput::fromValidated($request->validated()), $this->actors->requireId(), $tag);

            return new JsonResponse(['data' => BlogTagData::fromModel($updated)]);
        });
    }

    public function destroy(BlogTag $tag, DeleteBlogTagAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($tag, $action): JsonResponse {
            $action($tag, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }
}
