<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $data
 */
function blogDatabaseHas(string $table, array $data): void
{
    expect(DB::table($table)->where($data)->exists())->toBeTrue();
}

/**
 * @param  array<string, mixed>  $data
 */
function blogDatabaseMissing(string $table, array $data): void
{
    expect(DB::table($table)->where($data)->exists())->toBeFalse();
}
