<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Blog\Database\Factories\BlogReactionFactory;
use Studeo\Blog\Enums\BlogReactionType;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property string $user_id
 * @property string $reactable_type
 * @property int $reactable_id
 * @property string $scope
 * @property BlogReactionType $type
 * @property Carbon|null $created_at
 */
class BlogReaction extends Model
{
    /** @use HasFactory<BlogReactionFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'reactable_type',
        'reactable_id',
        'scope',
        'type',
        'created_at',
    ];

    public function getTable(): string
    {
        return Tables::name('reactions');
    }

    protected function casts(): array
    {
        return [
            'reactable_id' => 'integer',
            'type' => BlogReactionType::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $reaction): void {
            $reaction->scope = $reaction->scope ?? $reaction->type->scope();
            $reaction->created_at = $reaction->created_at ?? now();
        });
    }

    protected static function newFactory(): BlogReactionFactory
    {
        return BlogReactionFactory::new();
    }
}
