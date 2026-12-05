<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Data\BlogReputationPointInput;
use Studeo\Blog\Events\BlogReputationAwarded;
use Studeo\Blog\Models\BlogReputationLedger;
use Studeo\Blog\Services\BlogReputationPolicyService;
use Studeo\Blog\Support\PublicAction;

#[PublicAction('Internal reputation ledger accounting invoked by authorized domain actions.')]
final class AwardBlogReputationPointsAction
{
    public function __construct(
        private readonly BlogReputationPolicyService $policy,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Award reputation points to a user enforcing daily cap and transition state rules.
     */
    public function __invoke(BlogReputationPointInput $data): ?BlogReputationLedger
    {
        return DB::transaction(fn (): ?BlogReputationLedger => $this->recordReputationTransition($data));
    }

    private function recordReputationTransition(BlogReputationPointInput $data): ?BlogReputationLedger
    {
        $effectivePoints = $this->policy->resolveEffectivePoints($data);

        if ($effectivePoints === 0) {
            return null;
        }

        $ledger = $this->persistLedgerEntry($data, $effectivePoints);
        $this->dispatchAwardedEvent($ledger);

        return $ledger;
    }

    private function persistLedgerEntry(BlogReputationPointInput $data, int $effectivePoints): BlogReputationLedger
    {
        return BlogReputationLedger::create([
            'user_id' => $data->user_id,
            'actor_id' => $data->actor_id,
            'points' => $effectivePoints,
            'action' => $data->action,
            'reference_type' => $data->reference_type,
            'reference_id' => $data->reference_id,
        ]);
    }

    private function dispatchAwardedEvent(BlogReputationLedger $ledger): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogReputationAwarded(
            ledgerId: $ledger->id,
            userId: $ledger->user_id,
            actorId: $ledger->actor_id,
            points: $ledger->points,
            action: $ledger->action,
            referenceType: $ledger->reference_type,
            referenceId: $ledger->reference_id,
        )));
    }
}
