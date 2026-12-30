<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $fiber_optic_segment_id
 * @property string $period_month
 * @property int $visit_sequence
 * @property int $monthly_quota
 * @property int $target_week
 * @property Carbon|null $scheduled_date
 * @property int|null $assigned_technician_id
 * @property array<int, int>|null $team_technician_ids
 * @property string $status
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property string|null $notes
 * @property string|null $result_summary
 * @property array<string, mixed>|null $checklist_data
 * @property int|null $assigned_by
 * @property int|null $completed_by
 * @property-read FiberOpticSegment $segment
 * @property-read User|null $assignedTechnician
 * @property-read User|null $assigner
 * @property-read User|null $completer
 */
class InfraPreventiveSchedule extends Model
{
    public const STATUS_PENDING_SCHEDULE = 'PENDING_SCHEDULE';
    public const STATUS_SCHEDULED = 'SCHEDULED';
    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';
    public const STATUS_WAITING_VALIDATION = 'WAITING_VALIDATION';
    public const STATUS_COMPLETED = 'COMPLETED';

    protected $fillable = [
        'fiber_optic_segment_id',
        'period_month',
        'visit_sequence',
        'monthly_quota',
        'target_week',
        'scheduled_date',
        'assigned_technician_id',
        'team_technician_ids',
        'status',
        'started_at',
        'completed_at',
        'notes',
        'result_summary',
        'checklist_data',
        'docx_path',
        'assigned_by',
        'completed_by',
        'validated_by',
        'validated_at',
        'validation_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visit_sequence' => 'integer',
            'monthly_quota' => 'integer',
            'target_week' => 'integer',
            'scheduled_date' => 'date',
            'team_technician_ids' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'validated_at' => 'datetime',
            'checklist_data' => 'array',
        ];
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(FiberOpticSegment::class, 'fiber_optic_segment_id');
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

    public function scopeForPeriod(Builder $query, string $periodMonth): Builder
    {
        return $query->where('period_month', $periodMonth);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopeForTechnician(Builder $query, int $technicianId): Builder
    {
        return $query->where(function (Builder $q) use ($technicianId) {
            $q->where('assigned_technician_id', $technicianId)
                ->orWhereJsonContains('team_technician_ids', $technicianId);
        });
    }

    /**
     * @return array<int, array{id: int, name: string, email: string}>
     */
    public function getTeamTechniciansAttribute(): array
    {
        if (empty($this->team_technician_ids)) {
            return [];
        }

        return User::query()
            ->whereIn('id', $this->team_technician_ids)
            ->get(['id', 'name', 'email'])
            ->toArray();
    }

    public function getReferenceCodeAttribute(): string
    {
        $ym = str_replace('-', '', $this->period_month);

        return sprintf('INF-%s-S%03d-%02d', $ym, $this->fiber_optic_segment_id, $this->visit_sequence);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_SCHEDULE => 'Menunggu Jadwal SPV',
            self::STATUS_SCHEDULED => 'Terjadwal',
            self::STATUS_IN_PROGRESS => 'Sedang Dikerjakan',
            self::STATUS_WAITING_VALIDATION => 'Menunggu Validasi',
            self::STATUS_COMPLETED => 'Selesai',
            default => $this->status,
        };
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_SCHEDULE => 'bg-slate-500/15 text-slate-600 dark:text-slate-300 border border-slate-500/20',
            self::STATUS_SCHEDULED => 'bg-sky-500/15 text-sky-600 dark:text-sky-400 border border-sky-500/20',
            self::STATUS_IN_PROGRESS => 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/20',
            self::STATUS_WAITING_VALIDATION => 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border border-purple-500/20',
            self::STATUS_COMPLETED => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20',
            default => 'bg-muted text-muted-foreground',
        };
    }
}
