<?php

declare(strict_types=1);

use Studeo\Blog\Support\Tables;

afterEach(function (): void {
    config()->set('blog.table_prefix', 'blog_');
    config()->set('blog.tables', [
        'categories' => 'categories',
        'tags' => 'tags',
        'posts' => 'posts',
        'post_tag' => 'post_tag',
        'comments' => 'comments',
        'reactions' => 'reactions',
        'flags' => 'flags',
        'reputation_ledgers' => 'reputation_ledgers',
        'user_suspensions' => 'user_suspensions',
        'custom_abilities' => 'custom_abilities',
        'slug_redirects' => 'slug_redirects',
        'images' => 'images',
    ]);
});

it('resolves all default table names with the blog prefix', function (): void {
    $expected = [
        'categories' => 'blog_categories',
        'tags' => 'blog_tags',
        'posts' => 'blog_posts',
        'post_tag' => 'blog_post_tag',
        'comments' => 'blog_comments',
        'reactions' => 'blog_reactions',
        'flags' => 'blog_flags',
        'reputation_ledgers' => 'blog_reputation_ledgers',
        'user_suspensions' => 'blog_user_suspensions',
        'custom_abilities' => 'blog_custom_abilities',
        'slug_redirects' => 'blog_slug_redirects',
        'images' => 'blog_images',
    ];

    expect(Tables::KEYS)->toBe(array_keys($expected));

    foreach ($expected as $key => $table) {
        expect(Tables::name($key))->toBe($table);
    }
});

it('applies custom prefixes and per-table suffix overrides with safe fallbacks', function (): void {
    config()->set('blog.table_prefix', 'editorial_');
    config()->set('blog.tables.categories', 'sections');

    expect(Tables::name('categories'))->toBe('editorial_sections')
        ->and(Tables::name('posts'))->toBe('editorial_posts');

    config()->set('blog.table_prefix', '');
    expect(Tables::name('categories'))->toBe('sections')
        ->and(Tables::name('tags'))->toBe('tags');

    config()->set('blog.table_prefix', 123);
    config()->set('blog.tables.categories', '');
    config()->set('blog.tables.tags', ['invalid']);

    expect(Tables::name('categories'))->toBe('blog_categories')
        ->and(Tables::name('tags'))->toBe('blog_tags');
});

it('refuses unknown table keys', function (): void {
    expect(fn () => Tables::name('unknown_table'))
        ->toThrow(InvalidArgumentException::class, 'categories, tags');
});

it('builds deterministic bounded index names across index types and truncates with a hash', function (): void {
    expect(Tables::MAX_INDEX_NAME_LENGTH)->toBe(63);

    expect(Tables::indexName('posts', ['category-id'], 'foreign'))
        ->toBe('blog_posts_category_id_foreign')
        ->and(Tables::indexName('custom_abilities', ['key.namespace'], 'check'))
        ->toBe('blog_custom_abilities_key_namespace_check')
        ->and(Tables::indexName('categories', ['slug'], 'unique'))
        ->toBe('blog_categories_slug_unique');

    config()->set('blog.table_prefix', 'studeo_custom_long_prefix_2026_');

    $first = Tables::indexName('reputation_ledgers', ['very_long_alpha_column_name_one'], 'index');
    $second = Tables::indexName('reputation_ledgers', ['very_long_alpha_column_name_two'], 'index');

    expect($first)->toBe(Tables::indexName('reputation_ledgers', ['very_long_alpha_column_name_one'], 'index'))
        ->and(strlen($first))->toBe(63)
        ->and(strlen($second))->toBe(63)
        ->and(substr($first, 0, 54))->toBe(substr($second, 0, 54))
        ->and($first)->not->toBe($second)
        ->and($first)->toMatch('/\A[a-z0-9_]{54}_[a-f0-9]{8}\z/');
});

it('refuses empty column lists or unsupported index types', function (): void {
    expect(fn () => Tables::indexName('posts', [], 'index'))
        ->toThrow(InvalidArgumentException::class, 'column')
        ->and(fn () => Tables::indexName('posts', ['slug'], 'primary'))
        ->toThrow(InvalidArgumentException::class, 'index type');
});
