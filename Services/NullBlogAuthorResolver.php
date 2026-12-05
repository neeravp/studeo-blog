<?php

declare(strict_types=1);

namespace Studeo\Blog\Services;

use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;

final class NullBlogAuthorResolver implements BlogAuthorContract
{
    public function resolveAuthor(string $authorId): ?BlogAuthorData
    {
        return null;
    }

    /**
     * @param  list<string>  $authorIds
     * @return array<string, BlogAuthorData>
     */
    public function resolveAuthors(array $authorIds): array
    {
        return [];
    }
}
