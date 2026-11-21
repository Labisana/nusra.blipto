<?php

namespace App\Services;

use App\Enums\CustomerStatus;
use App\Enums\InstallationReportStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Customer;
use App\Models\InstallationReport;
use App\Models\SerialNumber;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;

class WorkOrderService
{
    /**
     * Memicu pembuatan WO otomatis saat pelanggan baru ditambahkan (FR-01).
     */
    public function createForCustomer(Customer $customer, ?string $notes, ?User $creator): WorkOrder
    {
        return DB::transaction(function () use ($customer, $notes, $creator): WorkOrder {
            // Pastikan status pelanggan diset ke Pending Instalasi jika belum aktif
            if ($customer->status !== CustomerStatus::Aktif) {
                $customer->update(['status' => CustomerStatus::PendingInstalasi]);
            }

            return WorkOrder::query()->create([
                'wo_number' => WorkOrder::generateWoNumber(),
                'customer_id' => $customer->id,
                'status' => WorkOrderStatus::PendingSchedule,
                'notes' => $notes ?: "Instalasi pelanggan baru: {$customer->nama_pelanggan} ({$customer->tipe_pelanggan->value})",
                'created_by' => $creator?->id,
            ]);
        });
    }

    /**
     * SPV / Manager mengatur jadwal dan menugaskan teknisi (FR-02).
     */
    public function schedule(
        WorkOrder $wo,
        int $technicianId,
        string $scheduledAt,
        ?string $notes,
        User $scheduler,
    ): WorkOrder {
        abort_unless(
            $scheduler->canManage(),
            403,
            'Hanya SPV atau Manager yang memiliki wewenang untuk mengatur jadwal instalasi.',
        );

        return DB::transaction(function () use ($wo, $technicianId, $scheduledAt, $notes): WorkOrder {
            $wo->update([
                'assigned_technician_id' => $technicianId,
                'scheduled_at' => $scheduledAt,
                'status' => WorkOrderStatus::Scheduled,
                'notes' => $notes ?: $wo->notes,
            ]);

            return $wo->fresh(['customer', 'assignedTechnician', 'creator']);
        });
    }

    /**
     * Teknisi mengubah status menjadi IN_PROGRESS saat mulai eksekusi di lapangan.
     */
    public function startWork(WorkOrder $wo, User $technician): WorkOrder
    {
        if ($technician->isTeknisi()) {
            abort_unless(
                $wo->assigned_technician_id === $technician->id,
                403,
                'Anda hanya dapat memulai Work Order yang ditugaskan kepada Anda.',
            );
        }

        $wo->update([
            'started_at' => $wo->started_at ?? now(),
            'status' => WorkOrderStatus::InProgress,
        ]);

        return $wo->fresh();
    }

    /**
     * Teknisi mengirim Form Penyelesaian Instalasi (FR-04).
     *
     * @param array<string, mixed> $data
     */
    public function submitInstallationReport(WorkOrder $wo, array $data, User $technician): InstallationReport
    {
        if ($technician->isTeknisi()) {
            abort_unless(
                $wo->assigned_technician_id === $technician->id,
                403,
                'Anda hanya dapat mengisi formulir untuk Work Order yang ditugaskan kepada Anda.',
            );
        }

        return DB::transaction(function () use ($wo, $data, $technician): InstallationReport {
            $report = InstallationReport::query()->create([
                'work_order_id' => $wo->id,
                'submitted_by' => $technician->id,
                'submitted_at' => now(),
                'actual_finished_at' => $data['actual_finished_at'] ?? now(),
                'technical_summary' => $data['technical_summary'] ?? null,
                'attachments' => $data['attachments'] ?? [],
                'materials' => $data['materials'] ?? [],
                'verification_status' => InstallationReportStatus::Pending,
            ]);

            $wo->update([
                'status' => WorkOrderStatus::WaitingVerification,
            ]);

            return $report;
        });
    }

    /**
     * Verifikasi Form & Penutupan Work Order oleh SPV / Manager (FR-05).
     */
    public function verifyReport(
        WorkOrder $wo,
        bool $approved,
        ?string $notes,
        User $verifier,
    ): WorkOrder {
        abort_unless(
            $verifier->canApprove(),
            403,
            'Hanya SPV atau Manager yang memiliki wewenang verifikasi penyelesaian instalasi.',
        );

        return DB::transaction(function () use ($wo, $approved, $notes, $verifier): WorkOrder {
            /** @var InstallationReport|null $report */
            $report = $wo->installationReports()
                ->where('verification_status', InstallationReportStatus::Pending)
                ->latest()
                ->first() ?? $wo->latestInstallationReport;

            if ($approved) {
                if ($report) {
                    $report->update([
                        'verification_status' => InstallationReportStatus::Approved,
                        'verification_notes' => $notes,
                        'verified_by' => $verifier->id,
                        'verified_at' => now(),
                    ]);

                    // Mengikat Serial Number yang terpasang ke customer
                    if (is_array($report->materials)) {
                        foreach ($report->materials as $material) {
                            $serials = $material['serial_numbers'] ?? [];
                            if (is_array($serials) && count($serials) > 0) {
                                SerialNumber::query()
                                    ->whereIn('serial_number', $serials)
                                    ->update([
                                        'customer_id' => $wo->customer_id,
                                        'status' => 'issued',
                                        'issued_at' => now(),
                                    ]);
                            }
                        }
                    }
                }

                $wo->update([
                    'status' => WorkOrderStatus::Completed,
                    'completed_at' => now(),
                ]);

                // Status pelanggan berubah menjadi Aktif
                $wo->customer->update([
                    'status' => CustomerStatus::Aktif,
                ]);
            } else {
                abort_if(
                    empty(trim((string) $notes)),
                    422,
                    'Catatan alasan penolakan / revisi wajib diisi.',
                );

                if ($report) {
                    $report->update([
                        'verification_status' => InstallationReportStatus::Rejected,
                        'verification_notes' => $notes,
                        'verified_by' => $verifier->id,
                        'verified_at' => now(),
                    ]);
                }

                $wo->update([
                    'status' => WorkOrderStatus::RevisionNeeded,
                    'notes' => $notes,
                ]);
            }

            return $wo->fresh(['customer', 'assignedTechnician', 'installationReports.submitter', 'installationReports.verifier']);
        });
    }
}
