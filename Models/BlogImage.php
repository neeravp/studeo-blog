<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Blog\Database\Factories\BlogImageFactory;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property string $user_id
 * @property string $disk
 * @property string $directory
 * @property string $preset
 * @property int $width
 * @property int $height
 * @property string|null $imageable_type
 * @property int|null $imageable_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BlogImage extends Model
{
    /** @use HasFactory<BlogImageFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'disk',
        'directory',
        'preset',
        'width',
        'height',
        'imageable_type',
        'imageable_id',
    ];

    public function getTable(): string
    {
        return Tables::name('images');
    }

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'imageable_id' => 'integer',
        ];
    }

    /**
     * @param  Builder<BlogImage>  $query
     * @return Builder<BlogImage>
     */
    public function scopeUnattached(Builder $query): Builder
    {
        return $query->whereNull('imageable_id');
    }

    /**
     * @param  Builder<BlogImage>  $query
     * @return Builder<BlogImage>
     */
    public function scopeAttachedTo(Builder $query, string $type, int $id): Builder
    {
        return $query->where('imageable_type', $type)->where('imageable_id', $id);
    }

    protected static function newFactory(): BlogImageFactory
    {
        return BlogImageFactory::new();
    }
}
