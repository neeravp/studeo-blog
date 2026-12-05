<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogPostLocked;
use Studeo\Blog\Models\BlogPost;

final class LockBlogPostAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Lock or unlock a blog post for comments.
     */
    public function __invoke(BlogPost $post, string $actorId, bool $lock = true): BlogPost
    {
        $this->authorize($actorId, $post);

        if ($post->is_locked === $lock) {
            return $post;
        }

        return DB::transaction(function () use ($post, $actorId, $lock): BlogPost {
            $post->is_locked = $lock;
            $post->save();
            $this->dispatchLockedEvent($post, $actorId, $lock);

            return $post;
        });
    }

    private function authorize(string $actorId, BlogPost $post): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::PostLock, $post->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to lock blog posts.');
        }
    }

    private function dispatchLockedEvent(BlogPost $post, string $actorId, bool $lock): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostLocked(
            postId: $post->id,
            actorId: $actorId,
            isLocked: $lock,
        )));
    }
}
