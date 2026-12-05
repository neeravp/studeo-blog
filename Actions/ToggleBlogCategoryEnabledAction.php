<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogCategoryEnabledToggled;
use Studeo\Blog\Models\BlogCategory;

final class ToggleBlogCategoryEnabledAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Enable or disable a blog category.
     */
    public function __invoke(BlogCategory $category, string $actorId, bool $enabled = true): BlogCategory
    {
        $this->authorize($actorId, $category);

        if ($category->is_enabled === $enabled) {
            return $category;
        }

        return DB::transaction(function () use ($category, $actorId, $enabled): BlogCategory {
            $category->is_enabled = $enabled;
            $category->save();
            $this->dispatchToggledEvent($category, $actorId, $enabled);

            return $category;
        });
    }

    private function authorize(string $actorId, BlogCategory $category): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::CategoryEnable, $category->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to toggle blog category availability.');
        }
    }

    private function dispatchToggledEvent(BlogCategory $category, string $actorId, bool $enabled): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogCategoryEnabledToggled(
            categoryId: $category->id,
            actorId: $actorId,
            isEnabled: $enabled,
        )));
    }
}
