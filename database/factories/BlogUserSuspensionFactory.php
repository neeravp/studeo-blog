<?php

declare(strict_types=1);

namespace Studeo\Blog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Blog\Models\BlogUserSuspension;

/**
 * @extends Factory<BlogUserSuspension>
 */
class BlogUserSuspensionFactory extends Factory
{
    protected $model = BlogUserSuspension::class;

    public function definition(): array
    {
        return [
            'user_id' => Str::uuid()->toString(),
            'reason' => $this->faker->sentence(),
            'suspended_until' => now()->addDays(7),
        ];
    }

    public function permanent(): static
    {
        return $this->state(['suspended_until' => null]);
    }

    public function expired(): static
    {
        return $this->state(['suspended_until' => now()->subDay()]);
    }
}
