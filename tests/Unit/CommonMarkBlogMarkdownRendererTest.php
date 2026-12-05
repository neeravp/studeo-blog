<?php

declare(strict_types=1);

use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Services\CommonMarkBlogMarkdownRenderer;

it('implements BlogMarkdownRenderer and returns empty string for empty input', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;

    expect($renderer)->toBeInstanceOf(BlogMarkdownRenderer::class)
        ->and($renderer->render(''))->toBe('')
        ->and($renderer->renderInline(''))->toBe('');
});

it('renders GitHub Flavored Markdown blocks and formatting in full mode', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;

    $markdown = <<<'MD'
# Post Heading

This is **bold**, *italic*, ~~deprecated~~, and `inline_code()`.

```php
echo 'hello';
```

| Key | Value |
| --- | --- |
| A   | 1     |

- [x] Done task
- [ ] Open task

Visit https://example.org/docs
MD;

    $html = $renderer->render($markdown);

    expect($html)
        ->toContain('<h1>Post Heading</h1>')
        ->toContain('<strong>bold</strong>')
        ->toContain('<em>italic</em>')
        ->toContain('<del>deprecated</del>')
        ->toContain('<code>inline_code()</code>')
        ->toContain('<pre><code class="language-php">')
        ->toContain('<table>')
        ->toContain('<input checked="" disabled="" type="checkbox">')
        ->toContain('<input disabled="" type="checkbox">')
        ->toContain('href="https://example.org/docs"');
});

it('renders inline formatting only without paragraph wrappers or block-level syntax in inline mode', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;

    $inlineHtml = $renderer->renderInline(
        'Check **bold**, *italic*, `code`, ~~strike~~, [guide](https://example.com) and https://example.org'
    );
    $blockAttempt = $renderer->renderInline("# Heading\n> quote\n- item");

    expect($inlineHtml)
        ->toContain('<strong>bold</strong>')
        ->toContain('<em>italic</em>')
        ->toContain('<code>code</code>')
        ->toContain('<del>strike</del>')
        ->toContain('<a rel="nofollow ugc noopener noreferrer" href="https://example.com">guide</a>')
        ->toContain('<a rel="nofollow ugc noopener noreferrer" href="https://example.org">https://example.org</a>')
        ->not()->toContain('<p>')
        ->and($blockAttempt)
        ->not()->toContain('<h1>', '<blockquote>', '<ul>', '<li>', '<p>');
});

it('escapes raw HTML in both full and inline rendering modes', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;
    $payload = '<script>alert("xss")</script> <img src=x onerror=alert(1)> <b>bold</b>';

    $fullHtml = $renderer->render($payload);
    $inlineHtml = $renderer->renderInline($payload);

    foreach ([$fullHtml, $inlineHtml] as $html) {
        expect($html)
            ->toContain('&lt;script&gt;', '&lt;img', '&lt;b&gt;')
            ->not()->toContain('<script', '<img', '<b>');
    }
});

it('blocks unsafe link and image schemes in both full and inline rendering modes', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;
    $unsafeLinks = "[js](javascript:alert(1)) [vbs](vbscript:msgbox(1)) [data](data:text/html,<script>alert(1)</script>) [tab](java\tscript:alert(1))";

    $fullLinksHtml = $renderer->render($unsafeLinks);
    $inlineLinksHtml = $renderer->renderInline($unsafeLinks);

    foreach ([$fullLinksHtml, $inlineLinksHtml] as $html) {
        expect($html)
            ->not()->toContain('href=')
            ->not()->toContain('<script');
    }

    $fullImageHtml = $renderer->render('![x](javascript:alert(1))');
    $inlineImageHtml = $renderer->renderInline('![x](javascript:alert(1))');

    foreach ([$fullImageHtml, $inlineImageHtml] as $html) {
        expect($html)
            ->toContain('src=""')
            ->not()->toContain('javascript:');
    }
});

it('caps block nesting at max_nesting_level 20', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;
    $deepQuotes = str_repeat('> ', 30).'deep';

    $html = $renderer->render($deepQuotes);

    expect(substr_count($html, '<blockquote>'))->toBe(20);
});

it('applies rel="nofollow ugc noopener noreferrer" to external links only in both modes', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;
    $input = '[Docs](https://example.com/guide) [Proto](//example.com/path) https://example.org [Local](/posts/1) [Top](#top)';

    $fullHtml = $renderer->render($input);
    $inlineHtml = $renderer->renderInline($input);

    foreach ([$fullHtml, $inlineHtml] as $html) {
        expect($html)
            ->toContain('<a rel="nofollow ugc noopener noreferrer" href="https://example.com/guide">Docs</a>')
            ->toContain('<a rel="nofollow ugc noopener noreferrer" href="//example.com/path">Proto</a>')
            ->toContain('<a rel="nofollow ugc noopener noreferrer" href="https://example.org">https://example.org</a>')
            ->toContain('<a href="/posts/1">Local</a>')
            ->toContain('<a href="#top">Top</a>');
    }
});

it('renders ++underlined++ inline syntax in both full and inline modes and supports nested inline nodes', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;

    $full = $renderer->render('Mark ++important text++ and ++**bold underline**++ and **++underlined bold++** and ++[Docs](https://example.com)++.');
    $inline = $renderer->renderInline('Short ++note++ and ++**strong**++');

    expect($full)
        ->toContain('<u>important text</u>')
        ->toContain('<u><strong>bold underline</strong></u>')
        ->toContain('<strong><u>underlined bold</u></strong>')
        ->toContain('<u><a rel="nofollow ugc noopener noreferrer" href="https://example.com">Docs</a></u>')
        ->and($inline)
        ->toContain('<u>note</u>')
        ->toContain('<u><strong>strong</strong></u>')
        ->not()->toContain('<p>');
});

it('does not convert arithmetic, C++ tokens, code spans, or unmatched ++ markers into underline tags', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;

    $input = <<<'MD'
Use C++ and g++ for `++inline_code++` or a + b + c and ++i and ++j. Also +++triple+++, ++++, and unmatched ++marker.

```php
$x = '++not_underlined++';
```
MD;

    $full = $renderer->render($input);
    $inline = $renderer->renderInline('Use C++ and g++ with `++code++` and a + b + c and ++unclosed');

    expect($full)
        ->not()->toContain('<u>')
        ->not()->toContain('</u>')
        ->toContain('C++ and g++')
        ->toContain('<code>++inline_code++</code>')
        ->and($inline)
        ->not()->toContain('<u>')
        ->not()->toContain('</u>')
        ->toContain('C++ and g++');
});

it('keeps raw HTML escaped inside and outside ++underlined++ spans', function (): void {
    $renderer = new CommonMarkBlogMarkdownRenderer;

    $full = $renderer->render('<u>raw</u> and ++<script>alert(1)</script>++');
    $inline = $renderer->renderInline('<u>raw</u> and ++<img src=x onerror=alert(1)>++');

    expect($full)
        ->toContain('&lt;u&gt;raw&lt;/u&gt;')
        ->toContain('<u>&lt;script&gt;alert(1)&lt;/script&gt;</u>')
        ->not()->toContain('<script')
        ->and($inline)
        ->toContain('&lt;u&gt;raw&lt;/u&gt;')
        ->toContain('<u>&lt;img')
        ->not()->toContain('<img');
});
