<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogModerationFlagData;
use Studeo\Blog\Data\BlogModerationItemData;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Support\Tables;

/**
 * Retrieve paginated moderation items across posts and comments (pending, flagged, or with unresolved flags).
 */
final class GetPendingModerationQueueQuery
{
    /** @var array<string, string> */
    private const array TYPE_TABLES = ['post' => 'posts', 'comment' => 'comments'];

    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
    ) {}

    /** @param list<string>|string|null $type
     * @return LengthAwarePaginator<int, BlogModerationItemData> */
    public function __invoke(array|string|null $type = null, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $types = $this->resolveTargetTypes($type);
        if ($types === []) {
            return new LengthAwarePaginator([], 0, $perPage, $page ?? 1);
        }

        $paginator = $this->buildQueueQuery($types)->orderByDesc('created_at')->orderByDesc('content_id')->paginate($perPage, ['*'], 'page', $page);

        return $this->hydratePaginator($paginator);
    }

    /** @param list<string>|string|null $type
     * @return list<string> */
    private function resolveTargetTypes(array|string|null $type): array
    {
        if (is_array($type)) {
            return array_values(array_unique(array_filter($type, $this->isValidQueueType(...))));
        }

        return match ($type) {
            null => ['post', 'comment'],
            'post', 'comment' => [$type],
            default => [],
        };
    }

    /** @phpstan-assert-if-true 'post'|'comment' $item */
    private function isValidQueueType(mixed $item): bool
    {
        return is_string($item) && in_array($item, ['post', 'comment'], true);
    }

    /** @param non-empty-list<string> $types */
    private function buildQueueQuery(array $types): Builder
    {
        $union = $this->buildBranchQuery($types[0]);
        foreach (array_slice($types, 1) as $branchType) {
            $union->unionAll($this->buildBranchQuery($branchType));
        }

        return DB::query()->fromSub($union, 'moderation_queue');
    }

    private function buildBranchQuery(string $type): Builder
    {
        $table = Tables::name(self::TYPE_TABLES[$type]);
        $flagsTable = Tables::name('flags');
        $select = $type === 'post' ? "'post' as content_type, id as content_id, created_at" : "'comment' as content_type, id as content_id, created_at";

        return DB::table($table)->selectRaw($select)->where(function (Builder $query) use ($table, $flagsTable, $type): void {
            $query->whereIn("{$table}.status", [BlogContentStatus::PendingModeration->value, BlogContentStatus::Flagged->value])
                ->orWhereExists(function (Builder $flagQuery) use ($table, $flagsTable, $type): void {
                    $flagQuery->selectRaw('1')->from($flagsTable)->where("{$flagsTable}.flaggable_type", $type)
                        ->whereColumn("{$flagsTable}.flaggable_id", "{$table}.id")->whereNull("{$flagsTable}.resolved_at");
                });
        });
    }

    /** @param LengthAwarePaginator<int, mixed> $paginator
     * @return LengthAwarePaginator<int, BlogModerationItemData> */
    private function hydratePaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        /** @var Collection<int, object{content_type: string, content_id: int|string}> $rows */
        $rows = collect($paginator->items());
        $mapped = $rows->isEmpty() ? collect() : $this->hydrateRows($rows);

        return new LengthAwarePaginator($mapped, $paginator->total(), $paginator->perPage(), $paginator->currentPage(), ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()]);
    }

    /** @param Collection<int, object{content_type: string, content_id: int|string}> $rows
     * @return Collection<int, BlogModerationItemData> */
    private function hydrateRows(Collection $rows): Collection
    {
        $groupedIds = $this->groupIdsByType($rows);
        $models = $this->loadTargetModels($groupedIds);
        $flags = $this->loadGroupedFlags($groupedIds);
        $authors = $this->resolvePageAuthors($models);

        return $rows->map(fn (object $row): ?BlogModerationItemData => $this->mapTarget(
            $row,
            $models,
            $flags["{$row->content_type}:{$row->content_id}"] ?? [],
            $authors,
        ))->filter()->values();
    }

    /** @param Collection<int, object{content_type: string, content_id: int|string}> $rows
     * @return array{post: list<int>, comment: list<int>} */
    private function groupIdsByType(Collection $rows): array
    {
        $grouped = ['post' => [], 'comment' => []];
        foreach ($rows as $row) {
            $grouped[$row->content_type === 'post' ? 'post' : 'comment'][] = (int) $row->content_id;
        }

        return $grouped;
    }

    /** @param array{post: list<int>, comment: list<int>} $groupedIds
     * @return array{post: Collection<int, BlogPost>, comment: Collection<int, BlogComment>} */
    private function loadTargetModels(array $groupedIds): array
    {
        return [
            'post' => $groupedIds['post'] === [] ? collect() : BlogPost::query()->whereIn('id', $groupedIds['post'])->get()->keyBy('id'),
            'comment' => $groupedIds['comment'] === [] ? collect() : BlogComment::query()->with('post')->whereIn('id', $groupedIds['comment'])->get()->keyBy('id'),
        ];
    }

    /** @param array{post: list<int>, comment: list<int>} $groupedIds
     * @return array<string, list<BlogModerationFlagData>> */
    private function loadGroupedFlags(array $groupedIds): array
    {
        $flags = BlogFlag::query()->unresolved()->where(function (EloquentBuilder $query) use ($groupedIds): void {
            foreach ($groupedIds as $type => $ids) {
                $this->appendFlagTargetFilter($query, $type, $ids);
            }
        })->orderBy('created_at')->orderBy('id')->get();

        $grouped = [];
        foreach ($flags as $flag) {
            $grouped["{$flag->flaggable_type}:{$flag->flaggable_id}"][] = BlogModerationFlagData::fromModel($flag);
        }

        return $grouped;
    }

    /** @param EloquentBuilder<BlogFlag> $query
     * @param list<int> $ids */
    private function appendFlagTargetFilter(EloquentBuilder $query, string $type, array $ids): void
    {
        if ($ids !== []) {
            $query->orWhere(fn (EloquentBuilder $sub): EloquentBuilder => $sub->where('flaggable_type', $type)->whereIn('flaggable_id', $ids));
        }
    }

    /** @param array{post: Collection<int, BlogPost>, comment: Collection<int, BlogComment>} $models
     * @return array<string, BlogAuthorData> */
    private function resolvePageAuthors(array $models): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_unique(array_merge($models['post']->pluck('author_id')->all(), $models['comment']->pluck('author_id')->all())));

        return $ids === [] ? [] : $this->authors->resolveAuthors($ids);
    }

    /** @param object{content_type: string, content_id: int|string} $row
     * @param array{post: Collection<int, BlogPost>, comment: Collection<int, BlogComment>} $models
     * @param list<BlogModerationFlagData> $flags
     * @param array<string, BlogAuthorData> $authors */
    private function mapTarget(object $row, array $models, array $flags, array $authors): ?BlogModerationItemData
    {
        $target = $row->content_type === 'post' ? $models['post']->get((int) $row->content_id) : $models['comment']->get((int) $row->content_id);
        if ($target === null) {
            return null;
        }

        $bodyHtml = $target instanceof BlogComment ? $this->markdown->renderInline($target->body) : $this->markdown->render($target->body);

        return BlogModerationItemData::fromTarget($target, $bodyHtml, $flags, $authors[$target->author_id] ?? null);
    }
}
