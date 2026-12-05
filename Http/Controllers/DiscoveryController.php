<?php

declare(strict_types=1);

namespace Studeo\Blog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\Blog\Http\ActorContext;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Queries\GetAuthorPostsQuery;
use Studeo\Blog\Queries\GetBlogLeaderboardQuery;
use Studeo\Blog\Queries\GetPopularBlogPostsQuery;
use Studeo\Blog\Queries\GetRelatedBlogPostsQuery;
use Studeo\Blog\Queries\GetTrendingBlogPostsQuery;
use Studeo\Blog\Queries\GetUserBookmarksQuery;
use Studeo\Blog\Queries\GetUserReputationHistoryQuery;
use Studeo\Blog\Queries\SearchBlogPostsQuery;

final class DiscoveryController
{
    public function __construct(
        private readonly ActorContext $actors,
    ) {}

    public function popular(Request $request, GetPopularBlogPostsQuery $query): JsonResponse
    {
        $limit = $this->validatedLimit($request, 5);

        return new JsonResponse(['data' => $query($limit)->values()->all()]);
    }

    public function trending(Request $request, GetTrendingBlogPostsQuery $query): JsonResponse
    {
        $limit = $this->validatedLimit($request, 5);

        return new JsonResponse(['data' => $query($limit)->values()->all()]);
    }

    public function related(Request $request, string $slug, GetRelatedBlogPostsQuery $query): JsonResponse
    {
        $post = BlogPost::query()->publiclyVisible()->where('slug', $slug)->first();

        if ($post === null) {
            return new JsonResponse(['message' => 'Post not found.'], 404);
        }

        $limit = $this->validatedLimit($request, 4);

        return new JsonResponse(['data' => $query($post, $limit)->values()->all()]);
    }

    public function search(Request $request, SearchBlogPostsQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'required_without:term', 'string', 'max:255'],
            'term' => ['nullable', 'required_without:q', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $term = (string) ($validated['q'] ?? $validated['term'] ?? '');

        return new JsonResponse($query(
            term: $term,
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    public function leaderboard(Request $request, GetBlogLeaderboardQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'period' => ['nullable', 'string', 'in:all_time,week,month'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $items = $query(
            period: (string) ($validated['period'] ?? 'all_time'),
            limit: (int) ($validated['limit'] ?? 10),
        );

        return new JsonResponse(['data' => $items->values()->all()]);
    }

    public function posts(Request $request, GetAuthorPostsQuery $query): JsonResponse
    {
        $validated = $request->validate([
            'state' => ['nullable', 'string', 'in:draft,scheduled,published,all'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return new JsonResponse($query(
            authorId: $this->actors->requireId(),
            state: (string) ($validated['state'] ?? 'draft'),
            perPage: (int) ($validated['per_page'] ?? 20),
            page: isset($validated['page']) ? (int) $validated['page'] : null,
        ));
    }

    public function bookmarks(Request $request, GetUserBookmarksQuery $query): JsonResponse
    {
        [$perPage, $page] = $this->validatedPagination($request);

        return new JsonResponse($query($this->actors->requireId(), $perPage, $page));
    }

    public function reputation(Request $request, GetUserReputationHistoryQuery $query): JsonResponse
    {
        [$perPage, $page] = $this->validatedPagination($request);

        return new JsonResponse($query($this->actors->requireId(), $perPage, $page));
    }

    private function validatedLimit(Request $request, int $default): int
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return (int) ($validated['limit'] ?? $default);
    }

    /**
     * @return array{0: int, 1: ?int}
     */
    private function validatedPagination(Request $request): array
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return [
            (int) ($validated['per_page'] ?? 20),
            isset($validated['page']) ? (int) $validated['page'] : null,
        ];
    }
}
