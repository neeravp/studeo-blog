<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Studeo\Blog\Contracts\BlogReactableContract;
use Studeo\Blog\Database\Factories\BlogPostFactory;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property int $category_id
 * @property string $author_id
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string $body
 * @property int|null $featured_image_id
 * @property Carbon|null $published_at
 * @property BlogContentStatus $status
 * @property bool $is_enabled
 * @property bool $is_pinned
 * @property bool $is_locked
 * @property int $views_count
 * @property int $likes_count
 * @property int $dislikes_count
 * @property int $bookmarks_count
 * @property int $comments_count
 * @property Carbon|null $approved_at
 * @property bool $first_published_awarded
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BlogCategory $category
 * @property-read BlogImage|null $featuredImage
 * @property-read Collection<int, BlogTag> $tags
 * @property-read Collection<int, BlogComment> $comments
 */
class BlogPost extends Model implements BlogReactableContract
{
    /** @use HasFactory<BlogPostFactory> */
    use HasFactory;

    protected $fillable = [
        'category_id',
        'author_id',
        'title',
        'slug',
        'excerpt',
        'body',
        'featured_image_id',
        'published_at',
        'status',
        'is_enabled',
        'is_pinned',
        'is_locked',
        'views_count',
        'likes_count',
        'dislikes_count',
        'bookmarks_count',
        'comments_count',
        'approved_at',
        'first_published_awarded',
    ];

    public function getTable(): string
    {
        return Tables::name('posts');
    }

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'featured_image_id' => 'integer',
            'published_at' => 'datetime',
            'status' => BlogContentStatus::class,
            'is_enabled' => 'boolean',
            'is_pinned' => 'boolean',
            'is_locked' => 'boolean',
            'views_count' => 'integer',
            'likes_count' => 'integer',
            'dislikes_count' => 'integer',
            'bookmarks_count' => 'integer',
            'comments_count' => 'integer',
            'approved_at' => 'datetime',
            'first_published_awarded' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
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
     * @return BelongsTo<BlogCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<BlogImage, $this>
     */
    public function featuredImage(): BelongsTo
    {
        return $this->belongsTo(BlogImage::class, 'featured_image_id');
    }

    /**
     * @return BelongsToMany<BlogTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(BlogTag::class, Tables::name('post_tag'), 'post_id', 'tag_id');
    }

    /**
     * @return HasMany<BlogComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(BlogComment::class, 'post_id');
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', BlogContentStatus::Active->value);
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [
            BlogContentStatus::PendingModeration->value,
            BlogContentStatus::Flagged->value,
        ]);
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->whereNull('published_at');
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopeScheduled(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '>', now());
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopePinned(Builder $query): Builder
    {
        return $query->where('is_pinned', true);
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    /**
     * @param  Builder<BlogPost>  $query
     * @return Builder<BlogPost>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_enabled', true)
            ->where('status', BlogContentStatus::Active->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery->where('is_enabled', true));
    }

    public function isDraft(): bool
    {
        return $this->published_at === null;
    }

    public function isScheduled(): bool
    {
        return $this->published_at !== null && $this->published_at->isFuture();
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && ! $this->published_at->isFuture();
    }

    public function isActive(): bool
    {
        return $this->status === BlogContentStatus::Active;
    }

    protected static function newFactory(): BlogPostFactory
    {
        return BlogPostFactory::new();
    }
}
