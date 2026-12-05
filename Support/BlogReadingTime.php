<?php

declare(strict_types=1);

namespace Studeo\Blog\Support;

final class BlogReadingTime
{
    private const int WORDS_PER_MINUTE = 200;

    /**
     * Estimate reading time in minutes (~200 words per minute, minimum 1) from Markdown content.
     */
    public static function estimate(string $markdown): int
    {
        if (trim($markdown) === '') {
            return 1;
        }

        $plain = self::toPlainText($markdown);
        $wordCount = self::countWords($plain);

        return max(1, (int) ceil($wordCount / self::WORDS_PER_MINUTE));
    }

    private static function toPlainText(string $markdown): string
    {
        $withoutImages = preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '$1', $markdown) ?? $markdown;
        $withoutLinks = preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $withoutImages) ?? $withoutImages;

        return strip_tags($withoutLinks);
    }

    private static function countWords(string $plain): int
    {
        $matched = preg_match_all('/[\p{L}\p{N}]+(?:[\'’\-][\p{L}\p{N}]+)*/u', $plain);

        return $matched === false ? 0 : $matched;
    }
}
