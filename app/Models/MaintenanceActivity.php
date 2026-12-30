<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceActivity extends Model
{
    public const STATUS_SCHEDULED = 'SCHEDULED';

    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';

    public const STATUS_WAITING_VALIDATION = 'WAITING_VALIDATION';

    public const STATUS_COMPLETED = 'COMPLETED';

    protected $fillable = [
        'portego_ticket_id',
        'ticket_number',
        'subject',
        'customer_name',
        'sid',
        'customer_id',
        'scheduled_date',
        'assigned_technician_id',
        'team_technician_ids',
        'status',
        'notes',
        'result_summary',
        'report_data',
        'docx_path',
        'assigned_by',
        'completed_by',
        'started_at',
        'completed_at',
        'validated_by',
        'validated_at',
        'validation_notes',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'team_technician_ids' => 'array',
            'report_data' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public static function findCustomerBySid(?string $sid): ?Customer
    {
        $normalized = strtolower(trim((string) $sid));
        if ($normalized === '') {
            return null;
        }

        $exact = Customer::query()
            ->whereRaw('LOWER(TRIM(sid)) = ?', [$normalized])
            ->first();

        if ($exact) {
            return $exact;
        }

        return Customer::query()
            ->whereRaw('LOWER(TRIM(cid)) = ?', [$normalized])
            ->first();
    }

    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    /**
     * @return array<int, array{id: int, name: string, email: string}>
     */
    public function getTeamTechniciansAttribute(): array
    {
        $ids = array_values(array_filter(array_map('intval', $this->team_technician_ids ?? [])));
        if ($ids === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])
            ->all();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_IN_PROGRESS => 'Sedang Dikerjakan',
            self::STATUS_WAITING_VALIDATION => 'Menunggu Validasi',
            self::STATUS_COMPLETED => 'Selesai',
            default => 'Terjadwal',
        };
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_IN_PROGRESS => 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/20',
            self::STATUS_WAITING_VALIDATION => 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border border-purple-500/20',
            self::STATUS_COMPLETED => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20',
            default => 'bg-sky-500/15 text-sky-600 dark:text-sky-400 border border-sky-500/20',
        };
    }
}
