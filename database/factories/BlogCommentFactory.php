<?php

declare(strict_types=1);

namespace Studeo\Blog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;

/**
 * @extends Factory<BlogComment>
 */
class BlogCommentFactory extends Factory
{
    protected $model = BlogComment::class;

    public function definition(): array
    {
        return [
            'post_id' => BlogPost::factory(),
            'author_id' => Str::uuid()->toString(),
            'body' => $this->faker->paragraph(),
            'status' => BlogContentStatus::Active,
            'likes_count' => 0,
            'dislikes_count' => 0,
            'bookmarks_count' => 0,
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state([
            'status' => BlogContentStatus::PendingModeration,
            'approved_at' => null,
        ]);
    }

    public function flagged(): static
    {
        return $this->state([
            'status' => BlogContentStatus::Flagged,
            'approved_at' => null,
        ]);
    }

    public function spam(): static
    {
        return $this->state([
            'status' => BlogContentStatus::Spam,
            'approved_at' => null,
        ]);
    }
}
