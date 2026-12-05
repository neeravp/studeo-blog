<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogPostUnpublished;
use Studeo\Blog\Models\BlogPost;

final class UnpublishBlogPostAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Revert a published or scheduled post back to draft state.
     */
    public function __invoke(BlogPost $post, string $actorId): BlogPost
    {
        $this->authorize($actorId, $post);

        if ($post->published_at === null) {
            return $post;
        }

        return DB::transaction(function () use ($post, $actorId): BlogPost {
            $post->published_at = null;
            $post->save();
            $this->dispatchUnpublishedEvent($post, $actorId);

            return $post;
        });
    }

    private function authorize(string $actorId, BlogPost $post): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::PostPublish, $post->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to unpublish blog posts.');
        }
    }

    private function dispatchUnpublishedEvent(BlogPost $post, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostUnpublished(
            postId: $post->id,
            actorId: $actorId,
        )));
    }
}
