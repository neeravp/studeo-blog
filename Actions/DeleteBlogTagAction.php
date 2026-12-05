<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogTagDeleted;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Services\BlogSlugRedirectService;

final class DeleteBlogTagAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogSlugRedirectService $slugRedirects,
    ) {}

    /**
     * Delete a blog tag and forget its slug redirects.
     */
    public function __invoke(BlogTag $tag, string $actorId): bool
    {
        $this->authorize($actorId, $tag);

        return DB::transaction(function () use ($tag, $actorId): bool {
            $tagId = $tag->id;
            $slug = $tag->slug;
            $deleted = (bool) $tag->delete();
            $this->cleanupSlugRedirects($tagId, $deleted);
            $this->dispatchDeletedEvent($tagId, $slug, $actorId, $deleted);

            return $deleted;
        });
    }

    private function authorize(string $actorId, BlogTag $tag): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::TagDelete, $tag->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete blog tags.');
        }
    }

    private function cleanupSlugRedirects(int $tagId, bool $deleted): void
    {
        if (! $deleted) {
            return;
        }

        $this->slugRedirects->forgetForEntity(BlogSlugEntityType::Tag, $tagId);
    }

    private function dispatchDeletedEvent(int $tagId, string $slug, string $actorId, bool $deleted): void
    {
        if (! $deleted) {
            return;
        }

        DB::afterCommit(fn () => $this->events->dispatch(new BlogTagDeleted(
            tagId: $tagId,
            slug: $slug,
            actorId: $actorId,
        )));
    }
}
