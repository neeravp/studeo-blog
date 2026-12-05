<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Blog\Actions\DeleteBlogCategoryAction;
use Studeo\Blog\Actions\PinBlogCategoryAction;
use Studeo\Blog\Actions\SaveBlogCategoryAction;
use Studeo\Blog\Actions\ToggleBlogCategoryEnabledAction;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogCategoryData;
use Studeo\Blog\Data\BlogCategoryInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Http\Requests\SaveCategoryRequest;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Queries\GetBlogCategoriesQuery;

final class CategoryController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
    ) {}

    public function index(Request $request, GetBlogCategoriesQuery $query, BlogAuthorizer $authorizer): JsonResponse
    {
        $categories = $query($this->shouldIncludeDisabled($request, $authorizer));

        return new JsonResponse(['data' => $categories->values()->all()]);
    }

    public function store(SaveCategoryRequest $request, SaveBlogCategoryAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $input = BlogCategoryInput::fromValidated($request->validated());
            $category = $action($input, $this->actors->requireId());

            return new JsonResponse(['data' => BlogCategoryData::fromModel($category)], 201);
        });
    }

    public function update(
        SaveCategoryRequest $request,
        BlogCategory $category,
        SaveBlogCategoryAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $category, $action): JsonResponse {
            $input = BlogCategoryInput::fromValidated($request->validated());
            $updated = $action($input, $this->actors->requireId(), $category);

            return new JsonResponse(['data' => BlogCategoryData::fromModel($updated)]);
        });
    }

    public function destroy(BlogCategory $category, DeleteBlogCategoryAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($category, $action): JsonResponse {
            $action($category, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }

    public function pin(Request $request, BlogCategory $category, PinBlogCategoryAction $action): JsonResponse
    {
        $validated = $request->validate(['pinned' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $category, $action): JsonResponse {
            $updated = $action($category, $this->actors->requireId(), (bool) $validated['pinned']);

            return new JsonResponse(['data' => BlogCategoryData::fromModel($updated)]);
        });
    }

    public function enabled(
        Request $request,
        BlogCategory $category,
        ToggleBlogCategoryEnabledAction $action,
    ): JsonResponse {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $category, $action): JsonResponse {
            $updated = $action($category, $this->actors->requireId(), (bool) $validated['enabled']);

            return new JsonResponse(['data' => BlogCategoryData::fromModel($updated)]);
        });
    }

    private function shouldIncludeDisabled(Request $request, BlogAuthorizer $authorizer): bool
    {
        return $request->boolean('include_disabled') && $this->canIncludeDisabled($authorizer);
    }

    private function canIncludeDisabled(BlogAuthorizer $authorizer): bool
    {
        $actorId = $this->actors->optionalId();

        if ($actorId === null) {
            return false;
        }

        return $this->allowsCategoryAdminAbility($actorId, $authorizer);
    }

    private function allowsCategoryAdminAbility(string $actorId, BlogAuthorizer $authorizer): bool
    {
        return $authorizer->allows(new BlogAuthorizationContext($actorId, BlogAbility::CategoryEnable))
            || $authorizer->allows(new BlogAuthorizationContext($actorId, BlogAbility::CategoryUpdate));
    }
}
