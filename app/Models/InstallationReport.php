<?php

namespace App\Models;

use App\Enums\InstallationReportStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $work_order_id
 * @property int $submitted_by
 * @property Carbon $submitted_at
 * @property Carbon|null $actual_finished_at
 * @property string|null $technical_summary
 * @property array<string>|null $attachments
 * @property array<mixed>|null $materials
 * @property InstallationReportStatus $verification_status
 * @property string|null $verification_notes
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read WorkOrder $workOrder
 * @property-read User $submitter
 * @property-read User|null $verifier
 */
class InstallationReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'work_order_id',
        'submitted_by',
        'submitted_at',
        'actual_finished_at',
        'technical_summary',
        'attachments',
        'materials',
        'network_details',
        'docx_path',
        'verification_status',
        'verification_notes',
        'verified_by',
        'verified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'actual_finished_at' => 'datetime',
            'verified_at' => 'datetime',
            'attachments' => 'array',
            'materials' => 'array',
            'network_details' => 'array',
            'verification_status' => InstallationReportStatus::class,
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
