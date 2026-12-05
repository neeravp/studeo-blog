<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogReputationEntryData;
use Studeo\Blog\Models\BlogReputationLedger;

/**
 * Retrieve paginated reputation ledger history for a user, newest first, with single-batch actor resolution.
 */
final class GetUserReputationHistoryQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
    ) {}

    /**
     * @return LengthAwarePaginator<int, BlogReputationEntryData>
     */
    public function __invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $paginator = BlogReputationLedger::query()
            ->user($userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);

        /** @var Collection<int, BlogReputationLedger> $entries */
        $entries = collect($paginator->items());
        $actors = $entries->isEmpty() ? [] : $this->resolveActors($entries);
        $mapped = $entries->map(fn (BlogReputationLedger $entry): BlogReputationEntryData => BlogReputationEntryData::fromModel(
            $entry,
            $entry->actor_id !== null ? ($actors[$entry->actor_id] ?? null) : null,
        ));

        return new LengthAwarePaginator(
            $mapped,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()],
        );
    }

    /**
     * @param  Collection<int, BlogReputationLedger>  $entries
     * @return array<string, BlogAuthorData>
     */
    private function resolveActors(Collection $entries): array
    {
        /** @var list<string> $actorIds */
        $actorIds = array_values(array_unique(array_filter(
            $entries->pluck('actor_id')->all(),
            static fn (?string $id): bool => $id !== null,
        )));

        return $actorIds === [] ? [] : $this->authors->resolveAuthors($actorIds);
    }
}
