<?php

declare(strict_types=1);

namespace Studeo\Blog\Contracts;

use Studeo\Blog\Data\BlogAuthorData;

interface BlogAuthorContract
{
    /**
     * Resolve non-PII author metadata by ID.
     */
    public function resolveAuthor(string $authorId): ?BlogAuthorData;

    /**
     * Batch-resolve non-PII author metadata keyed by author ID.
     *
     * @param  list<string>  $authorIds
     * @return array<string, BlogAuthorData>
     */
    public function resolveAuthors(array $authorIds): array;
}
