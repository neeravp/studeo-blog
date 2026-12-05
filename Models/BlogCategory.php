<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Studeo\Blog\Database\Factories\BlogCategoryFactory;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property int $order
 * @property bool $is_pinned
 * @property bool $is_enabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $posts_count
 * @property-read Collection<int, BlogPost> $posts
 */
class BlogCategory extends Model
{
    /** @use HasFactory<BlogCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'order',
        'is_pinned',
        'is_enabled',
    ];

    public function getTable(): string
    {
        return Tables::name('categories');
    }

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'is_pinned' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return HasMany<BlogPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'category_id');
    }

    /**
     * @param  Builder<BlogCategory>  $query
     * @return Builder<BlogCategory>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_pinned')->orderBy('order')->orderBy('name');
    }

    /**
     * @param  Builder<BlogCategory>  $query
     * @return Builder<BlogCategory>
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    /**
     * @param  Builder<BlogCategory>  $query
     * @return Builder<BlogCategory>
     */
    public function scopePinned(Builder $query): Builder
    {
        return $query->where('is_pinned', true);
    }

    protected static function newFactory(): BlogCategoryFactory
    {
        return BlogCategoryFactory::new();
    }
}
