<?php

declare(strict_types=1);

namespace Studeo\Blog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Blog\Models\BlogReputationLedger;

/**
 * @extends Factory<BlogReputationLedger>
 */
class BlogReputationLedgerFactory extends Factory
{
    protected $model = BlogReputationLedger::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'actor_id' => null,
            'points' => $this->faker->randomElement([50, 10, 5, -2, 1]),
            'action' => $this->faker->randomElement(['post_published', 'comment_approved', 'like_received', 'like_given']),
            'reference_type' => 'post',
            'reference_id' => $this->faker->numberBetween(1, 100),
            'created_at' => now(),
        ];
    }
}
