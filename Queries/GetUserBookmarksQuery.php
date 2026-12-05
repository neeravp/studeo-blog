<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogBookmarkData;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Support\Tables;

/**
 * Retrieve paginated bookmarks for a user across publicly visible posts and active comments.
 */
final class GetUserBookmarksQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
    ) {}

    /**
     * @return LengthAwarePaginator<int, BlogBookmarkData>
     */
    public function __invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator
    {
        $paginator = $this->buildQuery($userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);

        return $this->hydratePaginator($paginator);
    }

    /**
     * @return Builder<BlogReaction>
     */
    private function buildQuery(string $userId): Builder
    {
        return BlogReaction::query()
            ->where('user_id', $userId)
            ->where('scope', 'bookmark')
            ->where(function (Builder $query): void {
                $this->applyVisiblePostFilter($query);
                $this->applyVisibleCommentFilter($query);
            });
    }

    /**
     * @param  Builder<BlogReaction>  $query
     */
    private function applyVisiblePostFilter(Builder $query): void
    {
        $reactions = Tables::name('reactions');
        $posts = Tables::name('posts');
        $categories = Tables::name('categories');

        $query->where(fn (Builder $sub): Builder => $sub->where('reactable_type', 'post')->whereExists(
            fn (QueryBuilder $exists): QueryBuilder => $exists->selectRaw('1')->from($posts)
                ->join($categories, "{$categories}.id", '=', "{$posts}.category_id")
                ->whereColumn("{$posts}.id", "{$reactions}.reactable_id")
                ->where("{$posts}.is_enabled", true)
                ->where("{$posts}.status", BlogContentStatus::Active->value)
                ->whereNotNull("{$posts}.published_at")
                ->where("{$posts}.published_at", '<=', now())
                ->where("{$categories}.is_enabled", true),
        ));
    }

    /**
     * @param  Builder<BlogReaction>  $query
     */
    private function applyVisibleCommentFilter(Builder $query): void
    {
        $reactions = Tables::name('reactions');
        $comments = Tables::name('comments');
        $posts = Tables::name('posts');
        $categories = Tables::name('categories');

        $query->orWhere(fn (Builder $sub): Builder => $sub->where('reactable_type', 'comment')->whereExists(
            fn (QueryBuilder $exists): QueryBuilder => $exists->selectRaw('1')->from($comments)
                ->join($posts, "{$posts}.id", '=', "{$comments}.post_id")
                ->join($categories, "{$categories}.id", '=', "{$posts}.category_id")
                ->whereColumn("{$comments}.id", "{$reactions}.reactable_id")
                ->where("{$comments}.status", BlogContentStatus::Active->value)
                ->where("{$posts}.is_enabled", true)
                ->where("{$posts}.status", BlogContentStatus::Active->value)
                ->whereNotNull("{$posts}.published_at")
                ->where("{$posts}.published_at", '<=', now())
                ->where("{$categories}.is_enabled", true),
        ));
    }

    /**
     * @param  LengthAwarePaginator<int, BlogReaction>  $paginator
     * @return LengthAwarePaginator<int, BlogBookmarkData>
     */
    private function hydratePaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        /** @var Collection<int, BlogReaction> $reactions */
        $reactions = collect($paginator->items());
        $mapped = $reactions->isEmpty() ? collect() : $this->hydrateReactions($reactions);

        return new LengthAwarePaginator(
            $mapped,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()],
        );
    }

    /**
     * @param  Collection<int, BlogReaction>  $reactions
     * @return Collection<int, BlogBookmarkData>
     */
    private function hydrateReactions(Collection $reactions): Collection
    {
        $models = $this->loadTargets($reactions);
        $authors = $this->resolveTargetAuthors($models);

        return $reactions->map(fn (BlogReaction $reaction): ?BlogBookmarkData => $this->mapTarget($reaction, $models, $authors))
            ->filter()
            ->values();
    }

    /**
     * @param  Collection<int, BlogReaction>  $reactions
     * @return array{post: Collection<int, BlogPost>, comment: Collection<int, BlogComment>}
     */
    private function loadTargets(Collection $reactions): array
    {
        /** @var list<int> $postIds */
        $postIds = array_values(array_map('intval', $reactions->where('reactable_type', 'post')->pluck('reactable_id')->all()));
        /** @var list<int> $commentIds */
        $commentIds = array_values(array_map('intval', $reactions->where('reactable_type', 'comment')->pluck('reactable_id')->all()));

        return [
            'post' => $postIds === [] ? collect() : BlogPost::query()->whereIn('id', $postIds)->get()->keyBy('id'),
            'comment' => $commentIds === [] ? collect() : BlogComment::query()->with('post')->whereIn('id', $commentIds)->get()->keyBy('id'),
        ];
    }

    /**
     * @param  array{post: Collection<int, BlogPost>, comment: Collection<int, BlogComment>}  $models
     * @return array<string, BlogAuthorData>
     */
    private function resolveTargetAuthors(array $models): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_unique(array_merge($models['post']->pluck('author_id')->all(), $models['comment']->pluck('author_id')->all())));

        return $ids === [] ? [] : $this->authors->resolveAuthors($ids);
    }

    /**
     * @param  array{post: Collection<int, BlogPost>, comment: Collection<int, BlogComment>}  $models
     * @param  array<string, BlogAuthorData>  $authors
     */
    private function mapTarget(BlogReaction $reaction, array $models, array $authors): ?BlogBookmarkData
    {
        $target = $reaction->reactable_type === 'post'
            ? $models['post']->get($reaction->reactable_id)
            : $models['comment']->get($reaction->reactable_id);

        if ($target === null) {
            return null;
        }

        $bodyHtml = $target instanceof BlogComment ? $this->markdown->renderInline($target->body) : $this->markdown->render($target->body);

        return BlogBookmarkData::fromTarget($reaction, $target, $bodyHtml, $authors[$target->author_id] ?? null);
    }
}
