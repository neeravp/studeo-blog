<?php

declare(strict_types=1);

namespace Studeo\Blog\Tests\Support;

use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Data\BlogAuthorData;

final class RecordingAuthorResolver implements BlogAuthorContract
{
    public int $singleCalls = 0;

    public int $batchCalls = 0;

    /** @var list<list<string>> */
    public array $batches = [];

    /**
     * @param  array<string, BlogAuthorData>  $authors
     */
    public function __construct(
        private readonly array $authors = [],
    ) {}

    public function resolveAuthor(string $authorId): ?BlogAuthorData
    {
        $this->singleCalls++;

        return $this->authors[$authorId] ?? null;
    }

    /**
     * @param  list<string>  $authorIds
     * @return array<string, BlogAuthorData>
     */
    public function resolveAuthors(array $authorIds): array
    {
        $this->batchCalls++;
        $this->batches[] = $authorIds;

        $resolved = [];

        foreach ($authorIds as $id) {
            if (isset($this->authors[$id])) {
                $resolved[$id] = $this->authors[$id];
            }
        }

        return $resolved;
    }
}
