<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Blog\Database\Factories\BlogUserSuspensionFactory;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property string $user_id
 * @property string $reason
 * @property Carbon|null $suspended_until
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BlogUserSuspension extends Model
{
    /** @use HasFactory<BlogUserSuspensionFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'reason',
        'suspended_until',
    ];

    public function getTable(): string
    {
        return Tables::name('user_suspensions');
    }

    protected function casts(): array
    {
        return [
            'suspended_until' => 'datetime',
        ];
    }

    /**
     * @param  Builder<BlogUserSuspension>  $query
     * @return Builder<BlogUserSuspension>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(function (Builder $sub): void {
            $sub->whereNull('suspended_until')
                ->orWhere('suspended_until', '>', now());
        });
    }

    public function isCurrentlySuspended(): bool
    {
        return $this->suspended_until === null || $this->suspended_until->isFuture();
    }

    protected static function newFactory(): BlogUserSuspensionFactory
    {
        return BlogUserSuspensionFactory::new();
    }
}
