<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Support\Tables;

final class BlogAbilityCatalog
{
    private const string CACHE_KEY = 'blog.abilities.catalog';

    public function __construct(private readonly Repository $cache) {}

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return $this->cache->rememberForever(self::CACHE_KEY, fn (): array => $this->loadKeys());
    }

    public function has(string $key): bool
    {
        return in_array($key, $this->keys(), true);
    }

    public function forget(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @return list<string>
     */
    private function loadKeys(): array
    {
        $coreKeys = array_map(
            static fn (BlogAbility $ability): string => $ability->value,
            BlogAbility::cases(),
        );

        return array_values(array_unique([...$coreKeys, ...$this->loadCustomKeys()]));
    }

    /**
     * @return list<string>
     */
    private function loadCustomKeys(): array
    {
        $table = Tables::name('custom_abilities');

        if (! Schema::hasTable($table)) {
            return [];
        }

        return array_values(DB::table($table)
            ->where('enabled', true)
            ->orderBy('key')
            ->pluck('key')
            ->map(static fn (mixed $key): string => (string) $key)
            ->all());
    }
}
