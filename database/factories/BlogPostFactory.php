<?php

declare(strict_types=1);

namespace Studeo\Blog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Models\BlogCategory;
use Studeo\Blog\Models\BlogPost;

/**
 * @extends Factory<BlogPost>
 */
class BlogPostFactory extends Factory
{
    protected $model = BlogPost::class;

    public function definition(): array
    {
        $title = $this->faker->sentence(6);

        return [
            'category_id' => BlogCategory::factory(),
            'author_id' => Str::uuid()->toString(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'excerpt' => null,
            'body' => $this->faker->paragraphs(3, true),
            'featured_image_id' => null,
            'published_at' => now()->subMinute(),
            'status' => BlogContentStatus::Active,
            'is_enabled' => true,
            'is_pinned' => false,
            'is_locked' => false,
            'views_count' => 0,
            'likes_count' => 0,
            'dislikes_count' => 0,
            'bookmarks_count' => 0,
            'comments_count' => 0,
            'approved_at' => now(),
            'first_published_awarded' => true,
        ];
    }

    public function draft(): static
    {
        return $this->state([
            'published_at' => null,
            'first_published_awarded' => false,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state([
            'published_at' => now()->addDay(),
            'first_published_awarded' => false,
        ]);
    }

    public function pending(): static
    {
        return $this->state([
            'status' => BlogContentStatus::PendingModeration,
            'approved_at' => null,
            'first_published_awarded' => false,
        ]);
    }

    public function flagged(): static
    {
        return $this->state([
            'status' => BlogContentStatus::Flagged,
            'approved_at' => null,
            'first_published_awarded' => false,
        ]);
    }

    public function spam(): static
    {
        return $this->state([
            'status' => BlogContentStatus::Spam,
            'approved_at' => null,
            'first_published_awarded' => false,
        ]);
    }

    public function pinned(): static
    {
        return $this->state(['is_pinned' => true]);
    }

    public function locked(): static
    {
        return $this->state(['is_locked' => true]);
    }

    public function disabled(): static
    {
        return $this->state(['is_enabled' => false]);
    }
}
