<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogPostPinned;
use Studeo\Blog\Models\BlogPost;

final class PinBlogPostAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Pin or unpin a blog post.
     */
    public function __invoke(BlogPost $post, string $actorId, bool $pinned = true): BlogPost
    {
        $this->authorize($actorId, $post);

        if ($post->is_pinned === $pinned) {
            return $post;
        }

        return DB::transaction(function () use ($post, $actorId, $pinned): BlogPost {
            $post->is_pinned = $pinned;
            $post->save();
            $this->dispatchPinnedEvent($post, $actorId, $pinned);

            return $post;
        });
    }

    private function authorize(string $actorId, BlogPost $post): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::PostPin, $post->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to pin blog posts.');
        }
    }

    private function dispatchPinnedEvent(BlogPost $post, string $actorId, bool $pinned): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostPinned(
            postId: $post->id,
            actorId: $actorId,
            isPinned: $pinned,
        )));
    }
}
