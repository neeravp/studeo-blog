<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Models\BlogReputationLedger;

final class BlogReputationPolicyService
{
    /**
     * @var array<string, string>
     */
    private const array REPEATABLE_PAIRS = [
        'like_received' => 'like_removed',
        'dislike_received' => 'dislike_removed',
        'like_given' => 'like_given_removed',
    ];

    /**
     * Resolve effective reputation points enforcing daily cap and transition state rules.
     */
    public function resolveEffectivePoints(BlogReputationPointInput $data): int
    {
        if ($this->shouldSkipTransition($data)) {
            return 0;
        }

        return $this->resolveTransitionPoints($data);
    }

    private function shouldSkipTransition(BlogReputationPointInput $data): bool
    {
        return ! (bool) config('blog.reputation.enabled', true) || $this->hasZeroNonReversalPoints($data);
    }

    private function hasZeroNonReversalPoints(BlogReputationPointInput $data): bool
    {
        return $data->points === 0 && ! $this->isRepeatableReversal($data->action);
    }

    private function resolveTransitionPoints(BlogReputationPointInput $data): int
    {
        if (! $this->hasReference($data)) {
            return $this->resolveCappedOrRawPoints($data, $data->points);
        }

        if ($this->isRepeatableReversal($data->action)) {
            return $this->resolveRepeatableReversalPoints($data);
        }

        return $this->resolveAwardOrOneShotPoints($data);
    }

    private function hasReference(BlogReputationPointInput $data): bool
    {
        return $data->reference_type !== null && $data->reference_id !== null;
    }

    private function isRepeatableAward(string $action): bool
    {
        return array_key_exists($action, self::REPEATABLE_PAIRS);
    }

    private function isRepeatableReversal(string $action): bool
    {
        return in_array($action, self::REPEATABLE_PAIRS, true);
    }

    private function resolveRepeatableReversalPoints(BlogReputationPointInput $data): int
    {
        $awardAction = array_search($data->action, self::REPEATABLE_PAIRS, true);
        if (! is_string($awardAction)) {
            return 0;
        }

        $latest = $this->latestPairEntry($data, [$awardAction, $data->action]);

        if ($this->isPendingAwardEntry($latest, $awardAction)) {
            return 0;
        }

        return -$latest->points;
    }

    /**
     * @phpstan-assert-if-false BlogReputationLedger $entry
     */
    private function isPendingAwardEntry(?BlogReputationLedger $entry, string $awardAction): bool
    {
        return $entry === null || $entry->action !== $awardAction;
    }

    private function resolveAwardOrOneShotPoints(BlogReputationPointInput $data): int
    {
        if ($this->isRepeatableAward($data->action)) {
            return $this->resolveRepeatableAwardPoints($data);
        }

        if ($this->isDuplicateOneShotTransition($data)) {
            return 0;
        }

        return $this->resolveCappedOrRawPoints($data, $data->points);
    }

    private function resolveRepeatableAwardPoints(BlogReputationPointInput $data): int
    {
        $reversalAction = self::REPEATABLE_PAIRS[$data->action] ?? '';
        $latest = $this->latestPairEntry($data, [$data->action, $reversalAction]);

        if ($latest?->action === $data->action) {
            return 0;
        }

        return $this->resolveCappedOrRawPoints($data, $data->points);
    }

    private function isDuplicateOneShotTransition(BlogReputationPointInput $data): bool
    {
        return $this->scopedReferenceQuery($data)
            ->where('action', $data->action)
            ->exists();
    }

    /**
     * @param  list<string>  $actions
     */
    private function latestPairEntry(BlogReputationPointInput $data, array $actions): ?BlogReputationLedger
    {
        return $this->scopedReferenceQuery($data)
            ->whereIn('action', $actions)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return Builder<BlogReputationLedger>
     */
    private function scopedReferenceQuery(BlogReputationPointInput $data): Builder
    {
        $query = BlogReputationLedger::query()
            ->where('user_id', $data->user_id)
            ->where('reference_type', $data->reference_type)
            ->where('reference_id', $data->reference_id);

        if ($data->actor_id === null) {
            return $query->whereNull('actor_id');
        }

        return $query->where('actor_id', $data->actor_id);
    }

    private function resolveCappedOrRawPoints(BlogReputationPointInput $data, int $points): int
    {
        if ($this->shouldBypassDailyCap($data, $points)) {
            return $points;
        }

        $remainingCap = $this->calculateRemainingDailyCap($data->user_id);

        return min($points, $remainingCap);
    }

    private function shouldBypassDailyCap(BlogReputationPointInput $data, int $points): bool
    {
        return $points < 0 || $data->is_reversal;
    }

    private function calculateRemainingDailyCap(string $userId): int
    {
        $dailyCap = (int) config('blog.reputation.daily_cap', 100);
        $todayGained = $this->getTodayGainedPoints($userId);

        return max(0, $dailyCap - $todayGained);
    }

    private function getTodayGainedPoints(string $userId): int
    {
        return (int) BlogReputationLedger::query()
            ->user($userId)
            ->where('points', '>', 0)
            ->whereNotIn('action', array_values(self::REPEATABLE_PAIRS))
            ->whereDate('created_at', Carbon::today())
            ->sum('points');
    }
}
