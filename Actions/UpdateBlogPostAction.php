<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogPostInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Events\BlogPostUpdated;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Services\BlogImageAttachmentService;
use Studeo\Blog\Services\BlogParticipationGuard;
use Studeo\Blog\Services\BlogProfanityFilterService;
use Studeo\Blog\Services\BlogSlugRedirectService;
use Studeo\Blog\Support\Slugs;

final class UpdateBlogPostAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogSlugRedirectService $slugRedirects,
        private readonly BlogProfanityFilterService $filter,
        private readonly BlogParticipationGuard $participation,
        private readonly BlogImageAttachmentService $images,
    ) {}

    /**
     * Update post content, slug, featured image, and tags while preserving authorship and lifecycle state.
     */
    public function __invoke(BlogPost $post, BlogPostInput $data, string $actorId): BlogPost
    {
        $this->authorize($actorId, $post);

        return DB::transaction(function () use ($post, $data, $actorId): BlogPost {
            $this->guardCanUpdate($post, $data->category_id, $data->featured_image_id, $actorId);
            $this->applyPostUpdate($post, $data, $actorId);

            return $post->load(['category', 'tags', 'featuredImage']);
        });
    }

    private function authorize(string $actorId, BlogPost $post): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::PostUpdate, $post->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update blog posts.');
        }
    }

    private function guardCanUpdate(BlogPost $post, int $categoryId, ?int $featuredImageId, string $actorId): void
    {
        $this->participation->ensureNotSuspended($actorId);

        if (! BlogCategory::query()->whereKey($categoryId)->exists()) {
            throw BlogContentNotFoundException::category();
        }

        $this->images->validateFeaturedImage($featuredImageId, $actorId, $post->id);
    }

    private function applyPostUpdate(BlogPost $post, BlogPostInput $data, string $actorId): void
    {
        $previousSlug = $post->slug;
        $status = $this->resolveUpdatedStatus($post->status, $data);

        $this->fillPostAttributes($post, $data, $status);
        $post->save();
        $this->slugRedirects->recordSlugChange(BlogSlugEntityType::Post, $post->id, $previousSlug, $post->slug);
        $this->images->syncForPost($post->id, $data->body, $data->featured_image_id, $actorId);
        $this->synchronizeTags($post, $data->tags);
        $this->dispatchUpdatedEvent($post, $actorId);
    }

    private function fillPostAttributes(BlogPost $post, BlogPostInput $data, BlogContentStatus $status): void
    {
        $post->fill([
            'category_id' => $data->category_id,
            'title' => $data->title,
            'slug' => Slugs::normalize($data->slug, $post->slug, $data->title, 'post', appendRandomSuffix: true),
            'excerpt' => $data->excerpt,
            'body' => $data->body,
            'featured_image_id' => $data->featured_image_id,
            'status' => $status,
        ]);
    }

    private function resolveUpdatedStatus(BlogContentStatus $currentStatus, BlogPostInput $data): BlogContentStatus
    {
        $content = $data->title."\n".($data->excerpt ?? '')."\n".$data->body;

        if ($this->filter->containsProfanity($content)) {
            return BlogContentStatus::PendingModeration;
        }

        return $currentStatus;
    }

    /**
     * @param  array<int, string>  $tags
     */
    private function synchronizeTags(BlogPost $post, array $tags): void
    {
        $tagIds = array_filter(array_map($this->resolveTagId(...), $tags));

        $post->tags()->sync($tagIds);
    }

    private function resolveTagId(string $tagName): ?int
    {
        return BlogTag::resolve($tagName)?->id;
    }

    private function dispatchUpdatedEvent(BlogPost $post, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostUpdated(
            postId: $post->id,
            categoryId: $post->category_id,
            actorId: $actorId,
            status: $post->status,
        )));
    }
}
