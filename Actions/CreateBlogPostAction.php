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
use Studeo\Blog\Events\BlogPostCreated;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogTag;
use Studeo\Blog\Services\BlogImageAttachmentService;
use Studeo\Blog\Services\BlogModerationTransitionService;
use Studeo\Blog\Services\BlogParticipationGuard;
use Studeo\Blog\Services\BlogProfanityFilterService;
use Studeo\Blog\Services\BlogSlugRedirectService;
use Studeo\Blog\Support\Slugs;

final class CreateBlogPostAction
{
    public function __construct(
        private readonly BlogProfanityFilterService $filter,
        private readonly AwardBlogReputationPointsAction $awardPoints,
        private readonly BlogModerationTransitionService $transitions,
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlogSlugRedirectService $slugRedirects,
        private readonly BlogParticipationGuard $participation,
        private readonly BlogImageAttachmentService $images,
    ) {}

    /**
     * Create a new blog post (draft, scheduled, or published), attach images, sync tags, and award points on first active publish.
     */
    public function __invoke(BlogPostInput $data): BlogPost
    {
        $this->authorizePostCreation($data);

        return DB::transaction(function () use ($data): BlogPost {
            $this->guardPrerequisites($data);

            $status = $this->determineInitialStatus($data);
            $post = $this->createPostRecord($data, $status);
            $this->finalizePostCreation($post, $data, $status);

            return $post->load(['category', 'tags', 'featuredImage']);
        });
    }

    private function authorizePostCreation(BlogPostInput $data): void
    {
        $this->authorizeAbility($data->author_id, BlogAbility::PostCreate, $data->category_id, 'You are not authorized to create blog posts.');
        $this->authorizeOptionalFlag($data->published_at !== null, $data->author_id, BlogAbility::PostPublish, $data->category_id, 'You are not authorized to publish blog posts.');
        $this->authorizeOptionalFlag($data->is_pinned, $data->author_id, BlogAbility::PostPin, $data->category_id, 'You are not authorized to pin blog posts.');
        $this->authorizeOptionalFlag($data->is_locked, $data->author_id, BlogAbility::PostLock, $data->category_id, 'You are not authorized to lock blog posts.');
    }

    private function authorizeOptionalFlag(
        bool $requested,
        string $actorId,
        BlogAbility $ability,
        int $categoryId,
        string $message,
    ): void {
        if ($requested) {
            $this->authorizeAbility($actorId, $ability, $categoryId, $message);
        }
    }

    private function authorizeAbility(string $actorId, BlogAbility $ability, int $categoryId, string $message): void
    {
        $context = new BlogAuthorizationContext(
            actorId: $actorId,
            ability: $ability,
            subject: $categoryId,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException($message);
        }
    }

    private function guardPrerequisites(BlogPostInput $data): void
    {
        $this->participation->ensureNotSuspended($data->author_id);

        if (! BlogCategory::query()->whereKey($data->category_id)->exists()) {
            throw BlogContentNotFoundException::category();
        }

        $this->images->validateFeaturedImage($data->featured_image_id, $data->author_id);
    }

    private function determineInitialStatus(BlogPostInput $data): BlogContentStatus
    {
        $content = $data->title."\n".($data->excerpt ?? '')."\n".$data->body;

        return $this->filter->containsProfanity($content)
            ? BlogContentStatus::PendingModeration
            : BlogContentStatus::Active;
    }

    private function createPostRecord(BlogPostInput $data, BlogContentStatus $status): BlogPost
    {
        $post = BlogPost::create([
            'category_id' => $data->category_id,
            'author_id' => $data->author_id,
            'title' => $data->title,
            'slug' => $this->resolvePostSlug($data->slug, $data->title),
            'excerpt' => $data->excerpt,
            'body' => $data->body,
            'featured_image_id' => $data->featured_image_id,
            'published_at' => $data->published_at,
            'status' => $status,
            'is_enabled' => true,
            'is_pinned' => $data->is_pinned,
            'is_locked' => $data->is_locked,
            'approved_at' => $status === BlogContentStatus::Active ? now() : null,
            'first_published_awarded' => false,
        ]);

        $this->slugRedirects->recordSlugChange(BlogSlugEntityType::Post, $post->id, null, $post->slug);

        return $post;
    }

    private function resolvePostSlug(?string $explicitSlug, string $title): string
    {
        return Slugs::normalize($explicitSlug, null, $title, 'post', appendRandomSuffix: true);
    }

    private function finalizePostCreation(BlogPost $post, BlogPostInput $data, BlogContentStatus $status): void
    {
        $this->images->syncForPost($post->id, $data->body, $data->featured_image_id, $data->author_id);
        $this->synchronizeTags($post, $data->tags);
        $this->awardFirstPublishIfEligible($post);
        $this->dispatchCreatedEvent($post, $status);
    }

    /**
     * @param  array<int, string>  $tags
     */
    private function synchronizeTags(BlogPost $post, array $tags): void
    {
        if ($tags === []) {
            return;
        }

        $tagIds = array_filter(array_map($this->resolveTagId(...), $tags));

        $post->tags()->sync($tagIds);
    }

    private function resolveTagId(string $tagName): ?int
    {
        return BlogTag::resolve($tagName)?->id;
    }

    private function awardFirstPublishIfEligible(BlogPost $post): void
    {
        $input = $this->transitions->claimFirstPublishReputationInput($post);

        if ($input !== null) {
            ($this->awardPoints)($input);
        }
    }

    private function dispatchCreatedEvent(BlogPost $post, BlogContentStatus $status): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostCreated(
            postId: $post->id,
            categoryId: $post->category_id,
            authorId: $post->author_id,
            status: $status,
            publishedAt: $post->published_at?->toIso8601String(),
        )));
    }
}
