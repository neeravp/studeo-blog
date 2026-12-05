<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Studeo\Blog\Services\BlogAbilityCatalog;
use Studeo\Blog\Services\CustomBlogAbilityService;
use Studeo\Blog\Support\Tables;

it('validates and creates a custom ability through the service', function (): void {
    $id = app(CustomBlogAbilityService::class)->create([
        'key' => 'app.blog.moderate',
        'label' => 'Moderate Blog',
        'description' => 'Application moderation ability.',
        'enabled' => true,
    ]);

    $row = DB::table(Tables::name('custom_abilities'))->where('id', $id)->first();

    if (! $row instanceof stdClass) {
        throw new RuntimeException('Expected custom ability row.');
    }

    expect($row->key)->toBe('app.blog.moderate')
        ->and($row->label)->toBe('Moderate Blog')
        ->and((bool) $row->enabled)->toBeTrue();
});

it('rejects invalid custom ability metadata before writing', function (): void {
    expect(fn () => app(CustomBlogAbilityService::class)->create([
        'key' => 'blog.moderate',
        'label' => '',
        'description' => null,
        'enabled' => 'yes',
    ]))->toThrow(ValidationException::class);

    expect(DB::table(Tables::name('custom_abilities'))->count())->toBe(0);
});

it('rejects uppercase and empty-suffix app.blog.* keys before writing', function (): void {
    $service = app(CustomBlogAbilityService::class);

    foreach (['App.blog.moderate', 'app.blog.', 'app.forum.moderate'] as $invalidKey) {
        $thrown = null;

        try {
            $service->create([
                'key' => $invalidKey,
                'label' => 'Invalid Key',
                'description' => null,
                'enabled' => true,
            ]);
        } catch (ValidationException $exception) {
            $thrown = $exception;
        }

        expect($thrown)->toBeInstanceOf(ValidationException::class)
            ->and($thrown?->errors())->toHaveKey('key');
    }

    expect(DB::table(Tables::name('custom_abilities'))->count())->toBe(0);
});

it('enforces case-sensitive app.blog._% CHECK constraint at the database layer', function (): void {
    $table = Tables::name('custom_abilities');

    foreach (['blog.invalid', 'App.blog.valid', 'app.blog.'] as $invalidKey) {
        expect(fn () => DB::transaction(static fn (): bool => DB::table($table)->insert([
            'key' => $invalidKey,
            'label' => 'Invalid Key',
            'description' => null,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ])))->toThrow(QueryException::class);
    }

    DB::table($table)->insert([
        'key' => 'app.blog.valid',
        'label' => 'Valid Key',
        'description' => null,
        'enabled' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    blogDatabaseHas($table, ['key' => 'app.blog.valid']);
});

it('validates and updates an existing custom ability through the service', function (): void {
    $id = app(CustomBlogAbilityService::class)->create([
        'key' => 'app.blog.moderate',
        'label' => 'Moderate Blog',
        'description' => null,
        'enabled' => true,
    ]);

    expect(app(CustomBlogAbilityService::class)->update($id, [
        'key' => 'app.blog.moderate',
        'label' => 'Moderate the Blog',
        'description' => 'Updated description.',
        'enabled' => false,
    ]))->toBeTrue()
        ->and(DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('label'))
        ->toBe('Moderate the Blog')
        ->and((bool) DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('enabled'))
        ->toBeFalse();
});

it('rejects duplicate custom ability keys with a validation error before writing', function (): void {
    $service = app(CustomBlogAbilityService::class);
    $service->create([
        'key' => 'app.blog.moderate',
        'label' => 'Moderate Blog',
        'description' => null,
        'enabled' => true,
    ]);

    $thrown = null;

    try {
        $service->create([
            'key' => 'app.blog.moderate',
            'label' => 'Duplicate Moderate Blog',
            'description' => null,
            'enabled' => true,
        ]);
    } catch (ValidationException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->toBeInstanceOf(ValidationException::class)
        ->and($thrown?->errors())->toHaveKey('key')
        ->and(DB::table(Tables::name('custom_abilities'))->count())->toBe(1);
});

it('refuses changing a custom ability key on update and allows updating metadata without resending key', function (): void {
    $service = app(CustomBlogAbilityService::class);
    $id = $service->create([
        'key' => 'app.blog.moderate',
        'label' => 'Moderate Blog',
        'description' => null,
        'enabled' => true,
    ]);

    $thrown = null;

    try {
        $service->update($id, [
            'key' => 'app.blog.renamed',
            'label' => 'Renamed',
            'description' => null,
            'enabled' => true,
        ]);
    } catch (ValidationException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->toBeInstanceOf(ValidationException::class)
        ->and($thrown?->errors())->toHaveKey('key')
        ->and(DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('key'))->toBe('app.blog.moderate')
        ->and(DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('label'))->toBe('Moderate Blog');

    expect($service->update($id, [
        'label' => 'Metadata Only',
        'description' => 'Updated',
        'enabled' => false,
    ]))->toBeTrue()
        ->and(DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('key'))->toBe('app.blog.moderate')
        ->and(DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('label'))->toBe('Metadata Only')
        ->and(DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('description'))->toBe('Updated')
        ->and((bool) DB::table(Tables::name('custom_abilities'))->where('id', $id)->value('enabled'))->toBeFalse();

    expect($service->update(999999, [
        'label' => 'Missing',
        'description' => null,
        'enabled' => true,
    ]))->toBeFalse();
});

it('invalidates the ability catalog cache after creating and updating custom abilities', function (): void {
    $catalog = app(BlogAbilityCatalog::class);
    $service = app(CustomBlogAbilityService::class);

    $catalog->forget();
    expect($catalog->keys())->not->toContain('app.blog.export');

    $id = $service->create([
        'key' => 'app.blog.export',
        'label' => 'Export Blog',
        'description' => null,
        'enabled' => true,
    ]);

    expect($catalog->keys())->toContain('app.blog.export');

    $service->update($id, [
        'label' => 'Export Blog',
        'description' => null,
        'enabled' => false,
    ]);

    expect($catalog->keys())->not->toContain('app.blog.export');
});
