<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Enums\BlogReactionType;

final class BlogReactionReputationService
{
    /**
     * Build the reputation ledger transitions for applying or reverting a reaction.
     *
     * @return list<BlogReputationPointInput>
     */
    public function transitionsFor(
        string $authorId,
        string $actorId,
        BlogReactionType $type,
        string $referenceType,
        int $referenceId,
        bool $reverting,
    ): array {
        if ($type === BlogReactionType::Like) {
            return $this->likeTransitions($authorId, $actorId, $referenceType, $referenceId, $reverting);
        }

        if ($type === BlogReactionType::Dislike) {
            return $this->dislikeTransitions($authorId, $actorId, $referenceType, $referenceId, $reverting);
        }

        return [];
    }

    /**
     * @return list<BlogReputationPointInput>
     */
    private function likeTransitions(
        string $authorId,
        string $actorId,
        string $referenceType,
        int $referenceId,
        bool $reverting,
    ): array {
        $candidates = [
            $this->authorLikeTransition($authorId, $actorId, $referenceType, $referenceId, $reverting),
            $this->voterLikeTransition($actorId, $referenceType, $referenceId, $reverting),
        ];

        return array_values(array_filter(
            $candidates,
            static fn (?BlogReputationPointInput $entry): bool => $entry !== null,
        ));
    }

    private function authorLikeTransition(
        string $authorId,
        string $actorId,
        string $referenceType,
        int $referenceId,
        bool $reverting,
    ): ?BlogReputationPointInput {
        $delta = $this->resolveDelta('like_received', 5, $reverting);

        if ($delta === 0) {
            return null;
        }

        return $this->buildTransition(
            userId: $authorId,
            actorId: $actorId,
            points: $delta,
            action: $reverting ? 'like_removed' : 'like_received',
            referenceType: $referenceType,
            referenceId: $referenceId,
            isReversal: $reverting,
        );
    }

    private function voterLikeTransition(
        string $actorId,
        string $referenceType,
        int $referenceId,
        bool $reverting,
    ): ?BlogReputationPointInput {
        $delta = $this->resolveDelta('like_given', 1, $reverting);

        if ($delta === 0) {
            return null;
        }

        return $this->buildTransition(
            userId: $actorId,
            actorId: $actorId,
            points: $delta,
            action: $reverting ? 'like_given_removed' : 'like_given',
            referenceType: $referenceType,
            referenceId: $referenceId,
            isReversal: $reverting,
        );
    }

    /**
     * @return list<BlogReputationPointInput>
     */
    private function dislikeTransitions(
        string $authorId,
        string $actorId,
        string $referenceType,
        int $referenceId,
        bool $reverting,
    ): array {
        $delta = $this->resolveDelta('dislike_received', -2, $reverting);

        if ($delta === 0) {
            return [];
        }

        return [
            $this->buildTransition(
                userId: $authorId,
                actorId: $actorId,
                points: $delta,
                action: $reverting ? 'dislike_removed' : 'dislike_received',
                referenceType: $referenceType,
                referenceId: $referenceId,
                isReversal: $reverting,
            ),
        ];
    }

    private function resolveDelta(string $pointKey, int $default, bool $reverting): int
    {
        $base = (int) config("blog.reputation.points.{$pointKey}", $default);

        return $reverting ? -$base : $base;
    }

    private function buildTransition(
        string $userId,
        string $actorId,
        int $points,
        string $action,
        string $referenceType,
        int $referenceId,
        bool $isReversal,
    ): BlogReputationPointInput {
        return BlogReputationPointInput::fromValidated([
            'user_id' => $userId,
            'actor_id' => $actorId,
            'points' => $points,
            'action' => $action,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'is_reversal' => $isReversal,
        ]);
    }
}
