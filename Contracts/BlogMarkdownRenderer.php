<?php

declare(strict_types=1);

namespace Studeo\Blog\Contracts;

interface BlogMarkdownRenderer
{
    /**
     * Render full GitHub Flavored Markdown into sanitized HTML.
     */
    public function render(string $markdown): string;

    /**
     * Render inline Markdown formatting only into sanitized HTML.
     */
    public function renderInline(string $markdown): string;
}
