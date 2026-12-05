<?php

declare(strict_types=1);

namespace Studeo\Blog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Blog\Enums\BlogSlugEntityType;
use Studeo\Blog\Models\BlogSlugRedirect;

/**
 * @extends Factory<BlogSlugRedirect>
 */
class BlogSlugRedirectFactory extends Factory
{
    protected $model = BlogSlugRedirect::class;

    public function definition(): array
    {
        $words = $this->faker->unique()->words(3, true);
        $slugSource = is_string($words) ? $words : implode(' ', $words);

        return [
            'entity_type' => BlogSlugEntityType::Post->value,
            'entity_id' => 1,
            'old_slug' => Str::slug($slugSource).'-'.Str::lower(Str::random(4)),
        ];
    }
}
