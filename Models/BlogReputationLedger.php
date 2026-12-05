<?php

declare(strict_types=1);

namespace Studeo\Blog\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Studeo\Blog\Database\Factories\BlogReputationLedgerFactory;
use Studeo\Blog\Support\Tables;

/**
 * @property int $id
 * @property string $user_id
 * @property string|null $actor_id
 * @property int $points
 * @property string $action
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property Carbon|null $created_at
 * @property int $total_points
 * @property int $activity_count
 */
class BlogReputationLedger extends Model
{
    /** @use HasFactory<BlogReputationLedgerFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'actor_id',
        'points',
        'action',
        'reference_type',
        'reference_id',
        'created_at',
    ];

    public function getTable(): string
    {
        return Tables::name('reputation_ledgers');
    }

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'reference_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $ledger): void {
            $ledger->created_at = $ledger->created_at ?? now();
        });
    }

    /**
     * @param  Builder<BlogReputationLedger>  $query
     * @return Builder<BlogReputationLedger>
     */
    public function scopeUser(Builder $query, string $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    protected static function newFactory(): BlogReputationLedgerFactory
    {
        return BlogReputationLedgerFactory::new();
    }
}
