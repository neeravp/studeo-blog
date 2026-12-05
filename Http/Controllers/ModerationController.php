<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Blog\Actions\ModerateBlogContentAction;
use Studeo\Blog\Actions\SuspendBlogUserAction;
use Studeo\Blog\Actions\UnsuspendBlogUserAction;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\UnsupportedTargetTypeException;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Http\BlogExceptionResponder;
use Studeo\Blog\Http\Requests\ModerateContentRequest;
use Studeo\Blog\Http\Requests\SuspendUserRequest;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Queries\GetActiveSuspensionsQuery;
use Studeo\Blog\Queries\GetPendingModerationQueueQuery;

final class ModerationController
{
    public function __construct(
        private readonly ActorContext $actors,
        private readonly BlogExceptionResponder $responder,
    ) {}

    public function queue(Request $request, GetPendingModerationQueueQuery $query, BlogAuthorizer $authorizer): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', 'string', 'in:post,comment'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $type = isset($validated['type']) ? (string) $validated['type'] : null;
        $authorizedTypes = $this->resolveAuthorizedQueueTypes($authorizer, $this->actors->requireId(), $type);

        return new JsonResponse($query(
            type: $authorizedTypes,
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    public function moderate(
        ModerateContentRequest $request,
        string $type,
        int $id,
        ModerateBlogContentAction $action,
    ): JsonResponse {
        return $this->responder->handle(function () use ($request, $type, $id, $action): JsonResponse {
            $target = $this->resolveModerationTarget($type, $id);
            $status = BlogContentStatus::from((string) $request->validated('status'));
            $moderated = $action($target, $status, $this->actors->requireId());

            return new JsonResponse([
                'data' => [
                    'content_type' => $type,
                    'content_id' => $moderated->id,
                    'status' => $moderated->status->value,
                ],
            ]);
        });
    }

    public function suspend(SuspendUserRequest $request, SuspendBlogUserAction $action): JsonResponse
    {
        $validated = $request->validated();
        $until = isset($validated['suspended_until']) ? (string) $validated['suspended_until'] : null;

        return $this->responder->handle(function () use ($validated, $until, $action): JsonResponse {
            $suspension = $action(
                (string) $validated['user_id'],
                (string) $validated['reason'],
                $this->actors->requireId(),
                $until,
            );

            return new JsonResponse([
                'data' => [
                    'id' => $suspension->id,
                    'user_id' => $suspension->user_id,
                    'reason' => $suspension->reason,
                    'suspended_until' => $suspension->suspended_until?->toIso8601String(),
                ],
            ], 201);
        });
    }

    public function unsuspend(string $userId, UnsuspendBlogUserAction $action): JsonResponse
    {
        return $this->responder->handle(function () use ($userId, $action): JsonResponse {
            $unsuspended = $action($userId, $this->actors->requireId());

            return new JsonResponse(['data' => ['unsuspended' => $unsuspended]]);
        });
    }

    public function suspensions(
        Request $request,
        GetActiveSuspensionsQuery $query,
        BlogAuthorizer $authorizer,
    ): JsonResponse {
        if (! $this->allowsModeration($authorizer, $this->actors->requireId(), BlogAbility::UserSuspend)) {
            throw new AuthorizationException('You are not authorized to view active blog suspensions.');
        }

        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return new JsonResponse($query(
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    /**
     * @return list<string>
     */
    private function resolveAuthorizedQueueTypes(BlogAuthorizer $authorizer, string $actorId, ?string $type): array
    {
        if ($type !== null) {
            return $this->authorizeRequestedQueueType($authorizer, $actorId, $type);
        }

        $allowed = $this->grantedQueueTypes($authorizer, $actorId);

        if ($allowed === []) {
            throw new AuthorizationException('You are not authorized to inspect the blog moderation queue.');
        }

        return $allowed;
    }

    /**
     * @return list<string>
     */
    private function authorizeRequestedQueueType(BlogAuthorizer $authorizer, string $actorId, string $type): array
    {
        $ability = $type === 'post' ? BlogAbility::PostModerate : BlogAbility::CommentModerate;

        if (! $this->allowsModeration($authorizer, $actorId, $ability)) {
            throw new AuthorizationException('You are not authorized to inspect the blog moderation queue.');
        }

        return [$type];
    }

    /**
     * @return list<string>
     */
    private function grantedQueueTypes(BlogAuthorizer $authorizer, string $actorId): array
    {
        $abilities = [
            'post' => BlogAbility::PostModerate,
            'comment' => BlogAbility::CommentModerate,
        ];

        return array_keys(array_filter(
            $abilities,
            fn (BlogAbility $ability): bool => $this->allowsModeration($authorizer, $actorId, $ability),
        ));
    }

    private function allowsModeration(BlogAuthorizer $authorizer, string $actorId, BlogAbility $ability): bool
    {
        return $authorizer->allows(new BlogAuthorizationContext($actorId, $ability));
    }

    private function resolveModerationTarget(string $type, int $id): BlogPost|BlogComment
    {
        return match ($type) {
            'post' => BlogPost::query()->find($id) ?? throw BlogContentNotFoundException::post(),
            'comment' => BlogComment::query()->find($id) ?? throw BlogContentNotFoundException::comment(),
            default => throw UnsupportedTargetTypeException::moderatable($type),
        };
    }
}
