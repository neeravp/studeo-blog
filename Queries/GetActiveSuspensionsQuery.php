<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogUserSuspensionData;
use Studeo\Blog\Models\BlogUserSuspension;

/**
 * Retrieve paginated active user suspensions newest first with single-batch user resolution.
 */
final class GetActiveSuspensionsQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
    ) {}

    /**
     * @return LengthAwarePaginator<int, BlogUserSuspensionData>
     */
    public function __invoke(int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $paginator = BlogUserSuspension::query()
            ->active()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);

        /** @var Collection<int, BlogUserSuspension> $suspensions */
        $suspensions = collect($paginator->items());
        $users = $suspensions->isEmpty() ? [] : $this->resolveUsers($suspensions);
        $mapped = $suspensions->map(fn (BlogUserSuspension $suspension): BlogUserSuspensionData => BlogUserSuspensionData::fromModel(
            $suspension,
            $users[$suspension->user_id] ?? null,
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
     * @param  Collection<int, BlogUserSuspension>  $suspensions
     * @return array<string, BlogAuthorData>
     */
    private function resolveUsers(Collection $suspensions): array
    {
        /** @var list<string> $userIds */
        $userIds = array_values(array_unique(array_filter(
            $suspensions->pluck('user_id')->all(),
            static fn (?string $id): bool => $id !== null,
        )));

        return $userIds === [] ? [] : $this->authors->resolveAuthors($userIds);
    }
}
