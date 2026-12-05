<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogCategoryInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogCategorySaved;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Services\BlogSlugRedirectService;
use Studeo\Blog\Support\Slugs;

final class SaveBlogCategoryAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogSlugRedirectService $slugRedirects,
    ) {}

    /**
     * Create or update a blog category with SEO slug preservation.
     */
    public function __invoke(BlogCategoryInput $data, string $actorId, ?BlogCategory $category = null): BlogCategory
    {
        $this->authorize($actorId, $category);

        return DB::transaction(function () use ($data, $actorId, $category): BlogCategory {
            $isCreated = $category === null;
            $target = $this->resolveCategoryInstance($category);
            $previousSlug = $isCreated ? null : $target->slug;
            $this->fillCategoryAttributes($target, $data);
            $target->save();
            $this->slugRedirects->recordSlugChange(BlogSlugEntityType::Category, $target->id, $previousSlug, $target->slug);
            $this->dispatchSavedEvent($target, $actorId, $isCreated);

            return $target;
        });
    }

    private function authorize(string $actorId, ?BlogCategory $category): void
    {
        $ability = $category === null ? BlogAbility::CategoryCreate : BlogAbility::CategoryUpdate;
        $context = new BlogAuthorizationContext($actorId, $ability, $category?->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to save blog categories.');
        }
    }

    private function resolveCategoryInstance(?BlogCategory $category): BlogCategory
    {
        return $category ?? new BlogCategory;
    }

    private function fillCategoryAttributes(BlogCategory $category, BlogCategoryInput $data): void
    {
        $slug = $this->resolveCategorySlug($category, $data);

        $category->fill([
            'name' => $data->name,
            'slug' => $slug,
            'description' => $data->description,
            'order' => $data->order,
        ]);
    }

    private function resolveCategorySlug(BlogCategory $category, BlogCategoryInput $data): string
    {
        return Slugs::normalize($data->slug, $category->slug, $data->name, 'category');
    }

    private function dispatchSavedEvent(BlogCategory $category, string $actorId, bool $isCreated): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogCategorySaved(
            categoryId: $category->id,
            slug: $category->slug,
            actorId: $actorId,
            isCreated: $isCreated,
        )));
    }
}
