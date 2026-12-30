<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Models\StockTransaction;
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
        'type',
        'customer_id',
        'assigned_technician_id',
        'team_technician_ids',
        'scheduled_at',
        'started_at',
        'completed_at',
        'status',
        'notes',
        'continuation_reason',
        'continuation_scheduled_at',
        'continuation_acknowledged_by',
        'continuation_acknowledged_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected $casts = [
        'type' => WorkOrderType::class,
        'status' => WorkOrderStatus::class,
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'continuation_scheduled_at' => 'datetime',
        'continuation_acknowledged_at' => 'datetime',
        'team_technician_ids' => 'array',
    ];

    protected $appends = [
        'team_technicians',
        'warehouse_outgoing_items',
        'has_outgoing_stock',
        'warehouse_incoming_items',
        'has_incoming_stock',
        'is_dismantle',
        'is_request_visit',
        'docx_url',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function continuationAcknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'continuation_acknowledged_by');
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

    public function isDismantle(): bool
    {
        return ($this->type === WorkOrderType::Dismantle) || ($this->type?->value ?? '') === 'DISMANTLE';
    }

    public function isRequestVisit(): bool
    {
        return ($this->type === WorkOrderType::RequestVisit) || ($this->type?->value ?? '') === 'REQUEST_VISIT';
    }

    public function isInstalasi(): bool
    {
        return ! $this->isDismantle() && ! $this->isRequestVisit();
    }

    public function getIsDismantleAttribute(): bool
    {
        return $this->isDismantle();
    }

    public function getIsRequestVisitAttribute(): bool
    {
        return $this->isRequestVisit();
    }

    public function getDocxUrlAttribute(): ?string
    {
        $path = $this->relationLoaded('latestInstallationReport')
            ? $this->latestInstallationReport?->docx_path
            : null;

        return filled($path) ? "/work-orders/{$this->id}/docx" : null;
    }

    public function scopeInstalasi(Builder $query): Builder
    {
        return $query->where('type', WorkOrderType::Instalasi);
    }

    public function scopeDismantle(Builder $query): Builder
    {
        return $query->where('type', WorkOrderType::Dismantle);
    }

    public function scopeRequestVisit(Builder $query): Builder
    {
        return $query->where('type', WorkOrderType::RequestVisit);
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

    public function scopePendingContinuation(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::PendingContinuation);
    }

    public function scopeWaitingVerification(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::WaitingVerification);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', WorkOrderStatus::Completed);
    }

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
     * Data perangkat & material yang dikeluarkan dari Gudang untuk WO ini atau pelanggan ini.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getWarehouseOutgoingItemsAttribute(): array
    {
        $woTransactions = $this->relationLoaded('stockTransactions')
            ? $this->stockTransactions
            : $this->stockTransactions()->with(['items.item', 'items.serialNumbers'])->get();

        $customerTransactions = collect();
        if ($this->customer_id) {
            $customerTransactions = StockTransaction::query()
                ->where('customer_id', $this->customer_id)
                ->where('direction', TransactionDirection::Out)
                ->with(['items.item', 'items.serialNumbers'])
                ->get();
        }

        $allTransactions = $woTransactions->concat($customerTransactions)->unique('id');

        $itemsList = [];
        foreach ($allTransactions as $tx) {
            if ($tx->direction !== TransactionDirection::Out && ($tx->direction->value ?? '') !== 'out') {
                continue;
            }

            foreach ($tx->items as $txItem) {
                $item = $txItem->item;
                if (! $item) {
                    continue;
                }

                $serials = $txItem->relationLoaded('serialNumbers') && $txItem->serialNumbers->isNotEmpty()
                    ? $txItem->serialNumbers->pluck('serial_number')->all()
                    : ($txItem->serials_json ?? []);

                $itemsList[] = [
                    'transaction_id' => $tx->id,
                    'reference' => $tx->reference,
                    'item_id' => $item->id,
                    'item_name' => $item->name,
                    'item_type' => $item->type->value ?? ($item->isSerial() ? 'serial' : 'non_serial'),
                    'quantity' => (float) $txItem->quantity,
                    'serial_numbers' => $serials,
                ];
            }
        }

        return $itemsList;
    }

    /**
     * Memeriksa apakah Work Order ini sudah memiliki proses pengeluaran barang dari Gudang.
     */
    public function hasOutgoingStock(): bool
    {
        return StockTransaction::query()
            ->where(function (Builder $query) {
                $query->where('work_order_id', $this->id);
                if ($this->customer_id) {
                    $query->orWhere('customer_id', $this->customer_id);
                }
            })
            ->where('direction', TransactionDirection::Out)
            ->exists();
    }

    public function getHasOutgoingStockAttribute(): bool
    {
        return $this->hasOutgoingStock();
    }

    /**
     * Data perangkat & material yang masuk ke Gudang (retur / dismantle) untuk WO ini atau pelanggan ini.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getWarehouseIncomingItemsAttribute(): array
    {
        $woTransactions = $this->relationLoaded('stockTransactions')
            ? $this->stockTransactions
            : $this->stockTransactions()->with(['items.item', 'items.serialNumbers'])->get();

        $customerTransactions = collect();
        if ($this->customer_id) {
            $customerTransactions = StockTransaction::query()
                ->where('customer_id', $this->customer_id)
                ->where('direction', TransactionDirection::In)
                ->with(['items.item', 'items.serialNumbers'])
                ->get();
        }

        $allTransactions = $woTransactions->concat($customerTransactions)->unique('id');

        $itemsList = [];
        foreach ($allTransactions as $tx) {
            if ($tx->direction !== TransactionDirection::In && ($tx->direction->value ?? '') !== 'in') {
                continue;
            }

            foreach ($tx->items as $txItem) {
                $item = $txItem->item;
                if (! $item) {
                    continue;
                }

                $serials = $txItem->relationLoaded('serialNumbers') && $txItem->serialNumbers->isNotEmpty()
                    ? $txItem->serialNumbers->pluck('serial_number')->all()
                    : ($txItem->serials_json ?? []);

                $itemsList[] = [
                    'transaction_id' => $tx->id,
                    'reference' => $tx->reference,
                    'item_id' => $item->id,
                    'item_name' => $item->name,
                    'item_type' => $item->type->value ?? ($item->isSerial() ? 'serial' : 'non_serial'),
                    'quantity' => (float) $txItem->quantity,
                    'serial_numbers' => $serials,
                ];
            }
        }

        return $itemsList;
    }

    /**
     * Memeriksa apakah Work Order ini sudah memiliki proses penerimaan barang ke Gudang (khusus Dismantle).
     */
    public function hasIncomingStock(): bool
    {
        return StockTransaction::query()
            ->where(function (Builder $query) {
                $query->where('work_order_id', $this->id);
                if ($this->customer_id) {
                    $query->orWhere('customer_id', $this->customer_id);
                }
            })
            ->where('direction', TransactionDirection::In)
            ->exists();
    }

    public function getHasIncomingStockAttribute(): bool
    {
        return $this->hasIncomingStock();
    }

    /**
     * Memeriksa apakah transaksi gudang yang diwajibkan (Barang Keluar untuk Instalasi, Barang Masuk untuk Dismantle) sudah terpenuhi.
     */
    public function hasRequiredStockProcess(): bool
    {
        if ($this->is_request_visit) {
            return true;
        }

        if ($this->is_dismantle) {
            return $this->hasIncomingStock();
        }

        return $this->hasOutgoingStock();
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
