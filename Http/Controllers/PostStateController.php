<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Blog\Actions\LockBlogPostAction;
use Studeo\Blog\Actions\PinBlogPostAction;
use Studeo\Blog\Actions\PublishBlogPostAction;
use Studeo\Blog\Actions\ToggleBlogPostEnabledAction;
use Studeo\Blog\Actions\UnpublishBlogPostAction;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogPostData;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogFeaturedImageResolver;

final class PostStateController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    public function publish(Request $request, BlogPost $post, PublishBlogPostAction $action): JsonResponse
    {
        $validated = $request->validate(['published_at' => ['nullable', 'date']]);
        $publishedAt = isset($validated['published_at']) ? (string) $validated['published_at'] : null;

        return $this->responder->handle(function () use ($publishedAt, $post, $action): JsonResponse {
            $updated = $action($post, $this->actors->requireId(), $publishedAt);

            return $this->postResponse($updated);
        });
    }

    public function unpublish(BlogPost $post, UnpublishBlogPostAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($post, $action): JsonResponse {
            $updated = $action($post, $this->actors->requireId());

            return $this->postResponse($updated);
        });
    }

    public function pin(Request $request, BlogPost $post, PinBlogPostAction $action): JsonResponse
    {
        $validated = $request->validate(['pinned' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $post, $action): JsonResponse {
            $updated = $action($post, $this->actors->requireId(), (bool) $validated['pinned']);

            return $this->postResponse($updated);
        });
    }

    public function lock(Request $request, BlogPost $post, LockBlogPostAction $action): JsonResponse
    {
        $validated = $request->validate(['locked' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $post, $action): JsonResponse {
            $updated = $action($post, $this->actors->requireId(), (bool) $validated['locked']);

            return $this->postResponse($updated);
        });
    }

    public function enabled(
        Request $request,
        BlogPost $post,
        ToggleBlogPostEnabledAction $action,
    ): JsonResponse {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);

        return $this->responder->handle(function () use ($validated, $post, $action): JsonResponse {
            $updated = $action($post, $this->actors->requireId(), (bool) $validated['enabled']);

            return $this->postResponse($updated);
        });
    }

    private function postResponse(BlogPost $post): JsonResponse
    {
        $loaded = $post->load(['category', 'tags', 'featuredImage']);
        $image = $this->featuredImages->resolve($loaded->featuredImage);

        return new JsonResponse([
            'data' => BlogPostData::fromModel(
                post: $loaded,
                bodyHtml: $this->markdown->render($loaded->body),
                featuredImageUrl: $image['url'],
                featuredImageSrcset: $image['srcset'],
            ),
        ]);
    }
}
