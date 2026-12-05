<?php

declare(strict_types=1);

namespace Studeo\Blog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Models\BlogReaction;

/**
 * @extends Factory<BlogReaction>
 */
class BlogReactionFactory extends Factory
{
    protected $model = BlogReaction::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'reactable_type' => 'post',
            'reactable_id' => $this->faker->numberBetween(1, 100),
            'scope' => 'vote',
            'type' => BlogReactionType::Like,
            'created_at' => now(),
        ];
    }

    public function bookmark(): static
    {
        return $this->state([
            'scope' => 'bookmark',
            'type' => BlogReactionType::Bookmark,
        ]);
    }
}
