<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Blog\Actions\FlagBlogContentAction;
use Studeo\Blog\Actions\ToggleBlogReactionAction;
use Studeo\Blog\Data\BlogFlagInput;
use Studeo\Blog\Data\BlogReactionInput;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Http\Requests\StoreFlagRequest;
use Studeo\Blog\Http\Requests\ToggleReactionRequest;

final class InteractionController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
    ) {}

    public function toggleReaction(
        ToggleReactionRequest $request,
        ToggleBlogReactionAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['user_id' => $this->actors->requireId()]);
            $result = $action(BlogReactionInput::fromValidated($payload));

            return new JsonResponse(['data' => $result]);
        });
    }

    public function storeFlag(StoreFlagRequest $request, FlagBlogContentAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($request, $action): JsonResponse {
            $payload = array_merge($request->validated(), ['user_id' => $this->actors->requireId()]);
            $flag = $action(BlogFlagInput::fromValidated($payload));

            return new JsonResponse([
                'data' => [
                    'id' => $flag->id,
                    'flaggable_type' => $flag->flaggable_type,
                    'flaggable_id' => $flag->flaggable_id,
                    'reason' => $flag->reason->value,
                ],
            ], 201);
        });
    }
}
