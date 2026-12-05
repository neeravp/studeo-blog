<?php

declare(strict_types=1);

namespace Studeo\Blog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Blog\Enums\BlogFlagReason;
use Studeo\Blog\Models\BlogFlag;

/**
 * @extends Factory<BlogFlag>
 */
class BlogFlagFactory extends Factory
{
    protected $model = BlogFlag::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'flaggable_type' => 'post',
            'flaggable_id' => $this->faker->numberBetween(1, 100),
            'reason' => BlogFlagReason::Spam,
            'notes' => $this->faker->sentence(),
            'resolved_at' => null,
            'created_at' => now(),
        ];
    }

    public function resolved(): static
    {
        return $this->state(['resolved_at' => now()]);
    }
}
