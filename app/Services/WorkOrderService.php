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
use App\Support\ActivityLogger;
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

            $wo = WorkOrder::query()->create([
                'wo_number' => WorkOrder::generateWoNumber(),
                'customer_id' => $customer->id,
                'status' => WorkOrderStatus::PendingSchedule,
                'notes' => $notes ?: "Instalasi pelanggan baru: {$customer->nama_pelanggan} ({$customer->tipe_pelanggan->value})",
                'created_by' => $creator?->id,
            ]);

            ActivityLogger::log(
                'CREATE',
                'work_order',
                "Menerbitkan Work Order baru {$wo->wo_number} untuk pelanggan {$customer->nama_pelanggan}",
                $wo,
                $wo->wo_number,
                ['customer' => $customer->nama_pelanggan, 'tipe' => $customer->tipe_pelanggan->value],
                $creator,
            );

            return $wo;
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

        return DB::transaction(function () use ($wo, $technicianId, $scheduledAt, $notes, $scheduler): WorkOrder {
            $wo->update([
                'assigned_technician_id' => $technicianId,
                'scheduled_at' => $scheduledAt,
                'status' => WorkOrderStatus::Scheduled,
                'notes' => $notes ?: $wo->notes,
            ]);

            $tech = User::find($technicianId);
            ActivityLogger::log(
                'SCHEDULE',
                'work_order',
                "Menjadwalkan Work Order {$wo->wo_number} pada {$scheduledAt} (Teknisi: " . ($tech?->name ?? "-") . ")",
                $wo,
                $wo->wo_number,
                ['technician' => $tech?->name, 'scheduled_at' => $scheduledAt],
                $scheduler,
            );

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

        ActivityLogger::log(
            'START',
            'work_order',
            "Teknisi memulai pelaksanaan instalasi Work Order {$wo->wo_number}",
            $wo,
            $wo->wo_number,
            null,
            $technician,
        );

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
                'network_details' => $data['network_details'] ?? [],
                'verification_status' => InstallationReportStatus::Pending,
            ]);

            $wo->update([
                'status' => WorkOrderStatus::WaitingVerification,
            ]);

            ActivityLogger::log(
                'SUBMIT_REPORT',
                'work_order',
                "Teknisi mengirim form laporan instalasi {$wo->wo_number} (menunggu verifikasi SPV/Manager)",
                $report,
                $wo->wo_number,
                ['technical_summary' => $data['technical_summary'] ?? null],
                $technician,
            );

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

                    // Mengikat parameter perangkat & jaringan terpasang dari teknisi ke customer
                    if (is_array($report->network_details) && count($report->network_details) > 0) {
                        $networkUpdate = array_filter([
                            'bts_bsc_id' => $report->network_details['bts_bsc_id'] ?? null,
                            'jenis_router' => $report->network_details['jenis_router'] ?? null,
                            'onu_ont' => $report->network_details['onu_ont'] ?? null,
                            'odp' => $report->network_details['odp'] ?? null,
                            'pon_port' => $report->network_details['pon_port'] ?? null,
                            'radio_station' => $report->network_details['radio_station'] ?? null,
                            'ap_sektor' => $report->network_details['ap_sektor'] ?? null,
                            'jumlah_ap' => filled($report->network_details['jumlah_ap'] ?? null) ? (int) $report->network_details['jumlah_ap'] : null,
                            'merk_ap' => $report->network_details['merk_ap'] ?? null,
                            'tipe_ap' => $report->network_details['tipe_ap'] ?? null,
                        ], fn ($val): bool => !is_null($val) && $val !== '');

                        if (count($networkUpdate) > 0) {
                            $wo->customer->update($networkUpdate);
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

                ActivityLogger::log(
                    'APPROVE',
                    'work_order',
                    "Menyetujui verifikasi instalasi {$wo->wo_number} & mengaktifkan status pelanggan {$wo->customer->name}",
                    $wo,
                    $wo->wo_number,
                    ['notes' => $notes, 'customer_id' => $wo->customer_id],
                    $verifier,
                );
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

                ActivityLogger::log(
                    'REJECT',
                    'work_order',
                    "Menolak / meminta revisi hasil instalasi {$wo->wo_number}: {$notes}",
                    $wo,
                    $wo->wo_number,
                    ['notes' => $notes],
                    $verifier,
                );
            }

            return $wo->fresh(['customer', 'assignedTechnician', 'installationReports.submitter', 'installationReports.verifier']);
        });
    }
}
