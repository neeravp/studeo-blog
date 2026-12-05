<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Studeo\Blog\Contracts\BlogReactableContract;
use Studeo\Blog\Database\Factories\BlogCommentFactory;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property int $post_id
 * @property string $author_id
 * @property string $body
 * @property BlogContentStatus $status
 * @property int $likes_count
 * @property int $dislikes_count
 * @property int $bookmarks_count
 * @property Carbon|null $approved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BlogPost $post
 */
class BlogComment extends Model implements BlogReactableContract
{
    /** @use HasFactory<BlogCommentFactory> */
    use HasFactory;

    protected $fillable = [
        'post_id',
        'author_id',
        'body',
        'status',
        'likes_count',
        'dislikes_count',
        'bookmarks_count',
        'approved_at',
    ];

    public function getTable(): string
    {
        return Tables::name('comments');
    }

    protected function casts(): array
    {
        return [
            'post_id' => 'integer',
            'status' => BlogContentStatus::class,
            'likes_count' => 'integer',
            'dislikes_count' => 'integer',
            'bookmarks_count' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getAuthorId(): string
    {
        return $this->author_id;
    }

    public function incrementLikes(): void
    {
        $this->increment('likes_count');
    }

    public function decrementLikes(): void
    {
        $this->decrementCounter('likes_count');
    }

    public function incrementDislikes(): void
    {
        $this->increment('dislikes_count');
    }

    public function decrementDislikes(): void
    {
        $this->decrementCounter('dislikes_count');
    }

    public function incrementBookmarks(): void
    {
        $this->increment('bookmarks_count');
    }

    public function decrementBookmarks(): void
    {
        $this->decrementCounter('bookmarks_count');
    }

    private function decrementCounter(string $column): void
    {
        if (static::query()->whereKey($this->id)->where($column, '>', 0)->decrement($column) > 0) {
            $this->setAttribute($column, max(0, (int) $this->getAttribute($column) - 1));
        }
    }

    /**
     * @return BelongsTo<BlogPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'post_id');
    }

    /**
     * @param  Builder<BlogComment>  $query
     * @return Builder<BlogComment>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', BlogContentStatus::Active->value);
    }

    /**
     * @param  Builder<BlogComment>  $query
     * @return Builder<BlogComment>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [
            BlogContentStatus::PendingModeration->value,
            BlogContentStatus::Flagged->value,
        ]);
    }

    public function isActive(): bool
    {
        return $this->status === BlogContentStatus::Active;
    }

    protected static function newFactory(): BlogCommentFactory
    {
        return BlogCommentFactory::new();
    }
}
