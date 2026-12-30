<?php

namespace App\Services;

use App\Enums\CustomerStatus;
use App\Enums\InstallationReportStatus;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\InstallationReport;
use App\Models\Item;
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
    public function createForCustomer(Customer $customer, ?string $notes, ?User $creator, WorkOrderType $type = WorkOrderType::Instalasi): WorkOrder
    {
        return DB::transaction(function () use ($customer, $notes, $creator, $type): WorkOrder {
            // Cegah duplikasi work order aktif untuk pelanggan dan tipe yang sama
            $existingWo = WorkOrder::query()
                ->where('customer_id', $customer->id)
                ->where('type', $type)
                ->whereNotIn('status', [WorkOrderStatus::Completed, WorkOrderStatus::Cancelled])
                ->latest('id')
                ->first();

            if ($existingWo) {
                if ($notes && $existingWo->status === WorkOrderStatus::PendingSchedule) {
                    $existingWo->update(['notes' => $notes]);
                }

                return $existingWo;
            }

            if ($type === WorkOrderType::Dismantle) {
                $customer->update(['status' => CustomerStatus::PendingDismantle]);
                $defaultNotes = "Dismantle / Berhenti berlangganan: {$customer->nama_pelanggan}";
            } elseif ($type === WorkOrderType::RequestVisit) {
                // Request Visit (visit berbayar) tidak mengubah status pelanggan eksisting
                $defaultNotes = "Request Visit (Visit Berbayar): {$customer->nama_pelanggan}";
            } else {
                // Pastikan status pelanggan diset ke Pending Instalasi jika belum aktif
                if ($customer->status !== CustomerStatus::Aktif) {
                    $customer->update(['status' => CustomerStatus::PendingInstalasi]);
                }
                $defaultNotes = "Instalasi pelanggan baru: {$customer->nama_pelanggan} (" . ($customer->tipe_pelanggan?->value ?? (string) $customer->tipe_pelanggan) . ")";
            }

            $wo = WorkOrder::query()->create([
                'wo_number' => WorkOrder::generateWoNumber(),
                'type' => $type,
                'customer_id' => $customer->id,
                'status' => WorkOrderStatus::PendingSchedule,
                'notes' => $notes ?: $defaultNotes,
                'created_by' => $creator?->id,
            ]);

            ActivityLogger::log(
                'CREATE',
                'work_order',
                "Menerbitkan Work Order baru {$wo->wo_number} ({$type->label()}) untuk pelanggan {$customer->nama_pelanggan}",
                $wo,
                $wo->wo_number,
                ['customer' => $customer->nama_pelanggan, 'type' => $type->value],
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
        ?array $teamTechnicianIds = null,
    ): WorkOrder {
        abort_unless(
            $scheduler->canSchedule(),
            403,
            'Hanya SPV, Manager, atau Coordinator Technical Support yang memiliki wewenang untuk mengatur jadwal instalasi.',
        );

        $scheduler->assertCanAssignTechnicians($technicianId, $teamTechnicianIds ?? []);

        return DB::transaction(function () use ($wo, $technicianId, $scheduledAt, $notes, $scheduler, $teamTechnicianIds): WorkOrder {
            // Filter team technician ids to ensure they don't duplicate lead technician
            $filteredTeam = !empty($teamTechnicianIds)
                ? array_values(array_filter(array_map('intval', $teamTechnicianIds), fn ($id) => $id !== $technicianId && $id > 0))
                : null;

            $wo->update([
                'assigned_technician_id' => $technicianId,
                'team_technician_ids' => $filteredTeam,
                'scheduled_at' => $scheduledAt,
                'status' => WorkOrderStatus::Scheduled,
                'notes' => $notes ?: $wo->notes,
            ]);

            $tech = User::find($technicianId);
            $teamNames = !empty($filteredTeam)
                ? User::query()->whereIn('id', $filteredTeam)->pluck('name')->implode(', ')
                : null;
            $techDesc = $tech?->name ?? '-';
            if ($teamNames) {
                $techDesc .= " (Tim: {$teamNames})";
            }

            ActivityLogger::log(
                'SCHEDULE',
                'work_order',
                "Menjadwalkan Work Order {$wo->wo_number} pada {$scheduledAt} (Teknisi: {$techDesc})",
                $wo,
                $wo->wo_number,
                [
                    'technician' => $tech?->name,
                    'team' => $teamNames,
                    'scheduled_at' => $scheduledAt,
                ],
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
            $isAssigned = $wo->assigned_technician_id === $technician->id
                || in_array($technician->id, $wo->team_technician_ids ?? []);
            abort_unless(
                $isAssigned,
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
     * Menunda pekerjaan WO untuk dilanjutkan besok (jika tidak selesai hari ini) oleh teknisi.
     */
    public function postponeToTomorrow(
        WorkOrder $wo,
        string $reason,
        string $continuationScheduledAt,
        ?string $notes,
        User $user,
    ): WorkOrder {
        if ($user->isTeknisi()) {
            $isAssigned = $wo->assigned_technician_id === $user->id
                || in_array($user->id, $wo->team_technician_ids ?? []);
            abort_unless(
                $isAssigned,
                403,
                'Anda hanya dapat menunda Work Order yang ditugaskan kepada Anda.',
            );
        }

        abort_unless(
            in_array($wo->status, [WorkOrderStatus::InProgress, WorkOrderStatus::Scheduled]),
            422,
            'Penundaan lanjutan besok hanya dapat dilakukan pada Work Order yang sedang berjalan atau terjadwal.',
        );

        $mergedNotes = $notes
            ? ($wo->notes ? $wo->notes . "\n[Lanjut Besok]: " . $notes : "[Lanjut Besok]: " . $notes)
            : $wo->notes;

        $wo->update([
            'status' => WorkOrderStatus::PendingContinuation,
            'continuation_reason' => $reason,
            'continuation_scheduled_at' => $continuationScheduledAt,
            'continuation_acknowledged_by' => null,
            'continuation_acknowledged_at' => null,
            'scheduled_at' => $continuationScheduledAt,
            'notes' => $mergedNotes,
        ]);

        ActivityLogger::log(
            'POSTPONE_TO_TOMORROW',
            'work_order',
            "Teknisi menunda instalasi Work Order {$wo->wo_number} untuk dilanjutkan pada {$continuationScheduledAt}. Alasan: {$reason}",
            $wo,
            $wo->wo_number,
            [
                'reason' => $reason,
                'continuation_scheduled_at' => $continuationScheduledAt,
                'technician' => $user->name,
            ],
            $user,
        );

        return $wo->fresh(['customer', 'assignedTechnician', 'continuationAcknowledgedBy']);
    }

    /**
     * Konfirmasi / pengakuan kelanjutan pekerjaan oleh SPV / Manager.
     */
    public function acknowledgeContinuation(
        WorkOrder $wo,
        ?string $notes,
        User $managerOrSpv,
    ): WorkOrder {
        abort_unless(
            $managerOrSpv->canSchedule(),
            403,
            'Hanya SPV, Manager, atau Coordinator Technical Support yang berwenang mengkonfirmasi kelanjutan pekerjaan.',
        );

        abort_unless(
            $wo->status === WorkOrderStatus::PendingContinuation,
            422,
            'Work Order tidak dalam status menunggu kelanjutan.',
        );

        $mergedNotes = $notes
            ? ($wo->notes ? $wo->notes . "\n[SPV Catatan Lanjutan]: " . $notes : "[SPV Catatan Lanjutan]: " . $notes)
            : $wo->notes;

        $wo->update([
            'continuation_acknowledged_by' => $managerOrSpv->id,
            'continuation_acknowledged_at' => now(),
            'notes' => $mergedNotes,
        ]);

        ActivityLogger::log(
            'ACKNOWLEDGE_CONTINUATION',
            'work_order',
            "SPV/Manager {$managerOrSpv->name} mengkonfirmasi & mengetahui kelanjutan Work Order {$wo->wo_number} pada {$wo->continuation_scheduled_at}",
            $wo,
            $wo->wo_number,
            [
                'acknowledged_by' => $managerOrSpv->name,
                'continuation_scheduled_at' => $wo->continuation_scheduled_at?->format('Y-m-d H:i:s'),
                'notes' => $notes,
            ],
            $managerOrSpv,
        );

        return $wo->fresh(['customer', 'assignedTechnician', 'continuationAcknowledgedBy']);
    }

    /**
     * Teknisi melanjutkan kembali pelaksanaan pekerjaan di esok harinya.
     */
    public function resumeWork(WorkOrder $wo, User $technician): WorkOrder
    {
        if ($technician->isTeknisi()) {
            $isAssigned = $wo->assigned_technician_id === $technician->id
                || in_array($technician->id, $wo->team_technician_ids ?? []);
            abort_unless(
                $isAssigned,
                403,
                'Anda hanya dapat melanjutkan Work Order yang ditugaskan kepada Anda.',
            );
        }

        abort_unless(
            $wo->status === WorkOrderStatus::PendingContinuation,
            422,
            'Hanya Work Order dengan status Lanjut Besok yang dapat dilanjutkan kembali.',
        );

        $wo->update([
            'status' => WorkOrderStatus::InProgress,
        ]);

        ActivityLogger::log(
            'RESUME_WORK',
            'work_order',
            "Teknisi melanjutkan kembali pelaksanaan instalasi Work Order {$wo->wo_number}",
            $wo,
            $wo->wo_number,
            [
                'technician' => $technician->name,
            ],
            $technician,
        );

        return $wo->fresh(['customer', 'assignedTechnician', 'continuationAcknowledgedBy']);
    }

    /**
     * Teknisi mengirim Form Penyelesaian Instalasi (FR-04).
     *
     * @param array<string, mixed> $data
     */
    public function submitInstallationReport(WorkOrder $wo, array $data, User $technician): InstallationReport
    {
        if ($technician->isTeknisi()) {
            $isAssigned = $wo->assigned_technician_id === $technician->id
                || in_array($technician->id, $wo->team_technician_ids ?? []);
            abort_unless(
                $isAssigned,
                403,
                'Anda hanya dapat mengisi formulir untuk Work Order yang ditugaskan kepada Anda.',
            );
        }

        abort_unless(
            in_array($wo->status, [WorkOrderStatus::InProgress, WorkOrderStatus::RevisionNeeded], true),
            422,
            'Pekerjaan harus dimulai terlebih dahulu (Mulai Eksekusi) sebelum mengirim laporan penyelesaian.',
        );

        if ($wo->is_dismantle) {
            abort_unless(
                $wo->hasIncomingStock(),
                422,
                'Work Order Dismantle belum memiliki proses barang masuk. Silakan lakukan proses penerimaan barang retur/dismantle ke gudang terlebih dahulu.',
            );
        } elseif (! $wo->is_request_visit) {
            abort_unless(
                $wo->hasOutgoingStock(),
                422,
                'Work Order belum memiliki proses barang keluar. Silakan lakukan proses pengeluaran barang dari gudang terlebih dahulu.',
            );
        }

        // Untuk Laporan Penyelesaian Dismantle & Request Visit: data bts, odp, pon, dll isi otomatis sesuai data pelanggan jika kosong
        $networkDetails = $data['network_details'] ?? [];
        if (($wo->is_dismantle || $wo->is_request_visit) && $wo->customer) {
            $cust = $wo->customer;
            if (empty($networkDetails['bts_bsc_id']) && !empty($cust->bts_bsc_id)) {
                $networkDetails['bts_bsc_id'] = $cust->bts_bsc_id;
            }
            if (empty($networkDetails['odp']) && !empty($cust->odp)) {
                $networkDetails['odp'] = $cust->odp;
            }
            if (empty($networkDetails['pon_port']) && !empty($cust->pon_port)) {
                $networkDetails['pon_port'] = $cust->pon_port;
            }
            if (empty($networkDetails['radio_station']) && !empty($cust->radio_station)) {
                $networkDetails['radio_station'] = $cust->radio_station;
            }
            if (empty($networkDetails['ap_sektor']) && !empty($cust->ap_sektor)) {
                $networkDetails['ap_sektor'] = $cust->ap_sektor;
            }
            if (empty($networkDetails['jenis_router']) && !empty($cust->jenis_router)) {
                $networkDetails['jenis_router'] = $cust->jenis_router;
            }
            if (empty($networkDetails['onu_ont']) && !empty($cust->onu_ont)) {
                $networkDetails['onu_ont'] = $cust->onu_ont;
            }
        }

        return DB::transaction(function () use ($wo, $data, $networkDetails, $technician): InstallationReport {
            $report = InstallationReport::query()->create([
                'work_order_id' => $wo->id,
                'submitted_by' => $technician->id,
                'submitted_at' => now(),
                'actual_finished_at' => $data['actual_finished_at'] ?? now(),
                'technical_summary' => $data['technical_summary'] ?? null,
                'attachments' => $data['attachments'] ?? [],
                'materials' => $data['materials'] ?? [],
                'network_details' => $networkDetails,
                'docx_path' => $data['docx_path'] ?? null,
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
            $verifier->canApprove() || $verifier->canSchedule(),
            403,
            'Hanya Coordinator TS, SPV, atau Manager yang memiliki wewenang verifikasi Work Order.',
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

                    if (! $wo->is_dismantle) {
                        // Mengikat Serial Number yang terpasang ke customer dan mendaftarkan perangkat aktif/pasif pelanggan
                        if (is_array($report->materials)) {
                            foreach ($report->materials as $material) {
                                $item = !empty($material['item_id']) ? Item::find($material['item_id']) : null;
                                $serials = $material['serial_numbers'] ?? [];
                                $qty = (float) ($material['quantity'] ?? 1);
                                $itemName = $material['item_name'] ?? ($item?->name ?? 'Material');
                                $isSerial = ($item && $item->isSerial()) || (is_array($serials) && count($serials) > 0);

                                if ($isSerial && is_array($serials) && count($serials) > 0) {
                                    SerialNumber::query()
                                        ->whereIn('serial_number', $serials)
                                        ->update([
                                            'customer_id' => $wo->customer_id,
                                            'status' => 'issued',
                                            'issued_at' => now(),
                                        ]);

                                    foreach ($serials as $sn) {
                                        CustomerDevice::query()->updateOrCreate(
                                            [
                                                'customer_id' => $wo->customer_id,
                                                'serial_number' => $sn,
                                            ],
                                            [
                                                'category' => 'aktif',
                                                'jenis_perangkat' => $itemName,
                                                'merk' => $item?->name ?? $itemName,
                                                'tipe_model' => $item?->sku ?? null,
                                                'jumlah' => 1,
                                                'satuan' => 'Unit',
                                                'tahun_pasang' => (int) date('Y'),
                                                'tanggal_pasang' => $report->actual_finished_at ?? now(),
                                                'kondisi' => 'Baik',
                                                'status' => 'Terpasang',
                                                'keterangan' => "Pemasangan instalasi via WO {$wo->wo_number}",
                                            ]
                                        );
                                    }
                                } else {
                                    // Material pasif (Drop Core FO, Patch Cord, Roset, UTP, etc.)
                                    CustomerDevice::query()->create([
                                        'customer_id' => $wo->customer_id,
                                        'category' => 'pasif',
                                        'jenis_perangkat' => $itemName,
                                        'tipe_model' => $item?->sku ?? null,
                                        'spesifikasi' => $item?->unit ?? null,
                                        'jumlah' => $qty > 0 ? $qty : 1,
                                        'satuan' => $item?->unit ?? 'Pcs',
                                        'tahun_pasang' => (int) date('Y'),
                                        'tanggal_pasang' => $report->actual_finished_at ?? now(),
                                        'kondisi' => 'Baik',
                                        'status' => 'Terpasang',
                                        'keterangan' => "Material terpasang via WO {$wo->wo_number}",
                                    ]);
                                }
                            }
                        }

                        // Mengikat parameter perangkat & jaringan terpasang dari teknisi ke customer
                        if (is_array($report->network_details) && count($report->network_details) > 0) {
                            $isFo = strtoupper((string) ($wo->customer->lastmile ?? '')) === 'FO';
                            $isWireless = strtoupper((string) ($wo->customer->lastmile ?? '')) === 'WIRELESS';

                            $networkUpdate = [
                                'bts_bsc_id' => $report->network_details['bts_bsc_id'] ?? null,
                                'jenis_router' => $report->network_details['jenis_router'] ?? null,
                            ];

                            if ($isFo) {
                                $networkUpdate['onu_ont'] = $report->network_details['onu_ont'] ?? null;
                                $networkUpdate['odp'] = $report->network_details['odp'] ?? null;
                                $networkUpdate['pon_port'] = $report->network_details['pon_port'] ?? null;
                                $networkUpdate['radio_station'] = null;
                                $networkUpdate['ap_sektor'] = null;
                            } elseif ($isWireless) {
                                $networkUpdate['radio_station'] = $report->network_details['radio_station'] ?? null;
                                $networkUpdate['ap_sektor'] = $report->network_details['ap_sektor'] ?? null;
                                $networkUpdate['onu_ont'] = null;
                                $networkUpdate['odp'] = null;
                                $networkUpdate['pon_port'] = null;
                            } else {
                                $networkUpdate['onu_ont'] = $report->network_details['onu_ont'] ?? null;
                                $networkUpdate['odp'] = $report->network_details['odp'] ?? null;
                                $networkUpdate['pon_port'] = $report->network_details['pon_port'] ?? null;
                                $networkUpdate['radio_station'] = $report->network_details['radio_station'] ?? null;
                                $networkUpdate['ap_sektor'] = $report->network_details['ap_sektor'] ?? null;
                            }

                            $wo->customer->update($networkUpdate);

                            // Helper untuk memeriksa apakah perangkat aktif sejenis sudah terdaftar untuk pelanggan ini
                            $hasActiveDevice = function (string $keyword, ?string $model) use ($wo) {
                                return CustomerDevice::query()
                                    ->where('customer_id', $wo->customer_id)
                                    ->where('category', 'aktif')
                                    ->where(function ($q) use ($keyword, $model) {
                                        $q->where('jenis_perangkat', 'like', "%{$keyword}%")
                                          ->orWhere('tipe_model', 'like', "%{$keyword}%");
                                        if (!empty($model)) {
                                            $q->orWhere('jenis_perangkat', $model)
                                              ->orWhere('merk', $model)
                                              ->orWhere('tipe_model', $model);
                                        }
                                    })
                                    ->exists();
                            };

                            // Catat ONT/ONU aktif jika ada (FO)
                            if (!empty($networkUpdate['onu_ont']) && !$hasActiveDevice('ONT', $networkUpdate['onu_ont']) && !$hasActiveDevice('ONU', $networkUpdate['onu_ont'])) {
                                CustomerDevice::query()->firstOrCreate(
                                    [
                                        'customer_id' => $wo->customer_id,
                                        'jenis_perangkat' => 'ONT/ONU',
                                        'tipe_model' => $networkUpdate['onu_ont'],
                                    ],
                                    [
                                        'category' => 'aktif',
                                        'merk' => 'ZTE / Huawei',
                                        'jumlah' => 1,
                                        'satuan' => 'Unit',
                                        'tahun_pasang' => (int) date('Y'),
                                        'tanggal_pasang' => $report->actual_finished_at ?? now(),
                                        'kondisi' => 'Baik',
                                        'status' => 'Terpasang',
                                        'keterangan' => 'Terpasang di lokasi pelanggan (PON: ' . ($report->network_details['pon_port'] ?? '-') . ', ODP: ' . ($report->network_details['odp'] ?? '-') . ')',
                                    ]
                                );
                            }

                            // Catat Radio Station aktif jika ada (Wireless)
                            if (!empty($networkUpdate['radio_station']) && !$hasActiveDevice('Radio', $networkUpdate['radio_station'])) {
                                CustomerDevice::query()->firstOrCreate(
                                    [
                                        'customer_id' => $wo->customer_id,
                                        'jenis_perangkat' => 'Radio Station',
                                        'tipe_model' => $networkUpdate['radio_station'],
                                    ],
                                    [
                                        'category' => 'aktif',
                                        'merk' => 'Ubiquiti / Mikrotik',
                                        'jumlah' => 1,
                                        'satuan' => 'Unit',
                                        'tahun_pasang' => (int) date('Y'),
                                        'tanggal_pasang' => $report->actual_finished_at ?? now(),
                                        'kondisi' => 'Baik',
                                        'status' => 'Terpasang',
                                        'keterangan' => 'Wireless Radio CPE (Sektor: ' . ($report->network_details['ap_sektor'] ?? '-') . ')',
                                    ]
                                );
                            }

                            // Catat Router aktif jika ada
                            if (!empty($networkUpdate['jenis_router']) && !$hasActiveDevice('Router', $networkUpdate['jenis_router'])) {
                                CustomerDevice::query()->firstOrCreate(
                                    [
                                        'customer_id' => $wo->customer_id,
                                        'jenis_perangkat' => 'Router',
                                        'tipe_model' => $networkUpdate['jenis_router'],
                                    ],
                                    [
                                        'category' => 'aktif',
                                        'merk' => 'Mikrotik',
                                        'jumlah' => 1,
                                        'satuan' => 'Unit',
                                        'tahun_pasang' => (int) date('Y'),
                                        'tanggal_pasang' => $report->actual_finished_at ?? now(),
                                        'kondisi' => 'Baik',
                                        'status' => 'Terpasang',
                                        'keterangan' => 'Router Gateway / Main Link',
                                    ]
                                );
                            }

                            // Bersihkan duplikat perangkat aktif tanpa serial number jika sudah ada perangkat aktif ber-serial number riil
                            $serializedActiveDevices = CustomerDevice::query()
                                ->where('customer_id', $wo->customer_id)
                                ->where('category', 'aktif')
                                ->whereNotNull('serial_number')
                                ->where('serial_number', '!=', '-')
                                ->where('serial_number', '!=', '')
                                ->get();

                            if ($serializedActiveDevices->isNotEmpty()) {
                                CustomerDevice::query()
                                    ->where('customer_id', $wo->customer_id)
                                    ->where('category', 'aktif')
                                    ->where(function ($q) {
                                        $q->whereNull('serial_number')
                                          ->orWhere('serial_number', '-')
                                          ->orWhere('serial_number', '');
                                    })
                                    ->delete();
                            }
                        }
                    }
                }

                $wo->update([
                    'status' => WorkOrderStatus::Completed,
                    'completed_at' => now(),
                ]);

                if ($wo->is_dismantle) {
                    $customerName = $wo->customer?->nama_pelanggan;

                    // Status pelanggan berubah menjadi Non Aktif karena berhenti berlangganan / dismantle
                    $wo->customer?->update([
                        'status' => CustomerStatus::NonAktif,
                    ]);

                    // Update status perangkat pelanggan menjadi Dismantle
                    CustomerDevice::query()
                        ->where('customer_id', $wo->customer_id)
                        ->update(['status' => 'Dismantle']);

                    // Lepas serial number dari customer
                    SerialNumber::query()
                        ->where('customer_id', $wo->customer_id)
                        ->update([
                            'customer_id' => null,
                            'status' => 'available',
                        ]);

                    // Otomatis hapus pelanggan dari data pelanggan setelah proses dismantle selesai
                    $wo->customer?->delete();

                    ActivityLogger::log(
                        'APPROVE',
                        'work_order',
                        "Menyetujui verifikasi dismantle {$wo->wo_number} & menghapus pelanggan {$customerName} dari master data pelanggan aktif",
                        $wo,
                        $wo->wo_number,
                        ['notes' => $notes, 'customer_id' => $wo->customer_id, 'type' => 'DISMANTLE'],
                        $verifier,
                    );
                } elseif ($wo->is_request_visit) {
                    ActivityLogger::log(
                        'APPROVE',
                        'work_order',
                        "Menyetujui verifikasi Request Visit {$wo->wo_number} untuk pelanggan {$wo->customer?->nama_pelanggan}",
                        $wo,
                        $wo->wo_number,
                        ['notes' => $notes, 'customer_id' => $wo->customer_id, 'type' => 'REQUEST_VISIT'],
                        $verifier,
                    );
                } else {
                    // Status pelanggan berubah menjadi Aktif
                    $wo->customer->update([
                        'status' => CustomerStatus::Aktif,
                    ]);

                    ActivityLogger::log(
                        'APPROVE',
                        'work_order',
                        "Menyetujui verifikasi instalasi {$wo->wo_number} & mengaktifkan status pelanggan {$wo->customer->nama_pelanggan}",
                        $wo,
                        $wo->wo_number,
                        ['notes' => $notes, 'customer_id' => $wo->customer_id, 'type' => 'INSTALASI'],
                        $verifier,
                    );
                }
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
