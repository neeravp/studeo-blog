<?php

declare(strict_types=1);

use Studeo\Blog\Screens;

afterEach(function (): void {
    config()->set('blog.screens.prefix', '/blog');
    config()->set('blog.guest_access.allow_reading', true);
});

it('exposes the canonical 13-screen map with names, paths, requirements, and transitions', function (): void {
    $screens = Screens::all();

    expect(array_keys($screens))->toBe([
        'index',
        'category',
        'tag',
        'search',
        'post.show',
        'leaderboard',
        'post.create',
        'post.edit',
        'drafts',
        'bookmarks',
        'moderation',
        'categories.manage',
        'tags.manage',
    ])
        ->and(Screens::name('index'))->toBe('blog.screens.index')
        ->and(Screens::path('index'))->toBe('/blog')
        ->and(Screens::requires('index'))->toBe(['read'])
        ->and(Screens::then('index', 'store'))->toBeNull()
        ->and(Screens::name('post.show'))->toBe('blog.screens.post.show')
        ->and(Screens::path('post.show'))->toBe('/blog/posts/{post}')
        ->and(Screens::then('post.show', 'destroy'))->toBe('index')
        ->and(Screens::name('post.create'))->toBe('blog.screens.post.create')
        ->and(Screens::path('post.create'))->toBe('/blog/posts/create')
        ->and(Screens::requires('post.create'))->toBe(['auth'])
        ->and(Screens::then('post.create', 'store'))->toBe('post.show')
        ->and(Screens::path('post.edit'))->toBe('/blog/posts/{post}/edit')
        ->and(Screens::then('post.edit', 'update'))->toBe('post.show')
        ->and(Screens::then('post.edit', 'destroy'))->toBe('index')
        ->and(Screens::path('drafts'))->toBe('/blog/drafts')
        ->and(Screens::requires('drafts'))->toBe(['auth'])
        ->and(Screens::path('categories.manage'))->toBe('/blog/manage/categories')
        ->and(Screens::path('tags.manage'))->toBe('/blog/manage/tags');
});

it('derives guest access and authentication flags from blog.guest_access.allow_reading', function (): void {
    config()->set('blog.guest_access.allow_reading', true);

    foreach (['index', 'category', 'tag', 'search', 'post.show', 'leaderboard'] as $readScreen) {
        expect(Screens::allowsGuest($readScreen))->toBeTrue()
            ->and(Screens::requiresAuth($readScreen))->toBeFalse();
    }

    foreach (['post.create', 'post.edit', 'drafts', 'bookmarks', 'moderation', 'categories.manage', 'tags.manage'] as $authScreen) {
        expect(Screens::allowsGuest($authScreen))->toBeFalse()
            ->and(Screens::requiresAuth($authScreen))->toBeTrue();
    }

    config()->set('blog.guest_access.allow_reading', false);

    expect(Screens::allowsGuest('index'))->toBeFalse()
        ->and(Screens::requiresAuth('index'))->toBeTrue()
        ->and(Screens::allowsGuest('post.show'))->toBeFalse()
        ->and(Screens::requiresAuth('post.show'))->toBeTrue()
        ->and(Screens::allowsGuest('post.create'))->toBeFalse();
});

it('throws InvalidArgumentException for unknown screen keys', function (): void {
    expect(fn () => Screens::name('unknown.screen'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::path('unknown.screen'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::requires('unknown.screen'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::then('unknown.screen', 'store'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::allowsGuest('unknown.screen'))->toThrow(InvalidArgumentException::class);
});

it('normalizes configurable screen prefixes across path(), all(), and pathFor()', function (): void {
    expect(Screens::prefix())->toBe('/blog');

    config()->set('blog.screens.prefix', '/articles');
    expect(Screens::prefix())->toBe('/articles')
        ->and(Screens::path('index'))->toBe('/articles')
        ->and(Screens::path('post.show'))->toBe('/articles/posts/{post}')
        ->and(Screens::all()['category']['path'])->toBe('/articles/categories/{category}');

    config()->set('blog.screens.prefix', 'articles/');
    expect(Screens::prefix())->toBe('/articles');

    config()->set('blog.screens.prefix', '/app//articles/');
    expect(Screens::prefix())->toBe('/app/articles')
        ->and(Screens::path('leaderboard'))->toBe('/app/articles/leaderboard');

    config()->set('blog.screens.prefix', '');
    expect(Screens::prefix())->toBe('/')
        ->and(Screens::path('index'))->toBe('/')
        ->and(Screens::path('post.show'))->toBe('/posts/{post}');

    config()->set('blog.screens.prefix', '/');
    expect(Screens::prefix())->toBe('/');

    config()->set('blog.screens.prefix', 123);
    expect(Screens::prefix())->toBe('/blog');

    config()->set('blog.screens.prefix', ['invalid']);
    expect(Screens::prefix())->toBe('/blog');
});

it('builds parameter-substituted paths via pathFor() with explicit prefix overrides', function (): void {
    config()->set('blog.screens.prefix', '/blog');

    expect(Screens::pathFor('index'))->toBe('/blog')
        ->and(Screens::pathFor('post.show', ['post' => 'my-slug']))->toBe('/blog/posts/my-slug')
        ->and(Screens::pathFor('category', ['category' => 'a b/c']))->toBe('/blog/categories/a%20b%2Fc')
        ->and(Screens::pathFor('post.show', ['post' => 'my-slug'], '/journal'))->toBe('/journal/posts/my-slug')
        ->and(Screens::pathFor('post.show', ['post' => 'my-slug'], '/'))->toBe('/posts/my-slug')
        ->and(fn () => Screens::pathFor('post.show'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Screens::pathFor('post.show', ['post' => '   ']))->toThrow(InvalidArgumentException::class);
});

it('rejects schemes, dot-segment traversal, query strings, backslashes, and control characters in prefixes and parameters', function (): void {
    foreach ([
        'https://evil.com/blog',
        'http://evil.com',
        'javascript:alert(1)',
        '/blog/../admin',
        '../admin',
        '.',
        '/blog?next=evil',
        '/blog#fragment',
        '/blog\\admin',
        "/blog\r\nX-Injected: 1",
        "/blog\0bad",
    ] as $unsafePrefix) {
        expect(fn () => Screens::prefix($unsafePrefix))->toThrow(InvalidArgumentException::class);
    }

    foreach (['.', '..', "bad\r\nslug", "bad\nslug", "bad\0slug"] as $unsafeParameter) {
        expect(fn () => Screens::pathFor('post.show', ['post' => $unsafeParameter]))->toThrow(InvalidArgumentException::class);
    }
});
