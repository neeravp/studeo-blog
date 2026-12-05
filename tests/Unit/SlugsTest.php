<?php

declare(strict_types=1);

use Studeo\Blog\Support\Slugs;

it('normalizes an explicit slug when provided', function (): void {
    expect(Slugs::normalize('  Hello, Laravel Blog!  ', 'old-slug', 'Ignored Title', 'post'))
        ->toBe('hello-laravel-blog');
});

it('preserves a normalized existing slug when explicit slug is blank or punctuation-only', function (): void {
    expect(Slugs::normalize(null, '  Existing_Post Slug! ', 'New Title', 'post'))
        ->toBe('existing-post-slug')
        ->and(Slugs::normalize('   ', 'Existing-Slug', 'New Title', 'post'))
        ->toBe('existing-slug')
        ->and(Slugs::normalize('!!!', 'Kept Slug', 'New Title', 'post'))
        ->toBe('kept-slug');
});

it('falls back to a random prefixed slug when explicit and existing slugs normalize to empty', function (): void {
    $fromBlankExplicit = Slugs::normalize('   ', '!!!', 'Fallback Title', 'post');
    $fromPunctuationExplicit = Slugs::normalize('???', null, 'Fallback Title', 'category');

    expect($fromBlankExplicit)->toMatch('/\Apost-[a-z0-9]{6}\z/')
        ->and($fromPunctuationExplicit)->toMatch('/\Acategory-[a-z0-9]{6}\z/');
});

it('derives a slug from fallback source and supports optional random suffixes', function (): void {
    expect(Slugs::normalize(null, null, 'Deep Dive Into Laravel 13!', 'post'))
        ->toBe('deep-dive-into-laravel-13');

    $withSuffix = Slugs::normalize(null, '', 'Deep Dive Into Laravel 13', 'post', appendRandomSuffix: true);
    $withEmptySource = Slugs::normalize(null, null, '!!!', 'post', appendRandomSuffix: true);
    $plainEmptySource = Slugs::normalize(null, null, '---', 'tag');

    expect($withSuffix)->toMatch('/\Adeep-dive-into-laravel-13-[a-z0-9]{6}\z/')
        ->and($withEmptySource)->toMatch('/\Apost-[a-z0-9]{6}\z/')
        ->and($plainEmptySource)->toMatch('/\Atag-[a-z0-9]{6}\z/')
        ->and(Slugs::fallback('post'))->toMatch('/\Apost-[a-z0-9]{6}\z/');
});
