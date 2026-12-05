<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogCategoryPinned;
use Studeo\Blog\Models\BlogCategory;

final class PinBlogCategoryAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Pin or unpin a blog category.
     */
    public function __invoke(BlogCategory $category, string $actorId, bool $pinned = true): BlogCategory
    {
        $this->authorize($actorId, $category);

        if ($category->is_pinned === $pinned) {
            return $category;
        }

        return DB::transaction(function () use ($category, $actorId, $pinned): BlogCategory {
            $category->is_pinned = $pinned;
            $category->save();
            $this->dispatchPinnedEvent($category, $actorId, $pinned);

            return $category;
        });
    }

    private function authorize(string $actorId, BlogCategory $category): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::CategoryPin, $category->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to pin blog categories.');
        }
    }

    private function dispatchPinnedEvent(BlogCategory $category, string $actorId, bool $pinned): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogCategoryPinned(
            categoryId: $category->id,
            actorId: $actorId,
            isPinned: $pinned,
        )));
    }
}
