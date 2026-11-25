<?php

namespace App\Models;

use App\Enums\WorkOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $wo_number
 * @property int $customer_id
 * @property int|null $assigned_technician_id
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property WorkOrderStatus $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer $customer
 * @property-read User|null $assignedTechnician
 * @property-read User|null $creator
 * @property-read InstallationReport|null $latestInstallationReport
 */
class WorkOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'wo_number',
        'customer_id',
        'assigned_technician_id',
        'team_technician_ids',
        'scheduled_at',
        'started_at',
        'completed_at',
        'status',
        'notes',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkOrderStatus::class,
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'team_technician_ids' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function installationReports(): HasMany
    {
        return $this->hasMany(InstallationReport::class);
    }

    public function latestInstallationReport(): HasOne
    {
        return $this->hasOne(InstallationReport::class)->latestOfMany();
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function scopePendingSchedule(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::PendingSchedule);
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::Scheduled);
    }

    public function scopeInProgress(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::InProgress);
    }

    public function scopeWaitingVerification(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::WaitingVerification);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::Completed);
    }

    protected $appends = ['team_technicians'];

    public function scopeForTechnician(Builder $query, int $technicianId): Builder
    {
        return $query->where(function (Builder $q) use ($technicianId) {
            $q->where('assigned_technician_id', $technicianId)
                ->orWhereJsonContains('team_technician_ids', $technicianId);
        });
    }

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

    /**
     * Generate unique reference number: WO-YYYYMMDD-XXXX
     */
    public static function generateWoNumber(): string
    {
        $prefix = 'WO-' . now()->format('Ymd') . '-';
        $latest = static::query()
            ->where('wo_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('wo_number');

        $sequence = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $matches)) {
            $sequence = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
