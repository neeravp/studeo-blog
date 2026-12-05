<?php

declare(strict_types=1);

namespace Studeo\Blog\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Studeo\Blog\Contracts\BlogAuthorContract;
use Studeo\Blog\Contracts\BlogMarkdownRenderer;
use Studeo\Blog\Data\BlogAuthorData;
use Studeo\Blog\Data\BlogCommentData;
use Studeo\Blog\Data\BlogPostDetailData;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Models\BlogReaction;
use Studeo\Blog\Services\BlogFeaturedImageResolver;

/**
 * Retrieve a publicly visible blog post detail graph by slug with active comments, single-batch authors, and viewer reactions.
 */
final class GetBlogPostBySlugQuery
{
    public function __construct(
        private readonly BlogAuthorContract $authors,
        private readonly BlogMarkdownRenderer $markdown,
        private readonly BlogFeaturedImageResolver $featuredImages,
    ) {}

    public function __invoke(string $slug, ?string $viewerId = null, string $commentSort = 'oldest'): ?BlogPostDetailData
    {
        $post = $this->findPostBySlug($slug);

        if ($post === null) {
            return null;
        }

        $comments = $this->sortComments($post->comments, $commentSort);
        $authors = $this->resolveAllAuthors($post, $comments);
        $reactions = $this->fetchViewerReactions($viewerId, $post, $comments);
        $image = $this->featuredImages->resolve($post->featuredImage);

        return $this->buildDetailData($post, $comments, $authors, $reactions, $image);
    }

    private function findPostBySlug(string $slug): ?BlogPost
    {
        return BlogPost::query()
            ->publiclyVisible()
            ->with([
                'category',
                'tags',
                'featuredImage',
                'comments' => fn ($query) => $query->active()->orderBy('created_at')->orderBy('id'),
            ])
            ->where('slug', $slug)
            ->first();
    }

    /**
     * @param  Collection<int, BlogComment>  $comments
     * @return Collection<int, BlogComment>
     */
    private function sortComments(Collection $comments, string $commentSort): Collection
    {
        $sorted = $comments->all();
        usort($sorted, fn (BlogComment $a, BlogComment $b): int => $this->compareComments($a, $b, $commentSort));

        return collect($sorted);
    }

    private function compareComments(BlogComment $a, BlogComment $b, string $commentSort): int
    {
        return match ($commentSort) {
            'newest' => [$b->created_at?->getTimestamp() ?? 0, $b->id] <=> [$a->created_at?->getTimestamp() ?? 0, $a->id],
            'votes' => [($b->likes_count - $b->dislikes_count), $a->created_at?->getTimestamp() ?? 0, $a->id]
                <=> [($a->likes_count - $a->dislikes_count), $b->created_at?->getTimestamp() ?? 0, $b->id],
            default => [$a->created_at?->getTimestamp() ?? 0, $a->id] <=> [$b->created_at?->getTimestamp() ?? 0, $b->id],
        };
    }

    /**
     * @param  Collection<int, BlogComment>  $comments
     * @return array<string, BlogAuthorData>
     */
    private function resolveAllAuthors(BlogPost $post, Collection $comments): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_unique([$post->author_id, ...$comments->pluck('author_id')->all()]));

        return $ids === [] ? [] : $this->authors->resolveAuthors($ids);
    }

    /**
     * @param  Collection<int, BlogComment>  $comments
     * @return array{votes: array<string, BlogReactionType>, bookmarks: array<string, bool>}
     */
    private function fetchViewerReactions(?string $viewerId, BlogPost $post, Collection $comments): array
    {
        if (! $this->hasViewer($viewerId)) {
            return ['votes' => [], 'bookmarks' => []];
        }

        /** @var list<int> $commentIds */
        $commentIds = array_values(array_map('intval', $comments->pluck('id')->all()));
        $rows = BlogReaction::query()
            ->where('user_id', $viewerId)
            ->where(function (Builder $sub) use ($post, $commentIds): void {
                $sub->where(fn (Builder $q): Builder => $q->where('reactable_type', 'post')->where('reactable_id', $post->id));
                $this->orWhereCommentTargets($sub, $commentIds);
            })
            ->get();

        return $this->indexReactions($rows);
    }

    /**
     * @phpstan-assert-if-true non-empty-string $viewerId
     */
    private function hasViewer(?string $viewerId): bool
    {
        return $viewerId !== null && trim($viewerId) !== '';
    }

    /**
     * @param  Builder<BlogReaction>  $sub
     * @param  list<int>  $commentIds
     */
    private function orWhereCommentTargets(Builder $sub, array $commentIds): void
    {
        if ($commentIds !== []) {
            $sub->orWhere(fn (Builder $q): Builder => $q->where('reactable_type', 'comment')->whereIn('reactable_id', $commentIds));
        }
    }

    /**
     * @param  Collection<int, BlogReaction>  $rows
     * @return array{votes: array<string, BlogReactionType>, bookmarks: array<string, bool>}
     */
    private function indexReactions(Collection $rows): array
    {
        $votes = [];
        $bookmarks = [];

        foreach ($rows as $reaction) {
            $key = "{$reaction->reactable_type}:{$reaction->reactable_id}";
            if ($reaction->scope === 'bookmark') {
                $bookmarks[$key] = true;
            } else {
                $votes[$key] = $reaction->type;
            }
        }

        return ['votes' => $votes, 'bookmarks' => $bookmarks];
    }

    /**
     * @param  Collection<int, BlogComment>  $comments
     * @param  array<string, BlogAuthorData>  $authors
     * @param  array{votes: array<string, BlogReactionType>, bookmarks: array<string, bool>}  $reactions
     * @param  array{url: ?string, srcset: ?string}  $image
     */
    private function buildDetailData(
        BlogPost $post,
        Collection $comments,
        array $authors,
        array $reactions,
        array $image,
    ): BlogPostDetailData {
        return BlogPostDetailData::fromModel(
            post: $post,
            bodyHtml: $this->markdown->render($post->body),
            author: $authors[$post->author_id] ?? null,
            comments: $this->buildCommentsData($comments, $authors, $reactions),
            featuredImageUrl: $image['url'],
            featuredImageSrcset: $image['srcset'],
            viewerVote: $reactions['votes']["post:{$post->id}"] ?? null,
            viewerBookmarked: $reactions['bookmarks']["post:{$post->id}"] ?? false,
        );
    }

    /**
     * @param  Collection<int, BlogComment>  $comments
     * @param  array<string, BlogAuthorData>  $authors
     * @param  array{votes: array<string, BlogReactionType>, bookmarks: array<string, bool>}  $reactions
     * @return list<BlogCommentData>
     */
    private function buildCommentsData(Collection $comments, array $authors, array $reactions): array
    {
        return array_values($comments->map(fn (BlogComment $comment): BlogCommentData => BlogCommentData::fromModel(
            comment: $comment,
            bodyHtml: $this->markdown->renderInline($comment->body),
            author: $authors[$comment->author_id] ?? null,
            viewerVote: $reactions['votes']["comment:{$comment->id}"] ?? null,
            viewerBookmarked: $reactions['bookmarks']["comment:{$comment->id}"] ?? false,
        ))->all());
    }
}
