<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Services\BlogAbilityCatalog;
use Studeo\Blog\Support\Tables;

it('returns all 25 core BlogAbility keys plus enabled custom abilities', function (): void {
    $catalog = app(BlogAbilityCatalog::class);
    $catalog->forget();

    DB::table(Tables::name('custom_abilities'))->insert([
        [
            'key' => 'app.blog.feature',
            'label' => 'Feature Blog',
            'description' => null,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'key' => 'app.blog.disabled_feature',
            'label' => 'Disabled Feature',
            'description' => null,
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $keys = $catalog->keys();

    foreach (BlogAbility::cases() as $ability) {
        expect($keys)->toContain($ability->value)
            ->and($catalog->has($ability->value))->toBeTrue();
    }

    expect($keys)->toContain('app.blog.feature')
        ->and($keys)->not->toContain('app.blog.disabled_feature')
        ->and($catalog->has('app.blog.feature'))->toBeTrue()
        ->and($catalog->has('app.blog.disabled_feature'))->toBeFalse()
        ->and($catalog->has('app.blog.unknown'))->toBeFalse();
});

it('caches the stateless key list until forget() is called', function (): void {
    $catalog = app(BlogAbilityCatalog::class);
    $catalog->forget();

    expect($catalog->has('app.blog.cached_check'))->toBeFalse();

    DB::table(Tables::name('custom_abilities'))->insert([
        'key' => 'app.blog.cached_check',
        'label' => 'Cached Check',
        'description' => null,
        'enabled' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($catalog->has('app.blog.cached_check'))->toBeFalse();

    $catalog->forget();

    expect($catalog->has('app.blog.cached_check'))->toBeTrue();
});

it('falls back to core enum keys when custom_abilities table does not exist', function (): void {
    $catalog = app(BlogAbilityCatalog::class);

    config()->set('blog.tables.custom_abilities', 'nonexistent_custom_abilities');
    $catalog->forget();

    try {
        $keys = $catalog->keys();

        expect($keys)->toHaveCount(25)
            ->and($catalog->has(BlogAbility::PostPublish->value))->toBeTrue()
            ->and($catalog->has('app.blog.anything'))->toBeFalse();
    } finally {
        config()->set('blog.tables.custom_abilities', 'custom_abilities');
        $catalog->forget();
    }
});
