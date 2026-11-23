<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property string|null $user_role
 * @property string $action
 * @property string $module
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_ref
 * @property string $description
 * @property array<string, mixed>|null $properties
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
class ActivityLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'user_name',
        'user_role',
        'action',
        'module',
        'subject_type',
        'subject_id',
        'subject_ref',
        'description',
        'properties',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope filter pencarian teks
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when(filled($term), function (Builder $query) use ($term): void {
            $query->where(function (Builder $sub) use ($term): void {
                $sub->where('description', 'like', "%{$term}%")
                    ->orWhere('user_name', 'like', "%{$term}%")
                    ->orWhere('subject_ref', 'like', "%{$term}%")
                    ->orWhere('action', 'like', "%{$term}%");
            });
        });
    }

    /**
     * Scope filter berdasarkan modul
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeModule(Builder $query, ?string $module): Builder
    {
        return $query->when(filled($module), fn (Builder $q) => $q->where('module', $module));
    }

    /**
     * Scope filter berdasarkan aksi
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeAction(Builder $query, ?string $action): Builder
    {
        return $query->when(filled($action), fn (Builder $q) => $q->where('action', $action));
    }

    /**
     * Scope filter berdasarkan rentang tanggal
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when(filled($from), fn (Builder $q) => $q->whereDate('created_at', '>=', $from))
            ->when(filled($to), fn (Builder $q) => $q->whereDate('created_at', '<=', $to));
    }
}
