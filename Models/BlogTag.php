<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Studeo\Blog\Database\Factories\BlogTagFactory;
use Studeo\Blog\Support\Slugs;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $posts_count
 * @property-read Collection<int, BlogPost> $posts
 */
class BlogTag extends Model
{
    /** @use HasFactory<BlogTagFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
    ];

    public function getTable(): string
    {
        return Tables::name('tags');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsToMany<BlogPost, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(BlogPost::class, Tables::name('post_tag'), 'tag_id', 'post_id');
    }

    public static function resolve(self|string $tag, bool $createIfMissing = true): ?self
    {
        if ($tag instanceof self) {
            return $tag;
        }

        if (trim($tag) === '') {
            return null;
        }

        $found = static::findByIdentifier($tag);

        return match (true) {
            $found !== null => $found,
            $createIfMissing => static::createFromIdentifier($tag),
            default => null,
        };
    }

    public static function findByIdentifier(string $identifier): ?self
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return null;
        }

        $slug = static::normalizeSlug($trimmed);

        if ($slug === '') {
            return static::query()->where('name', $trimmed)->first();
        }

        return static::query()
            ->where('slug', $slug)
            ->orWhere('name', $trimmed)
            ->first();
    }

    public static function createFromIdentifier(string $identifier): self
    {
        $name = trim($identifier);
        $slug = static::normalizeSlug($name);

        return static::query()->create([
            'slug' => $slug !== '' ? $slug : Slugs::fallback('tag'),
            'name' => $name,
        ]);
    }

    public static function normalizeSlug(string $identifier): string
    {
        return Str::slug($identifier);
    }

    protected static function newFactory(): BlogTagFactory
    {
        return BlogTagFactory::new();
    }
}
