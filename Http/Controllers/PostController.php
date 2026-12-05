<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Blog\Actions\CreateBlogPostAction;
use Studeo\Blog\Actions\DeleteBlogPostAction;
use Studeo\Blog\Actions\UpdateBlogPostAction;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogPostData;
use Studeo\Blog\Data\BlogPostInput;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Http\Requests\SavePostRequest;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Queries\GetBlogPostBySlugQuery;
use Studeo\Blog\Queries\GetPublishedBlogPostsQuery;
use Studeo\Blog\Services\BlogFeaturedImageResolver;

final class PostController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    public function index(Request $request, GetPublishedBlogPostsQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'min:1'],
            'tag' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'string', 'in:latest,oldest,popular,most_commented'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return new JsonResponse($query(
            categoryId: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            tagSlug: isset($validated['tag']) ? (string) $validated['tag'] : null,
            sort: (string) ($validated['sort'] ?? 'latest'),
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    public function show(Request $request, string $slug, GetBlogPostBySlugQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'comment_sort' => ['nullable', 'string', 'in:oldest,newest,votes'],
        ]);

        $detail = $query(
            $slug,
            $this->actors->optionalId(),
            (string) ($validated['comment_sort'] ?? 'oldest'),
        );

        if ($detail === null) {
            return new JsonResponse(['message' => 'Post not found.'], 404);
        }

        return new JsonResponse(['data' => $detail]);
    }

    public function store(SavePostRequest $request, CreateBlogPostAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['author_id' => $this->actors->requireId()]);
            $post = $action(BlogPostInput::fromValidated($payload));

            return $this->postResponse($post, 201);
        });
    }

    public function update(
        SavePostRequest $request,
        BlogPost $post,
        UpdateBlogPostAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $post, $action): JsonResponse {
            $actorId = $this->actors->requireId();
            $payload = array_merge($request->validated(), ['author_id' => $actorId]);
            $updated = $action($post, BlogPostInput::fromValidated($payload), $actorId);

            return $this->postResponse($updated, 200);
        });
    }

    public function destroy(BlogPost $post, DeleteBlogPostAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($post, $action): JsonResponse {
            $action($post, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }

    private function postResponse(BlogPost $post, int $status): JsonResponse
    {
        $image = $this->featuredImages->resolve($post->featuredImage);

        return new JsonResponse([
            'data' => BlogPostData::fromModel(
                post: $post,
                bodyHtml: $this->markdown->render($post->body),
                featuredImageUrl: $image['url'],
                featuredImageSrcset: $image['srcset'],
            ),
        ], $status);
    }
}
