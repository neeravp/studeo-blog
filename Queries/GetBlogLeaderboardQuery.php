<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogLeaderboardData;
use Studeo\Blog\Models\BlogReputationLedger;

/**
 * Retrieve top blog contributors ranked by summed reputation points.
 */
final class GetBlogLeaderboardQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
    ) {}

    /**
     * @return Collection<int, BlogLeaderboardData>
     */
    public function __invoke(string $period = 'all_time', int $limit = 10): Collection
    {
        $builder = $this->initializeQuery();
        $this->applyPeriodFilter($builder, $period);

        return $this->fetchAndMapResults($builder, $limit);
    }

    /**
     * @return Builder<BlogReputationLedger>
     */
    private function initializeQuery(): Builder
    {
        return BlogReputationLedger::query()
            ->select('user_id', DB::raw('SUM(points) as total_points'), DB::raw('COUNT(*) as activity_count'))
            ->groupBy('user_id');
    }

    /**
     * @param  Builder<BlogReputationLedger>  $query
     */
    private function applyPeriodFilter(Builder $query, string $period): void
    {
        if ($period === 'week') {
            $query->where('created_at', '>=', Carbon::now()->subDays(7));
        } elseif ($period === 'month') {
            $query->where('created_at', '>=', Carbon::now()->subDays(30));
        }
    }

    /**
     * @param  Builder<BlogReputationLedger>  $query
     * @return Collection<int, BlogLeaderboardData>
     */
    private function fetchAndMapResults(Builder $query, int $limit): Collection
    {
        $rows = $query->orderByDesc('total_points')
            ->orderBy('user_id')
            ->take($limit)
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $authors = $this->resolveRowAuthors($rows);

        return $rows->map(fn (BlogReputationLedger $row): BlogLeaderboardData => $this->mapRow($row, $authors));
    }

    /**
     * @param  Collection<int, BlogReputationLedger>  $rows
     * @return array<string, BlogAuthorData>
     */
    private function resolveRowAuthors(Collection $rows): array
    {
        /** @var list<string> $authorIds */
        $authorIds = array_values(array_unique(array_map('strval', $rows->pluck('user_id')->all())));

        return $authorIds === [] ? [] : $this->authors->resolveAuthors($authorIds);
    }

    /**
     * @param  array<string, BlogAuthorData>  $authors
     */
    private function mapRow(BlogReputationLedger $row, array $authors): BlogLeaderboardData
    {
        $userId = (string) $row->user_id;

        return new BlogLeaderboardData(
            user_id: $userId,
            total_points: (int) $row->total_points,
            activity_count: (int) $row->activity_count,
            author: $authors[$userId] ?? null,
        );
    }
}
