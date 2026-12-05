<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Events\BlogPostEnabledToggled;
use Studeo\Blog\Models\BlogPost;

final class ToggleBlogPostEnabledAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Enable or disable a blog post.
     */
    public function __invoke(BlogPost $post, string $actorId, bool $enabled = true): BlogPost
    {
        $this->authorize($actorId, $post);

        if ($post->is_enabled === $enabled) {
            return $post;
        }

        return DB::transaction(function () use ($post, $actorId, $enabled): BlogPost {
            $post->is_enabled = $enabled;
            $post->save();
            $this->dispatchToggledEvent($post, $actorId, $enabled);

            return $post;
        });
    }

    private function authorize(string $actorId, BlogPost $post): void
    {
        $context = new BlogAuthorizationContext($actorId, BlogAbility::PostEnable, $post->id);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to toggle blog post availability.');
        }
    }

    private function dispatchToggledEvent(BlogPost $post, string $actorId, bool $enabled): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogPostEnabledToggled(
            postId: $post->id,
            actorId: $actorId,
            isEnabled: $enabled,
        )));
    }
}
