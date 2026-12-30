<?php

namespace App\Services;

use App\Enums\WorkOrderStatus;
use App\Models\ActivityLog;
use App\Models\BtsPreventiveSchedule;
use App\Models\CustomerVisitSchedule;
use App\Models\InfraPreventiveSchedule;
use App\Models\MaintenanceActivity;
use App\Models\User;
use App\Models\WorkOrder;

class NotificationService
{
    /**
     * Mengambil daftar notifikasi dan informasi aktivitas sistem terbaru untuk user.
     *
     * @return array<string, mixed>
     */
    public function getNotificationsForUser(User $user): array
    {
        $lastReadAt = $user->last_read_notification_at ?? $user->created_at ?? now()->subDays(7);

        // 1. Ambil 25 aktivitas sistem terbaru
        $recentLogs = ActivityLog::query()
            ->latest('id')
            ->limit(25)
            ->get();

        $activities = $recentLogs->map(function (ActivityLog $log) use ($user, $lastReadAt) {
            $isUnread = $log->created_at && $log->created_at->gt($lastReadAt);
            $actionUpper = strtoupper($log->action);
            $actionLower = strtolower($log->action);
            $moduleLower = strtolower($log->module);

            // Tentukan Judul & Kategori
            $title = match ($moduleLower) {
                'work_order' => match ($actionUpper) {
                    'SCHEDULE' => 'Penugasan Jadwal Work Order',
                    'START' => 'Work Order Mulai Dikerjakan',
                    'POSTPONE' => 'Work Order Ditunda (Lanjutan Besok)',
                    'SUBMIT_REPORT' => 'Laporan WO Menunggu Verifikasi',
                    'VERIFY_REPORT' => 'Work Order Selesai & Disetujui',
                    'REJECT' => 'Laporan Work Order Perlu Revisi',
                    'CREATE' => 'Penerbitan Work Order Baru',
                    default => 'Aktivitas Work Order',
                },
                'bts_preventive' => match ($actionUpper) {
                    'START' => 'Preventive BTS/BSC Mulai Dikerjakan',
                    'SUBMIT_VALIDATION' => 'Preventive BTS/BSC Menunggu Validasi & TTD Atasan',
                    'VALIDATE_APPROVED', 'COMPLETE' => 'Preventive BTS/BSC Selesai & Divalidasi',
                    'VALIDATE_REJECTED' => 'Preventive BTS/BSC Perlu Revisi',
                    default => 'Jadwal Preventive BTS/BSC',
                },
                'regular_activity' => match ($actionLower) {
                    'customer_visit_scheduled' => 'Jadwal Reguler Visit Pelanggan',
                    'customer_visit_started' => 'Reguler Visit Mulai Dikerjakan',
                    'customer_visit_submitted_validation' => 'Reguler Visit Menunggu Validasi',
                    'customer_visit_validated', 'customer_visit_completed' => 'Reguler Visit Pelanggan Selesai',
                    'customer_visit_rejected' => 'Reguler Visit Perlu Revisi',
                    'infra_preventive_scheduled' => 'Jadwal Preventive Infra FO',
                    'infra_preventive_started' => 'Preventive Infra FO Mulai Dikerjakan',
                    'infra_preventive_submitted_validation' => 'Preventive Infra Menunggu Validasi & TTD Atasan',
                    'infra_preventive_validated', 'infra_preventive_completed' => 'Preventive Infra FO Selesai',
                    'infra_preventive_rejected' => 'Preventive Infra FO Perlu Revisi',
                    'maintenance_scheduled' => 'Jadwal Maintenance',
                    'maintenance_started' => 'Maintenance Mulai Dikerjakan',
                    'maintenance_submitted_validation' => 'Maintenance Menunggu Validasi',
                    'maintenance_validated', 'maintenance_completed' => 'Maintenance Selesai',
                    'maintenance_rejected' => 'Maintenance Perlu Revisi',
                    default => 'Aktivitas Reguler Activity',
                },
                'transaksi_masuk', 'transaksi_keluar', 'stok' => match ($actionUpper) {
                    'APPROVE' => 'Transaksi Stok Disetujui',
                    'REJECT' => 'Transaksi Stok Ditolak',
                    'CREATE' => 'Pengajuan Transaksi Gudang',
                    default => 'Aktivitas Gudang & Stok',
                },
                'pelanggan' => match ($actionUpper) {
                    'CREATE' => 'Pelanggan Baru Didaftarkan',
                    'UPDATE' => 'Pembaruan Data Pelanggan',
                    default => 'Aktivitas Pelanggan',
                },
                'pengguna' => 'Manajemen Pengguna Sistem',
                default => 'Aktivitas Sistem BLiP',
            };

            // URL Navigasi Langsung
            $url = match ($moduleLower) {
                'work_order' => '/work-orders',
                'bts_preventive' => '/work-orders/reguler-activity?tab=bts',
                'regular_activity' => match (true) {
                    str_starts_with($actionLower, 'customer_visit') => '/work-orders/reguler-activity?tab=customers',
                    str_starts_with($actionLower, 'infra_preventive') => '/work-orders/reguler-activity?tab=infra',
                    str_starts_with($actionLower, 'maintenance') => '/work-orders/reguler-activity?tab=maintenance',
                    default => '/work-orders/reguler-activity',
                },
                'transaksi_masuk' => '/barang-masuk',
                'transaksi_keluar' => '/barang-keluar',
                'stok' => '/stok',
                'pelanggan' => '/pelanggan',
                'pengguna' => '/users',
                default => '/dashboard',
            };

            // Apakah relevan langsung untuk user saat ini
            $isDirectlyRelevant = false;
            if ($user->isTeknisi() || $user->isCoordinatorTs()) {
                if (in_array($moduleLower, ['work_order', 'bts_preventive', 'regular_activity'], true)) {
                    $isDirectlyRelevant = true;
                }
            } elseif ($user->canApprove()) {
                if (
                    in_array($actionUpper, ['SUBMIT_REPORT', 'POSTPONE', 'CREATE', 'START', 'COMPLETE'], true)
                    || in_array($moduleLower, ['transaksi_masuk', 'transaksi_keluar', 'bts_preventive', 'regular_activity'], true)
                ) {
                    $isDirectlyRelevant = true;
                }
            } elseif ($user->canManage()) {
                $isDirectlyRelevant = true;
            }

            return [
                'id' => $log->id,
                'title' => $title,
                'description' => $log->description,
                'module' => $log->module,
                'action' => $log->action,
                'user_name' => $log->user_name,
                'user_role' => $log->user_role,
                'subject_ref' => $log->subject_ref,
                'url' => $url,
                'created_at' => $log->created_at?->toIso8601String(),
                'created_at_human' => $log->created_at?->diffForHumans() ?? 'Baru saja',
                'is_unread' => $isUnread,
                'is_directly_relevant' => $isDirectlyRelevant,
            ];
        });

        // 2. Urgent / Actionable items & Jadwal + Update Proses per user
        $actionItems = [];
        $seenIds = [];
        $recentCutoff = now()->subHours(24);

        $pushActionItem = static function (array $item) use (&$actionItems, &$seenIds): void {
            if (isset($seenIds[$item['id']])) {
                return;
            }
            $seenIds[$item['id']] = true;
            $actionItems[] = $item;
        };

        // A. Jadwal & Update Proses yang Ditugaskan Langsung ke User (Teknisi, TS Area, TS Rep, maupun Coordinator TS)
        $myWos = WorkOrder::query()
            ->forTechnician($user->id)
            ->where(function ($q) use ($recentCutoff): void {
                $q->whereIn('status', [
                    WorkOrderStatus::Scheduled,
                    WorkOrderStatus::InProgress,
                    WorkOrderStatus::PendingContinuation,
                    WorkOrderStatus::WaitingVerification,
                    WorkOrderStatus::RevisionNeeded,
                ])->orWhere(function ($done) use ($recentCutoff): void {
                    $done->where('status', WorkOrderStatus::Completed)
                        ->where('updated_at', '>=', $recentCutoff);
                });
            })
            ->with('customer:id,nama_pelanggan,alamat')
            ->orderByRaw('COALESCE(continuation_scheduled_at, scheduled_at, updated_at) DESC')
            ->limit(8)
            ->get();

        foreach ($myWos as $wo) {
            $isPostponed = $wo->status === WorkOrderStatus::PendingContinuation;
            $scheduleInfo = $isPostponed
                ? ($wo->continuation_scheduled_at ? "Lanjutan: {$wo->continuation_scheduled_at->translatedFormat('d M, H:i')}" : 'Lanjutan')
                : ($wo->scheduled_at ? "Jadwal: {$wo->scheduled_at->translatedFormat('d M, H:i')}" : 'Terjadwal');

            $title = match ($wo->status) {
                WorkOrderStatus::InProgress => 'WO Sedang Dikerjakan',
                WorkOrderStatus::PendingContinuation => 'WO Perlu Dilanjutkan',
                WorkOrderStatus::WaitingVerification => 'WO Menunggu Verifikasi SPV',
                WorkOrderStatus::RevisionNeeded => 'WO Perlu Revisi',
                WorkOrderStatus::Completed => 'WO Selesai & Disetujui',
                default => 'Jadwal Work Order Anda',
            };

            $pushActionItem([
                'id' => 'my-wo-' . $wo->id,
                'type' => 'my_task',
                'title' => $title,
                'description' => "WO {$wo->wo_number} · {$wo->customer?->nama_pelanggan} ({$scheduleInfo})",
                'url' => "/work-orders?q={$wo->wo_number}",
                'created_at_human' => $wo->updated_at?->diffForHumans() ?? $scheduleInfo,
                'badge' => $wo->status->label(),
                'badge_class' => $wo->status->badgeClass(),
            ]);
        }

        // B. Jadwal Preventive BTS/BSC untuk User
        $myBtsSchedules = BtsPreventiveSchedule::query()
            ->forTechnician($user->id)
            ->where(function ($q) use ($recentCutoff): void {
                $q->whereIn('status', [
                    BtsPreventiveSchedule::STATUS_SCHEDULED,
                    BtsPreventiveSchedule::STATUS_IN_PROGRESS,
                ])->orWhere(function ($done) use ($recentCutoff): void {
                    $done->where('status', BtsPreventiveSchedule::STATUS_COMPLETED)
                        ->where('updated_at', '>=', $recentCutoff);
                });
            })
            ->with('btsBsc:id,nama')
            ->orderByRaw('COALESCE(scheduled_date, updated_at) DESC')
            ->limit(6)
            ->get();

        foreach ($myBtsSchedules as $bts) {
            $dateText = $bts->scheduled_date?->translatedFormat('d M Y') ?? '-';
            [$statusLabel, $badgeClass, $title] = $this->regularStatusMeta($bts->status, 'Preventive BTS/BSC');
            $pushActionItem([
                'id' => 'my-bts-' . $bts->id,
                'type' => 'my_regular_bts',
                'title' => $title,
                'description' => "{$bts->btsBsc?->nama} (Visit #{$bts->visit_sequence}) · Jadwal: {$dateText}",
                'url' => '/work-orders/regular-activity?tab=bts',
                'created_at_human' => $bts->updated_at?->diffForHumans() ?? $dateText,
                'badge' => $statusLabel,
                'badge_class' => $badgeClass,
            ]);
        }

        // C. Jadwal Preventive Infra FO untuk User
        $myInfraSchedules = InfraPreventiveSchedule::query()
            ->forTechnician($user->id)
            ->where(function ($q) use ($recentCutoff): void {
                $q->whereIn('status', [
                    InfraPreventiveSchedule::STATUS_SCHEDULED,
                    InfraPreventiveSchedule::STATUS_IN_PROGRESS,
                ])->orWhere(function ($done) use ($recentCutoff): void {
                    $done->where('status', InfraPreventiveSchedule::STATUS_COMPLETED)
                        ->where('updated_at', '>=', $recentCutoff);
                });
            })
            ->with('segment:id,segmen_id,nama_segmen')
            ->orderByRaw('COALESCE(scheduled_date, updated_at) DESC')
            ->limit(6)
            ->get();

        foreach ($myInfraSchedules as $inf) {
            $dateText = $inf->scheduled_date?->translatedFormat('d M Y') ?? '-';
            $segLabel = $inf->segment?->nama_segmen ?? $inf->segment?->segmen_id ?? 'Segmen FO';
            [$statusLabel, $badgeClass, $title] = $this->regularStatusMeta($inf->status, 'Preventive Infra FO');
            $pushActionItem([
                'id' => 'my-infra-' . $inf->id,
                'type' => 'my_regular_infra',
                'title' => $title,
                'description' => "{$segLabel} (Visit #{$inf->visit_sequence}/{$inf->monthly_quota}) · Jadwal: {$dateText}",
                'url' => '/work-orders/regular-activity?tab=infra',
                'created_at_human' => $inf->updated_at?->diffForHumans() ?? $dateText,
                'badge' => $statusLabel,
                'badge_class' => $badgeClass,
            ]);
        }

        // D. Jadwal Reguler Visit Pelanggan untuk User
        $myCustomerVisits = CustomerVisitSchedule::query()
            ->forTechnician($user->id)
            ->where(function ($q) use ($recentCutoff): void {
                $q->whereIn('status', [
                    CustomerVisitSchedule::STATUS_SCHEDULED,
                    CustomerVisitSchedule::STATUS_IN_PROGRESS,
                ])->orWhere(function ($done) use ($recentCutoff): void {
                    $done->where('status', CustomerVisitSchedule::STATUS_COMPLETED)
                        ->where('updated_at', '>=', $recentCutoff);
                });
            })
            ->with('customer:id,nama_pelanggan')
            ->orderByRaw('COALESCE(scheduled_date, updated_at) DESC')
            ->limit(6)
            ->get();

        foreach ($myCustomerVisits as $cv) {
            $dateText = $cv->scheduled_date?->translatedFormat('d M Y') ?? '-';
            [$statusLabel, $badgeClass, $title] = $this->regularStatusMeta($cv->status, 'Reguler Visit');
            $pushActionItem([
                'id' => 'my-visit-' . $cv->id,
                'type' => 'my_regular_visit',
                'title' => $title,
                'description' => "{$cv->customer?->nama_pelanggan} ({$cv->cycleLabel()}) · Jadwal: {$dateText}",
                'url' => '/work-orders/regular-activity?tab=customers',
                'created_at_human' => $cv->updated_at?->diffForHumans() ?? $dateText,
                'badge' => $statusLabel,
                'badge_class' => $badgeClass,
            ]);
        }

        // E. Jadwal Maintenance untuk User
        $myMaintenances = MaintenanceActivity::query()
            ->where(function ($q) use ($user): void {
                $q->where('assigned_technician_id', $user->id)
                    ->orWhereJsonContains('team_technician_ids', $user->id);
            })
            ->where(function ($q) use ($recentCutoff): void {
                $q->whereIn('status', [
                    MaintenanceActivity::STATUS_SCHEDULED,
                    MaintenanceActivity::STATUS_IN_PROGRESS,
                ])->orWhere(function ($done) use ($recentCutoff): void {
                    $done->where('status', MaintenanceActivity::STATUS_COMPLETED)
                        ->where('updated_at', '>=', $recentCutoff);
                });
            })
            ->orderByRaw('COALESCE(scheduled_date, updated_at) DESC')
            ->limit(6)
            ->get();

        foreach ($myMaintenances as $mt) {
            $dateText = $mt->scheduled_date?->translatedFormat('d M Y') ?? '-';
            [$statusLabel, $badgeClass, $title] = $this->regularStatusMeta($mt->status, 'Maintenance');
            $pushActionItem([
                'id' => 'my-maint-' . $mt->id,
                'type' => 'my_regular_maintenance',
                'title' => $title,
                'description' => "{$mt->ticket_number} · {$mt->customer_name} · Jadwal: {$dateText}",
                'url' => '/work-orders/regular-activity?tab=maintenance',
                'created_at_human' => $mt->updated_at?->diffForHumans() ?? $dateText,
                'badge' => $statusLabel,
                'badge_class' => $badgeClass,
            ]);
        }

        // E2. Untuk Coordinator TS, SPV & Manager: Request Validasi (termasuk TTD Atasan) untuk seluruh Reguler Activity
        if ($user->canSchedule()) {
            $pendingBtsValidations = BtsPreventiveSchedule::query()
                ->where('status', BtsPreventiveSchedule::STATUS_WAITING_VALIDATION)
                ->with(['btsBsc:id,nama', 'assignedTechnician:id,name', 'completer:id,name'])
                ->latest('updated_at')
                ->limit(5)
                ->get();

            foreach ($pendingBtsValidations as $pb) {
                $techName = $pb->completer?->name ?? $pb->assignedTechnician?->name ?? 'Teknisi';
                $pushActionItem([
                    'id' => 'val-bts-' . $pb->id,
                    'type' => 'waiting_validation',
                    'title' => 'Validasi & TTD Atasan: Preventive BTS/BSC',
                    'description' => "{$techName} menyelesaikan {$pb->btsBsc?->nama} (Visit #{$pb->visit_sequence}). Perlu validasi & TTD Atasan.",
                    'url' => '/work-orders/reguler-activity?tab=bts',
                    'created_at_human' => $pb->updated_at?->diffForHumans() ?? 'Menunggu Validasi',
                    'badge' => 'Validasi + TTD',
                    'badge_class' => 'bg-purple-500/15 text-purple-600 border border-purple-500/30',
                ]);
            }

            $pendingInfraValidations = InfraPreventiveSchedule::query()
                ->where('status', InfraPreventiveSchedule::STATUS_WAITING_VALIDATION)
                ->with(['segment:id,segmen_id,nama_segmen', 'assignedTechnician:id,name', 'completer:id,name'])
                ->latest('updated_at')
                ->limit(5)
                ->get();

            foreach ($pendingInfraValidations as $pi) {
                $techName = $pi->completer?->name ?? $pi->assignedTechnician?->name ?? 'Teknisi';
                $segName = $pi->segment?->nama_segmen ?? $pi->segment?->segmen_id ?? 'Segmen FO';
                $pushActionItem([
                    'id' => 'val-infra-' . $pi->id,
                    'type' => 'waiting_validation',
                    'title' => 'Validasi & TTD Atasan: Preventive Infra FO',
                    'description' => "{$techName} menyelesaikan patroli {$segName} (Visit #{$pi->visit_sequence}). Perlu validasi & TTD Atasan.",
                    'url' => '/work-orders/reguler-activity?tab=infra',
                    'created_at_human' => $pi->updated_at?->diffForHumans() ?? 'Menunggu Validasi',
                    'badge' => 'Validasi + TTD',
                    'badge_class' => 'bg-purple-500/15 text-purple-600 border border-purple-500/30',
                ]);
            }

            $pendingVisitValidations = CustomerVisitSchedule::query()
                ->where('status', CustomerVisitSchedule::STATUS_WAITING_VALIDATION)
                ->with(['customer:id,nama_pelanggan', 'assignedTechnician:id,name', 'completer:id,name'])
                ->latest('updated_at')
                ->limit(5)
                ->get();

            foreach ($pendingVisitValidations as $pv) {
                $techName = $pv->completer?->name ?? $pv->assignedTechnician?->name ?? 'Teknisi';
                $pushActionItem([
                    'id' => 'val-visit-' . $pv->id,
                    'type' => 'waiting_validation',
                    'title' => 'Validasi Reguler Visit Pelanggan',
                    'description' => "{$techName} menyelesaikan visit {$pv->customer?->nama_pelanggan} ({$pv->cycleLabel()}). Menunggu validasi.",
                    'url' => '/work-orders/reguler-activity?tab=customers',
                    'created_at_human' => $pv->updated_at?->diffForHumans() ?? 'Menunggu Validasi',
                    'badge' => 'Validasi',
                    'badge_class' => 'bg-purple-500/15 text-purple-600 border border-purple-500/30',
                ]);
            }

            $pendingMaintValidations = MaintenanceActivity::query()
                ->where('status', MaintenanceActivity::STATUS_WAITING_VALIDATION)
                ->with(['assignedTechnician:id,name', 'completer:id,name'])
                ->latest('updated_at')
                ->limit(5)
                ->get();

            foreach ($pendingMaintValidations as $pm) {
                $techName = $pm->completer?->name ?? $pm->assignedTechnician?->name ?? 'Teknisi';
                $pushActionItem([
                    'id' => 'val-maint-' . $pm->id,
                    'type' => 'waiting_validation',
                    'title' => 'Validasi Kegiatan Maintenance',
                    'description' => "{$techName} menyelesaikan {$pm->ticket_number} ({$pm->customer_name}). Menunggu validasi.",
                    'url' => '/work-orders/reguler-activity?tab=maintenance',
                    'created_at_human' => $pm->updated_at?->diffForHumans() ?? 'Menunggu Validasi',
                    'badge' => 'Validasi',
                    'badge_class' => 'bg-purple-500/15 text-purple-600 border border-purple-500/30',
                ]);
            }
        }

        // F. Untuk SPV & Manager: Menunggu verifikasi, konfirmasi tunda & pantauan progres lapangan terkini
        if ($user->canApprove()) {
            $pendingVerifications = WorkOrder::query()
                ->where('status', WorkOrderStatus::WaitingVerification)
                ->with(['customer:id,nama_pelanggan', 'assignedTechnician:id,name'])
                ->latest('updated_at')
                ->limit(5)
                ->get();

            foreach ($pendingVerifications as $pv) {
                $pushActionItem([
                    'id' => 'verify-' . $pv->id,
                    'type' => 'waiting_verification',
                    'title' => 'Laporan WO Menunggu Verifikasi',
                    'description' => "Teknisi {$pv->assignedTechnician?->name} telah mengirim laporan WO {$pv->wo_number} ({$pv->customer?->nama_pelanggan}).",
                    'url' => '/work-orders?status=waiting_verification',
                    'created_at_human' => $pv->updated_at?->diffForHumans() ?? 'Menunggu Verifikasi',
                    'badge' => 'Verifikasi SPV',
                    'badge_class' => 'bg-purple-500/10 text-purple-600 border border-purple-500/30',
                ]);
            }

            $pendingPostpones = WorkOrder::query()
                ->where('status', WorkOrderStatus::PendingContinuation)
                ->whereNull('continuation_acknowledged_by')
                ->with(['customer:id,nama_pelanggan', 'assignedTechnician:id,name'])
                ->latest('updated_at')
                ->limit(5)
                ->get();

            foreach ($pendingPostpones as $pp) {
                $pushActionItem([
                    'id' => 'postpone-' . $pp->id,
                    'type' => 'pending_continuation',
                    'title' => 'WO Ditunda Perlu Konfirmasi SPV',
                    'description' => "Teknisi {$pp->assignedTechnician?->name} menunda WO {$pp->wo_number}. Alasan: {$pp->continuation_reason}.",
                    'url' => '/work-orders?status=pending_continuation',
                    'created_at_human' => $pp->updated_at?->diffForHumans() ?? 'Konfirmasi Lanjutan',
                    'badge' => 'Lanjutan Besok',
                    'badge_class' => 'bg-amber-500/10 text-amber-600 border border-amber-500/30',
                ]);
            }

            // Pantauan live proses sedang dikerjakan oleh tim teknis
            $inProgressWos = WorkOrder::query()
                ->where('status', WorkOrderStatus::InProgress)
                ->with(['customer:id,nama_pelanggan', 'assignedTechnician:id,name'])
                ->latest('updated_at')
                ->limit(4)
                ->get();

            foreach ($inProgressWos as $ipWo) {
                $pushActionItem([
                    'id' => 'live-wo-' . $ipWo->id,
                    'type' => 'live_progress',
                    'title' => 'Update Proses Work Order',
                    'description' => "{$ipWo->assignedTechnician?->name} sedang mengerjakan WO {$ipWo->wo_number} ({$ipWo->customer?->nama_pelanggan}).",
                    'url' => "/work-orders?q={$ipWo->wo_number}",
                    'created_at_human' => $ipWo->updated_at?->diffForHumans() ?? 'Sedang Dikerjakan',
                    'badge' => 'Sedang Dikerjakan',
                    'badge_class' => 'bg-indigo-500/10 text-indigo-600 border border-indigo-500/30',
                ]);
            }

            $inProgressBts = BtsPreventiveSchedule::query()
                ->where('status', BtsPreventiveSchedule::STATUS_IN_PROGRESS)
                ->with(['btsBsc:id,nama', 'assignedTechnician:id,name'])
                ->latest('updated_at')
                ->limit(3)
                ->get();

            foreach ($inProgressBts as $ipBts) {
                $pushActionItem([
                    'id' => 'live-bts-' . $ipBts->id,
                    'type' => 'live_progress',
                    'title' => 'Update Proses Preventive BTS/BSC',
                    'description' => "{$ipBts->assignedTechnician?->name} sedang mengerjakan {$ipBts->btsBsc?->nama} (Visit #{$ipBts->visit_sequence}).",
                    'url' => '/work-orders/regular-activity?tab=bts',
                    'created_at_human' => $ipBts->updated_at?->diffForHumans() ?? 'Sedang Dikerjakan',
                    'badge' => 'Sedang Dikerjakan',
                    'badge_class' => 'bg-indigo-500/10 text-indigo-600 border border-indigo-500/30',
                ]);
            }

            $inProgressInfra = InfraPreventiveSchedule::query()
                ->where('status', InfraPreventiveSchedule::STATUS_IN_PROGRESS)
                ->with(['segment:id,segmen_id,nama_segmen', 'assignedTechnician:id,name'])
                ->latest('updated_at')
                ->limit(3)
                ->get();

            foreach ($inProgressInfra as $ipInf) {
                $segName = $ipInf->segment?->nama_segmen ?? $ipInf->segment?->segmen_id ?? 'Segmen FO';
                $pushActionItem([
                    'id' => 'live-infra-' . $ipInf->id,
                    'type' => 'live_progress',
                    'title' => 'Update Proses Preventive Infra FO',
                    'description' => "{$ipInf->assignedTechnician?->name} sedang patroli {$segName} (Visit #{$ipInf->visit_sequence}).",
                    'url' => '/work-orders/regular-activity?tab=infra',
                    'created_at_human' => $ipInf->updated_at?->diffForHumans() ?? 'Sedang Dikerjakan',
                    'badge' => 'Sedang Dikerjakan',
                    'badge_class' => 'bg-indigo-500/10 text-indigo-600 border border-indigo-500/30',
                ]);
            }

            $inProgressVisits = CustomerVisitSchedule::query()
                ->where('status', CustomerVisitSchedule::STATUS_IN_PROGRESS)
                ->with(['customer:id,nama_pelanggan', 'assignedTechnician:id,name'])
                ->latest('updated_at')
                ->limit(3)
                ->get();

            foreach ($inProgressVisits as $ipCv) {
                $pushActionItem([
                    'id' => 'live-visit-' . $ipCv->id,
                    'type' => 'live_progress',
                    'title' => 'Update Proses Reguler Visit',
                    'description' => "{$ipCv->assignedTechnician?->name} sedang visit {$ipCv->customer?->nama_pelanggan} ({$ipCv->cycleLabel()}).",
                    'url' => '/work-orders/regular-activity?tab=customers',
                    'created_at_human' => $ipCv->updated_at?->diffForHumans() ?? 'Sedang Dikerjakan',
                    'badge' => 'Sedang Dikerjakan',
                    'badge_class' => 'bg-indigo-500/10 text-indigo-600 border border-indigo-500/30',
                ]);
            }

            $inProgressMaint = MaintenanceActivity::query()
                ->where('status', MaintenanceActivity::STATUS_IN_PROGRESS)
                ->with('assignedTechnician:id,name')
                ->latest('updated_at')
                ->limit(3)
                ->get();

            foreach ($inProgressMaint as $ipMt) {
                $pushActionItem([
                    'id' => 'live-maint-' . $ipMt->id,
                    'type' => 'live_progress',
                    'title' => 'Update Proses Maintenance',
                    'description' => "{$ipMt->assignedTechnician?->name} sedang menangani {$ipMt->ticket_number} ({$ipMt->customer_name}).",
                    'url' => '/work-orders/regular-activity?tab=maintenance',
                    'created_at_human' => $ipMt->updated_at?->diffForHumans() ?? 'Sedang Dikerjakan',
                    'badge' => 'Sedang Dikerjakan',
                    'badge_class' => 'bg-indigo-500/10 text-indigo-600 border border-indigo-500/30',
                ]);
            }
        }

        $unreadCount = $activities->where('is_unread', true)->count() + count($actionItems);

        return [
            'unread_count' => $unreadCount,
            'activities' => $activities->values()->all(),
            'action_items' => $actionItems,
            'last_read_at' => $user->last_read_notification_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function regularStatusMeta(string $status, string $category): array
    {
        return match ($status) {
            'IN_PROGRESS' => [
                'Sedang Dikerjakan',
                'bg-indigo-500/10 text-indigo-600 border border-indigo-500/30',
                "{$category} Sedang Dikerjakan",
            ],
            'COMPLETED' => [
                'Selesai',
                'bg-emerald-500/10 text-emerald-600 border border-emerald-500/30',
                "{$category} Selesai",
            ],
            default => [
                'Terjadwal',
                'bg-blue-500/10 text-blue-600 border border-blue-500/30',
                "Jadwal {$category} Anda",
            ],
        };
    }

    /**
     * Tandai semua notifikasi telah dibaca oleh user saat ini.
     */
    public function markAsRead(User $user): void
    {
        $user->update([
            'last_read_notification_at' => now(),
        ]);
    }
}
