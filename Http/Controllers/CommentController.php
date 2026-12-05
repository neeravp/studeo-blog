<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Blog\Actions\CreateBlogCommentAction;
use Studeo\Blog\Actions\DeleteBlogCommentAction;
use Studeo\Blog\Actions\UpdateBlogCommentAction;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogCommentData;
use Studeo\Blog\Data\BlogCommentInput;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Http\Requests\StoreCommentRequest;
use Studeo\Blog\Http\Requests\UpdateBodyRequest;
use Studeo\Blog\Models\BlogComment;

final class CommentController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
        private readonly BlogMarkdownRenderer $markdown,
    ) {}

    public function store(StoreCommentRequest $request, CreateBlogCommentAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['author_id' => $this->actors->requireId()]);
            $comment = $action(BlogCommentInput::fromValidated($payload));

            return new JsonResponse([
                'data' => BlogCommentData::fromModel($comment, bodyHtml: $this->markdown->renderInline($comment->body)),
            ], 201);
        });
    }

    public function update(
        UpdateBodyRequest $request,
        BlogComment $comment,
        UpdateBlogCommentAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $comment, $action): JsonResponse {
            $updated = $action($comment, (string) $request->validated('body'), $this->actors->requireId());

            return new JsonResponse([
                'data' => BlogCommentData::fromModel($updated, bodyHtml: $this->markdown->renderInline($updated->body)),
            ]);
        });
    }

    public function destroy(BlogComment $comment, DeleteBlogCommentAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($comment, $action): JsonResponse {
            $action($comment, $this->actors->requireId());

            return new JsonResponse(null, 204);
        });
    }
}
