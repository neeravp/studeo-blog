<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogTagInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogTagSaved;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Services\BlogSlugRedirectService;
use Studeo\Blog\Support\Slugs;

final class SaveBlogTagAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogSlugRedirectService $slugRedirects,
    ) {}

    /**
     * Create or update a blog tag with SEO slug preservation.
     */
    public function __invoke(BlogTagInput $data, string $actorId, ?BlogTag $tag = null): BlogTag
    {
        $this->authorize($actorId, $tag);

        return DB::transaction(function () use ($data, $actorId, $tag): BlogTag {
            $isCreated = $tag === null;
            $target = $this->resolveTagInstance($tag);
            $previousSlug = $isCreated ? null : $target->slug;
            $this->fillTagAttributes($target, $data);
            $target->save();
            $this->slugRedirects->recordSlugChange(BlogSlugEntityType::Tag, $target->id, $previousSlug, $target->slug);
            $this->dispatchSavedEvent($target, $actorId, $isCreated);

            return $target;
        });
    }

    private function authorize(string $actorId, ?BlogTag $tag): void
    {
        $ability = $tag === null ? BlogAbility::TagCreate : BlogAbility::TagUpdate;
        $context = new BlogAuthorizationContext($actorId, $ability, $tag?->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to save blog tags.');
        }
    }

    private function resolveTagInstance(?BlogTag $tag): BlogTag
    {
        return $tag ?? new BlogTag;
    }

    private function fillTagAttributes(BlogTag $tag, BlogTagInput $data): void
    {
        $slug = $this->resolveTagSlug($tag, $data);

        $tag->fill([
            'name' => $data->name,
            'slug' => $slug,
        ]);
    }

    private function resolveTagSlug(BlogTag $tag, BlogTagInput $data): string
    {
        return Slugs::normalize($data->slug, $tag->slug, $data->name, 'tag');
    }

    private function dispatchSavedEvent(BlogTag $tag, string $actorId, bool $isCreated): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogTagSaved(
            tagId: $tag->id,
            slug: $tag->slug,
            actorId: $actorId,
            isCreated: $isCreated,
        )));
    }
}
