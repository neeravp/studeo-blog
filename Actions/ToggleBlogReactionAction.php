<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Contracts\BlogReactableContract;
use Studeo\Blog\Data\BlogReactionInput;
use Studeo\Blog\Data\BlogReactionResultData;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Events\BlogReactionToggled;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\SelfReactionNotAllowedException;
use Studeo\Blog\Exceptions\UnsupportedTargetTypeException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Services\BlogParticipationGuard;
use Studeo\Blog\Services\BlogReactionReputationService;

final class ToggleBlogReactionAction
{
    public function __construct(
        private readonly AwardBlogReputationPointsAction $awardPoints,
        private readonly BlogAuthorizer $authorizer,
        private readonly BlogReactionReputationService $reputation,
        private readonly Dispatcher $events,
        private readonly BlogParticipationGuard $participation,
    ) {}

    /**
     * Toggle a scoped vote or bookmark reaction on a blog post or comment.
     */
    public function __invoke(BlogReactionInput $data): BlogReactionResultData
    {
        $this->authorizeReaction($data);

        return DB::transaction(function () use ($data): BlogReactionResultData {
            $this->participation->ensureNotSuspended($data->user_id);

            $requestedType = $data->type instanceof BlogReactionType ? $data->type : BlogReactionType::from($data->type);
            $result = $this->executeToggle($data, $requestedType);
            $this->dispatchToggledEvent($data, $requestedType, $result->action);

            return $result;
        });
    }

    private function authorizeReaction(BlogReactionInput $data): void
    {
        $context = new BlogAuthorizationContext(
            actorId: $data->user_id,
            ability: $this->resolveReactionAbility($data->reactable_type),
            subject: $data->reactable_id,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to react to this blog content.');
        }
    }

    private function resolveReactionAbility(string $reactableType): BlogAbility
    {
        return match ($reactableType) {
            'post' => BlogAbility::PostReact,
            'comment' => BlogAbility::CommentReact,
            default => throw UnsupportedTargetTypeException::reactable($reactableType),
        };
    }

    private function executeToggle(BlogReactionInput $data, BlogReactionType $requestedType): BlogReactionResultData
    {
        $target = $this->resolveTargetModel($data->reactable_type, $data->reactable_id);
        $scope = $requestedType->scope();

        if ($this->isSelfVote($scope, $data->user_id, $target->getAuthorId())) {
            throw SelfReactionNotAllowedException::forVote();
        }

        $existing = $this->findExistingReaction($data, $scope);

        return $existing !== null
            ? $this->handleExistingReaction($existing, $data, $target, $requestedType)
            : $this->handleNewReaction($data, $target, $requestedType);
    }

    private function resolveTargetModel(string $type, int $id): BlogReactableContract
    {
        $model = match ($type) {
            'post' => BlogPost::find($id),
            'comment' => BlogComment::find($id),
            default => null,
        };

        if ($model === null) {
            throw BlogContentNotFoundException::reactable($type, $id);
        }

        return $model;
    }

    private function isSelfVote(string $scope, string $userId, string $authorId): bool
    {
        return $scope === 'vote' && $userId === $authorId;
    }

    private function findExistingReaction(BlogReactionInput $data, string $scope): ?BlogReaction
    {
        return BlogReaction::query()
            ->where('user_id', $data->user_id)
            ->where('reactable_type', $data->reactable_type)
            ->where('reactable_id', $data->reactable_id)
            ->where('scope', $scope)
            ->lockForUpdate()
            ->first();
    }

    private function handleExistingReaction(BlogReaction $existing, BlogReactionInput $data, BlogReactableContract $target, BlogReactionType $requestedType): BlogReactionResultData
    {
        if ($existing->type === $requestedType) {
            $this->removeReaction($existing, $target, $data->reactable_type, $data->user_id);

            return new BlogReactionResultData(action: 'removed', reaction: null);
        }

        $this->switchReaction($existing, $target, $data->reactable_type, $data->user_id, $requestedType);

        return new BlogReactionResultData(action: 'switched', reaction: $existing);
    }

    private function handleNewReaction(BlogReactionInput $data, BlogReactableContract $target, BlogReactionType $requestedType): BlogReactionResultData
    {
        $reaction = BlogReaction::create([
            'user_id' => $data->user_id, 'reactable_type' => $data->reactable_type,
            'reactable_id' => $data->reactable_id, 'scope' => $requestedType->scope(), 'type' => $requestedType,
        ]);
        $this->applyReactionEffects($target, $requestedType, $data->reactable_type, $data->user_id, reverting: false);

        return new BlogReactionResultData(action: 'added', reaction: $reaction);
    }

    private function removeReaction(BlogReaction $existing, BlogReactableContract $target, string $reactableType, string $actorId): void
    {
        $this->applyReactionEffects($target, $existing->type, $reactableType, $actorId, reverting: true);
        $existing->delete();
    }

    private function switchReaction(BlogReaction $existing, BlogReactableContract $target, string $reactableType, string $actorId, BlogReactionType $newType): void
    {
        $this->applyReactionEffects($target, $existing->type, $reactableType, $actorId, reverting: true);
        $existing->type = $newType;
        $existing->save();
        $this->applyReactionEffects($target, $newType, $reactableType, $actorId, reverting: false);
    }

    private function applyReactionEffects(BlogReactableContract $target, BlogReactionType $type, string $reactableType, string $actorId, bool $reverting): void
    {
        $this->applyReactionCounter($target, $type, $reverting);

        foreach ($this->reputation->transitionsFor($target->getAuthorId(), $actorId, $type, $reactableType, $target->getId(), $reverting) as $transition) {
            ($this->awardPoints)($transition);
        }
    }

    private function applyReactionCounter(BlogReactableContract $target, BlogReactionType $type, bool $reverting): void
    {
        $apply = match ($type) {
            BlogReactionType::Like => $reverting ? $target->decrementLikes(...) : $target->incrementLikes(...),
            BlogReactionType::Dislike => $reverting ? $target->decrementDislikes(...) : $target->incrementDislikes(...),
            BlogReactionType::Bookmark => $reverting ? $target->decrementBookmarks(...) : $target->incrementBookmarks(...),
        };

        $apply();
    }

    private function dispatchToggledEvent(BlogReactionInput $data, BlogReactionType $type, string $action): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogReactionToggled(
            userId: $data->user_id,
            reactableType: $data->reactable_type,
            reactableId: $data->reactable_id,
            type: $type,
            scope: $type->scope(),
            action: $action,
        )));
    }
}
