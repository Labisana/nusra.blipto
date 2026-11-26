<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Models\ActivityLog;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;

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
            $moduleLower = strtolower($log->module);

            // Tentukan Judul & Kategori
            $title = match ($moduleLower) {
                'work_order' => match ($actionUpper) {
                    'SCHEDULE' => 'Penugasan Jadwal Work Order',
                    'POSTPONE' => 'Work Order Ditunda (Lanjutan Besok)',
                    'SUBMIT_REPORT' => 'Laporan WO Menunggu Verifikasi',
                    'VERIFY_REPORT' => 'Work Order Selesai & Disetujui',
                    'REJECT' => 'Laporan Work Order Perlu Revisi',
                    'CREATE' => 'Penerbitan Work Order Baru',
                    default => 'Aktivitas Work Order',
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
                'transaksi_masuk' => '/barang-masuk',
                'transaksi_keluar' => '/barang-keluar',
                'stok' => '/stok',
                'pelanggan' => '/pelanggan',
                'pengguna' => '/users',
                default => '/dashboard',
            };

            // Apakah relevan langsung untuk user saat ini
            $isDirectlyRelevant = false;
            if ($user->isTeknisi()) {
                if ($moduleLower === 'work_order') {
                    $isDirectlyRelevant = true;
                }
            } elseif ($user->canApprove()) {
                if (in_array($actionUpper, ['SUBMIT_REPORT', 'POSTPONE', 'CREATE']) || in_array($moduleLower, ['transaksi_masuk', 'transaksi_keluar'])) {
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

        // 2. Urgent / Actionable items per role
        $actionItems = [];

        // Untuk Teknisi: Jadwal aktif saya
        if ($user->isTeknisi()) {
            $myActiveWos = WorkOrder::query()
                ->forTechnician($user->id)
                ->whereIn('status', [
                    WorkOrderStatus::Scheduled,
                    WorkOrderStatus::InProgress,
                    WorkOrderStatus::PendingContinuation,
                    WorkOrderStatus::RevisionNeeded,
                ])
                ->with('customer:id,nama_pelanggan,alamat')
                ->orderByRaw('COALESCE(continuation_scheduled_at, scheduled_at, created_at) ASC')
                ->limit(5)
                ->get();

            foreach ($myActiveWos as $wo) {
                $isPostponed = $wo->status === WorkOrderStatus::PendingContinuation;
                $actionItems[] = [
                    'id' => 'wo-' . $wo->id,
                    'type' => 'my_task',
                    'title' => $isPostponed ? 'Tugas Lanjutan Hari Ini / Besok' : 'Tugas Terjadwal Anda',
                    'description' => "WO {$wo->wo_number} untuk {$wo->customer?->nama_pelanggan}" . ($isPostponed ? " (Lanjutan: {$wo->continuation_scheduled_at?->translatedFormat('d M, H:i')})" : " (Jadwal: {$wo->scheduled_at?->translatedFormat('d M, H:i')})"),
                    'url' => "/work-orders?q={$wo->wo_number}",
                    'created_at_human' => $isPostponed ? 'Perlu Dilanjutkan' : 'Terjadwal',
                    'badge' => $wo->status->label(),
                    'badge_class' => $wo->status->badgeClass(),
                ];
            }
        }

        // Untuk SPV & Manager: Menunggu verifikasi & persetujuan
        if ($user->canApprove()) {
            $pendingVerifications = WorkOrder::query()
                ->where('status', WorkOrderStatus::WaitingVerification)
                ->with(['customer:id,nama_pelanggan', 'assignedTechnician:id,name'])
                ->limit(5)
                ->get();

            foreach ($pendingVerifications as $pv) {
                $actionItems[] = [
                    'id' => 'verify-' . $pv->id,
                    'type' => 'waiting_verification',
                    'title' => 'Laporan WO Menunggu Verifikasi',
                    'description' => "Teknisi {$pv->assignedTechnician?->name} telah mengirim laporan WO {$pv->wo_number} ({$pv->customer?->nama_pelanggan}).",
                    'url' => "/work-orders?status=waiting_verification",
                    'created_at_human' => 'Menunggu Verifikasi',
                    'badge' => 'Verifikasi SPV',
                    'badge_class' => 'bg-purple-500/10 text-purple-600 border border-purple-500/30',
                ];
            }

            $pendingPostpones = WorkOrder::query()
                ->where('status', WorkOrderStatus::PendingContinuation)
                ->whereNull('continuation_acknowledged_by')
                ->with(['customer:id,nama_pelanggan', 'assignedTechnician:id,name'])
                ->limit(5)
                ->get();

            foreach ($pendingPostpones as $pp) {
                $actionItems[] = [
                    'id' => 'postpone-' . $pp->id,
                    'type' => 'pending_continuation',
                    'title' => 'WO Ditunda Perlu Konfirmasi SPV',
                    'description' => "Teknisi {$pp->assignedTechnician?->name} menunda WO {$pp->wo_number}. Alasan: {$pp->continuation_reason}.",
                    'url' => "/work-orders?status=pending_continuation",
                    'created_at_human' => 'Konfirmasi Lanjutan',
                    'badge' => 'Lanjutan Besok',
                    'badge_class' => 'bg-amber-500/10 text-amber-600 border border-amber-500/30',
                ];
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
     * Tandai semua notifikasi telah dibaca oleh user saat ini.
     */
    public function markAsRead(User $user): void
    {
        $user->update([
            'last_read_notification_at' => now(),
        ]);
    }
}
