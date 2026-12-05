<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Support\PublicAction;

#[PublicAction('Records anonymous blog post view counts without a host actor.')]
final class RecordBlogPostViewAction
{
    /**
     * Increment views count for a blog post.
     */
    public function __invoke(BlogPost|int $post): void
    {
        $postId = $post instanceof BlogPost ? $post->id : $post;

        BlogPost::query()->where('id', $postId)->increment('views_count');
    }
}
