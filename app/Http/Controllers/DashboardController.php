<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Models\ActivityLog;
use App\Models\BtsBsc;
use App\Models\BtsPreventiveSchedule;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerVisitSchedule;
use App\Models\InfraPreventiveSchedule;
use App\Models\Item;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Inventory\ReportService;
use App\Services\Inventory\StockSummaryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, StockSummaryService $summary, ReportService $reports): Response
    {
        $user = $request->user();

        // 1. Gudang & Low Stock
        $lowStock = $summary->lowStock(5)
            ->map(fn (Item $item): array => [
                'item' => $item->name,
                'stock' => $item->remaining,
                'min' => $item->min_stock,
                'type' => $item->type->label(),
            ])
            ->values();

        $stockStats = $summary->dashboardStats();

        // 2. Work Order & Reguler Activity (Preventive BTS/BSC) Stats
        $activePreventives = BtsPreventiveSchedule::query()
            ->whereIn('status', [
                BtsPreventiveSchedule::STATUS_SCHEDULED,
                BtsPreventiveSchedule::STATUS_IN_PROGRESS,
            ])
            ->with([
                'btsBsc:id,nama,alamat',
                'assignedTechnician:id,name,email,role',
                'assigner:id,name',
            ])
            ->orderByRaw("CASE WHEN status = 'IN_PROGRESS' THEN 0 ELSE 1 END")
            ->orderByRaw('COALESCE(scheduled_date, created_at) ASC')
            ->get();

        $activeCustomerVisits = CustomerVisitSchedule::query()
            ->whereIn('status', [
                CustomerVisitSchedule::STATUS_SCHEDULED,
                CustomerVisitSchedule::STATUS_IN_PROGRESS,
            ])
            ->with([
                'customer:id,nama_pelanggan,cid,alamat,lastmile,bts_bsc_id',
                'customer.btsBsc:id,nama',
                'assignedTechnician:id,name,email,role',
                'assigner:id,name',
            ])
            ->orderByRaw("CASE WHEN status = 'IN_PROGRESS' THEN 0 ELSE 1 END")
            ->orderByRaw('COALESCE(scheduled_date, created_at) ASC')
            ->get();

        $activeInfraPreventives = InfraPreventiveSchedule::query()
            ->whereIn('status', [
                InfraPreventiveSchedule::STATUS_SCHEDULED,
                InfraPreventiveSchedule::STATUS_IN_PROGRESS,
            ])
            ->with([
                'segment:id,segmen_id,nama_segmen,area_kota,klasifikasi',
                'assignedTechnician:id,name,email,role',
                'assigner:id,name',
            ])
            ->orderByRaw("CASE WHEN status = 'IN_PROGRESS' THEN 0 ELSE 1 END")
            ->orderByRaw('COALESCE(scheduled_date, created_at) ASC')
            ->get();

        $preventiveScheduledCount = $activePreventives
            ->where('status', BtsPreventiveSchedule::STATUS_SCHEDULED)
            ->count()
            + $activeCustomerVisits
                ->where('status', CustomerVisitSchedule::STATUS_SCHEDULED)
                ->count()
            + $activeInfraPreventives
                ->where('status', InfraPreventiveSchedule::STATUS_SCHEDULED)
                ->count();
        $preventiveInProgressCount = $activePreventives
            ->where('status', BtsPreventiveSchedule::STATUS_IN_PROGRESS)
            ->count()
            + $activeCustomerVisits
                ->where('status', CustomerVisitSchedule::STATUS_IN_PROGRESS)
                ->count()
            + $activeInfraPreventives
                ->where('status', InfraPreventiveSchedule::STATUS_IN_PROGRESS)
                ->count();
        $activeRegulerCount = $activePreventives->count() + $activeCustomerVisits->count() + $activeInfraPreventives->count();

        $woActiveOperations = WorkOrder::query()->whereIn('status', [
            WorkOrderStatus::Scheduled,
            WorkOrderStatus::InProgress,
            WorkOrderStatus::PendingContinuation,
            WorkOrderStatus::WaitingVerification,
        ])->count();

        $woStats = [
            'total' => WorkOrder::query()->count(),
            'pending_schedule' => WorkOrder::query()->pendingSchedule()->count(),
            'scheduled' => WorkOrder::query()->scheduled()->count(),
            'in_progress' => WorkOrder::query()->inProgress()->count(),
            'pending_continuation' => WorkOrder::query()->pendingContinuation()->count(),
            'waiting_verification' => WorkOrder::query()->waitingVerification()->count(),
            'completed' => WorkOrder::query()->completed()->count(),
            'preventive_scheduled' => $preventiveScheduledCount,
            'preventive_in_progress' => $preventiveInProgressCount,
            'active_preventives' => $activeRegulerCount,
            'active_operations' => $woActiveOperations + $activeRegulerCount,
            'my_tasks_count' => 0,
        ];

        // 3. Recent Work Orders
        $recentWorkOrders = WorkOrder::query()
            ->with([
                'customer:id,nama_pelanggan,cid,tipe_pelanggan,lastmile,status',
                'assignedTechnician:id,name',
                'continuationAcknowledgedBy:id,name',
            ])
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        // 3b. Jadwal Penugasan Terkini (Work Order + Reguler Activity / Preventive BTS/BSC)
        $scheduledWorkOrders = WorkOrder::query()
            ->whereIn('status', [
                WorkOrderStatus::Scheduled,
                WorkOrderStatus::InProgress,
                WorkOrderStatus::PendingContinuation,
                WorkOrderStatus::WaitingVerification,
                WorkOrderStatus::RevisionNeeded,
            ])
            ->with([
                'customer:id,nama_pelanggan,cid,tipe_pelanggan,lastmile,alamat,kontak,status',
                'customer.btsBsc:id,nama',
                'assignedTechnician:id,name,email,role',
                'creator:id,name',
            ])
            ->orderByRaw('COALESCE(continuation_scheduled_at, scheduled_at, created_at) ASC')
            ->get();

        $technicians = User::query()
            ->whereIn('role', [Role::CoordinatorTs, Role::Teknisi, Role::TsRepresentative, Role::TsArea])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

        // Pastikan assignee di luar role teknisi (jika ada penugasan langsung) tetap tampil di monitoring SPV/Manager
        $existingTechIds = $technicians->pluck('id')->all();
        $extraAssigneeIds = $scheduledWorkOrders->pluck('assigned_technician_id')
            ->merge($activePreventives->pluck('assigned_technician_id'))
            ->merge($activeCustomerVisits->pluck('assigned_technician_id'))
            ->merge($activeInfraPreventives->pluck('assigned_technician_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->diff($existingTechIds)
            ->values();

        if ($extraAssigneeIds->isNotEmpty()) {
            $extraUsers = User::query()
                ->whereIn('id', $extraAssigneeIds)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role']);
            $technicians = $technicians->concat($extraUsers)->sortBy('name')->values();
        }

        $isAssignedToUser = static function (WorkOrder|BtsPreventiveSchedule|CustomerVisitSchedule|InfraPreventiveSchedule $item, int $userId): bool {
            if ((int) $item->assigned_technician_id === $userId) {
                return true;
            }

            $teamIds = array_map('intval', $item->team_technician_ids ?? []);

            return in_array($userId, $teamIds, true);
        };

        $mapWorkOrderSchedule = static function (WorkOrder $wo): array {
            $sortPriority = match ($wo->status) {
                WorkOrderStatus::InProgress => 0,
                WorkOrderStatus::PendingContinuation, WorkOrderStatus::RevisionNeeded => 1,
                default => 2,
            };

            return [
                'id' => 'wo-'.$wo->id,
                'source' => 'work_order',
                'is_preventive' => false,
                'wo_number' => $wo->wo_number,
                'type' => $wo->type->value,
                'type_label' => $wo->type->label(),
                'is_dismantle' => $wo->isDismantle(),
                'status' => $wo->status->value,
                'status_label' => $wo->status->label(),
                'badge_class' => $wo->status->badgeClass(),
                'sort_priority' => $sortPriority,
                'sort_timestamp' => ($wo->continuation_scheduled_at ?? $wo->scheduled_at ?? $wo->created_at)?->timestamp ?? PHP_INT_MAX,
                'scheduled_at' => $wo->scheduled_at?->format('Y-m-d H:i'),
                'scheduled_at_formatted' => $wo->scheduled_at?->translatedFormat('d M Y, H:i') ?? '-',
                'continuation_scheduled_at' => $wo->continuation_scheduled_at?->format('Y-m-d H:i'),
                'continuation_scheduled_at_formatted' => $wo->continuation_scheduled_at?->translatedFormat('d M Y, H:i'),
                'continuation_reason' => $wo->continuation_reason,
                'notes' => $wo->notes,
                'spv_name' => $wo->creator?->name ?? 'SPV',
                'team_technician_ids' => array_map('intval', $wo->team_technician_ids ?? []),
                'team_technicians' => collect($wo->team_technicians ?? [])->pluck('name')->values()->all(),
                'target_url' => '/work-orders?q='.urlencode($wo->wo_number),
                'action_label' => 'Buka WO',
                'customer' => [
                    'id' => $wo->customer?->id,
                    'nama_pelanggan' => $wo->customer?->nama_pelanggan,
                    'cid' => $wo->customer?->cid,
                    'alamat' => $wo->customer?->alamat,
                    'lastmile' => $wo->customer?->lastmile,
                    'bts_name' => $wo->customer?->btsBsc?->nama,
                ],
            ];
        };

        $mapPreventiveSchedule = static function (BtsPreventiveSchedule $prv): array {
            $sortPriority = $prv->status === BtsPreventiveSchedule::STATUS_IN_PROGRESS ? 0 : 2;

            return [
                'id' => 'prv-'.$prv->id,
                'source' => 'preventive',
                'is_preventive' => true,
                'wo_number' => $prv->reference_code,
                'type' => 'PREVENTIVE_BTS',
                'type_label' => 'Reguler Activity · Preventive BTS (Visit #'.$prv->visit_sequence.')',
                'is_dismantle' => false,
                'status' => $prv->status,
                'status_label' => $prv->statusLabel(),
                'badge_class' => $prv->badgeClass(),
                'sort_priority' => $sortPriority,
                'sort_timestamp' => ($prv->scheduled_date ?? $prv->created_at)?->timestamp ?? PHP_INT_MAX,
                'scheduled_at' => $prv->scheduled_date?->format('Y-m-d'),
                'scheduled_at_formatted' => $prv->scheduled_date
                    ? $prv->scheduled_date->translatedFormat('d M Y')
                    : 'Minggu '.$prv->target_week.' ('.$prv->period_month.')',
                'continuation_scheduled_at' => null,
                'continuation_scheduled_at_formatted' => null,
                'continuation_reason' => null,
                'notes' => $prv->notes,
                'spv_name' => $prv->assigner?->name ?? 'SPV',
                'team_technician_ids' => array_map('intval', $prv->team_technician_ids ?? []),
                'team_technicians' => collect($prv->team_technicians ?? [])->pluck('name')->values()->all(),
                'target_url' => '/work-orders/reguler-activity?period='.urlencode($prv->period_month),
                'action_label' => 'Buka Reguler Activity',
                'customer' => [
                    'id' => null,
                    'nama_pelanggan' => $prv->btsBsc?->nama ?? 'Site BTS / BSC',
                    'cid' => null,
                    'alamat' => $prv->btsBsc?->alamat ?? '-',
                    'lastmile' => 'Preventive BTS',
                    'bts_name' => null,
                ],
            ];
        };

        $mapCustomerVisitSchedule = static function (CustomerVisitSchedule $cv): array {
            $sortPriority = $cv->status === CustomerVisitSchedule::STATUS_IN_PROGRESS ? 0 : 2;

            return [
                'id' => 'cv-'.$cv->id,
                'source' => 'preventive',
                'is_preventive' => true,
                'wo_number' => $cv->reference_code,
                'type' => 'CUSTOMER_VISIT',
                'type_label' => 'Reguler Activity · Visit Pelanggan ('.$cv->cycleLabel().')',
                'is_dismantle' => false,
                'status' => $cv->status,
                'status_label' => $cv->statusLabel(),
                'badge_class' => $cv->badgeClass(),
                'sort_priority' => $sortPriority,
                'sort_timestamp' => ($cv->scheduled_date ?? $cv->created_at)?->timestamp ?? PHP_INT_MAX,
                'scheduled_at' => $cv->scheduled_date?->format('Y-m-d'),
                'scheduled_at_formatted' => $cv->scheduled_date
                    ? $cv->scheduled_date->translatedFormat('d M Y')
                    : 'Minggu '.$cv->target_week.' ('.$cv->period_month.')',
                'continuation_scheduled_at' => null,
                'continuation_scheduled_at_formatted' => null,
                'continuation_reason' => null,
                'notes' => $cv->notes,
                'spv_name' => $cv->assigner?->name ?? 'SPV',
                'team_technician_ids' => array_map('intval', $cv->team_technician_ids ?? []),
                'team_technicians' => collect($cv->team_technicians ?? [])->pluck('name')->values()->all(),
                'target_url' => '/work-orders/reguler-activity?tab=customers&month='.urlencode($cv->period_month),
                'action_label' => 'Buka Visit Pelanggan',
                'customer' => [
                    'id' => $cv->customer?->id,
                    'nama_pelanggan' => $cv->customer?->nama_pelanggan ?? 'Pelanggan',
                    'cid' => $cv->customer?->cid,
                    'alamat' => $cv->customer?->alamat ?? '-',
                    'lastmile' => $cv->customer?->lastmile,
                    'bts_name' => $cv->customer?->btsBsc?->nama,
                ],
            ];
        };

        $mapInfraPreventiveSchedule = static function (InfraPreventiveSchedule $inf): array {
            $sortPriority = $inf->status === InfraPreventiveSchedule::STATUS_IN_PROGRESS ? 0 : 2;

            return [
                'id' => 'inf-'.$inf->id,
                'source' => 'preventive',
                'is_preventive' => true,
                'wo_number' => $inf->reference_code,
                'type' => 'PREVENTIVE_INFRA',
                'type_label' => 'Reguler Activity · Preventive Infra ('.$inf->segment?->klasifikasi.' · #'.$inf->visit_sequence.'/'.$inf->monthly_quota.')',
                'is_dismantle' => false,
                'status' => $inf->status,
                'status_label' => $inf->statusLabel(),
                'badge_class' => $inf->badgeClass(),
                'sort_priority' => $sortPriority,
                'sort_timestamp' => ($inf->scheduled_date ?? $inf->created_at)?->timestamp ?? PHP_INT_MAX,
                'scheduled_at' => $inf->scheduled_date?->format('Y-m-d'),
                'scheduled_at_formatted' => $inf->scheduled_date
                    ? $inf->scheduled_date->translatedFormat('d M Y')
                    : 'Minggu '.$inf->target_week.' ('.$inf->period_month.')',
                'continuation_scheduled_at' => null,
                'continuation_scheduled_at_formatted' => null,
                'continuation_reason' => null,
                'notes' => $inf->notes,
                'spv_name' => $inf->assigner?->name ?? 'SPV',
                'team_technician_ids' => array_map('intval', $inf->team_technician_ids ?? []),
                'team_technicians' => collect($inf->team_technicians ?? [])->pluck('name')->values()->all(),
                'target_url' => '/work-orders/reguler-activity?tab=infra&month='.urlencode($inf->period_month),
                'action_label' => 'Buka Preventive Infra',
                'customer' => [
                    'id' => null,
                    'nama_pelanggan' => $inf->segment?->nama_segmen ?? 'Segmen FO',
                    'cid' => $inf->segment?->segmen_id,
                    'alamat' => $inf->segment?->area_kota ?? '-',
                    'lastmile' => $inf->segment?->klasifikasi,
                    'bts_name' => null,
                ],
            ];
        };

        $sortSchedules = static function ($collection) {
            return $collection->sort(function (array $a, array $b): int {
                if ($a['sort_priority'] !== $b['sort_priority']) {
                    return $a['sort_priority'] <=> $b['sort_priority'];
                }

                return $a['sort_timestamp'] <=> $b['sort_timestamp'];
            })->values();
        };

        $technicianSchedules = $technicians->map(function ($tech) use (
            $scheduledWorkOrders,
            $activePreventives,
            $activeCustomerVisits,
            $activeInfraPreventives,
            $mapWorkOrderSchedule,
            $mapPreventiveSchedule,
            $mapCustomerVisitSchedule,
            $mapInfraPreventiveSchedule,
            $sortSchedules,
            $isAssignedToUser,
        ) {
            $techWos = $scheduledWorkOrders
                ->where('assigned_technician_id', $tech->id)
                ->map($mapWorkOrderSchedule);

            $techPreventives = $activePreventives
                ->where('assigned_technician_id', $tech->id)
                ->map($mapPreventiveSchedule);

            $techCustomerVisits = $activeCustomerVisits
                ->where('assigned_technician_id', $tech->id)
                ->map($mapCustomerVisitSchedule);

            $techInfra = $activeInfraPreventives
                ->where('assigned_technician_id', $tech->id)
                ->map($mapInfraPreventiveSchedule);

            $combined = $sortSchedules($techWos->concat($techPreventives)->concat($techCustomerVisits)->concat($techInfra));

            // Hitung total tugas aktif termasuk jika teknisi menjadi anggota tim pada jadwal lain
            $totalInvolvedCount = $scheduledWorkOrders->filter(fn ($wo) => $isAssignedToUser($wo, $tech->id))->count()
                + $activePreventives->filter(fn ($prv) => $isAssignedToUser($prv, $tech->id))->count()
                + $activeCustomerVisits->filter(fn ($cv) => $isAssignedToUser($cv, $tech->id))->count()
                + $activeInfraPreventives->filter(fn ($inf) => $isAssignedToUser($inf, $tech->id))->count();

            return [
                'id' => $tech->id,
                'name' => $tech->name,
                'email' => $tech->email,
                'role_label' => $tech->role->label(),
                'active_schedules_count' => $totalInvolvedCount,
                'schedules' => $combined->all(),
            ];
        })->values()->all();

        // Jadwal & Tugas Saya (semua jenis jadwal & kegiatan aktif yang diberikan SPV kepada user yang login)
        $myWorkOrders = $user
            ? $scheduledWorkOrders->filter(fn (WorkOrder $wo) => $isAssignedToUser($wo, $user->id))
            : collect();
        $myPreventiveBts = $user
            ? $activePreventives->filter(fn (BtsPreventiveSchedule $prv) => $isAssignedToUser($prv, $user->id))
            : collect();
        $myCustomerVisits = $user
            ? $activeCustomerVisits->filter(fn (CustomerVisitSchedule $cv) => $isAssignedToUser($cv, $user->id))
            : collect();
        $myPreventiveInfra = $user
            ? $activeInfraPreventives->filter(fn (InfraPreventiveSchedule $inf) => $isAssignedToUser($inf, $user->id))
            : collect();

        $mySchedules = $user
            ? $sortSchedules(
                $myWorkOrders
                    ->map($mapWorkOrderSchedule)
                    ->concat($myPreventiveBts->map($mapPreventiveSchedule))
                    ->concat($myCustomerVisits->map($mapCustomerVisitSchedule))
                    ->concat($myPreventiveInfra->map($mapInfraPreventiveSchedule))
            )->all()
            : [];

        $myMetrics = [
            'work_orders' => $myWorkOrders->count(),
            'work_orders_in_progress' => $myWorkOrders->filter(fn (WorkOrder $wo) => $wo->status === WorkOrderStatus::InProgress)->count(),
            'work_orders_scheduled' => $myWorkOrders->filter(fn (WorkOrder $wo) => $wo->status !== WorkOrderStatus::InProgress)->count(),
            'preventive_infra' => $myPreventiveInfra->count(),
            'preventive_infra_in_progress' => $myPreventiveInfra->where('status', InfraPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
            'preventive_infra_scheduled' => $myPreventiveInfra->where('status', InfraPreventiveSchedule::STATUS_SCHEDULED)->count(),
            'preventive_bts' => $myPreventiveBts->count(),
            'preventive_bts_in_progress' => $myPreventiveBts->where('status', BtsPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
            'preventive_bts_scheduled' => $myPreventiveBts->where('status', BtsPreventiveSchedule::STATUS_SCHEDULED)->count(),
            'regular_visit' => $myCustomerVisits->count(),
            'regular_visit_in_progress' => $myCustomerVisits->where('status', CustomerVisitSchedule::STATUS_IN_PROGRESS)->count(),
            'regular_visit_scheduled' => $myCustomerVisits->where('status', CustomerVisitSchedule::STATUS_SCHEDULED)->count(),
        ];

        $woStats['my_tasks_count'] = $user && $user->isTeknisi() ? count($mySchedules) : 0;

        // 4. Customer & Network Infrastructure Stats
        $customerOverview = [
            'total' => Customer::query()->count(),
            'active' => Customer::query()->active()->count(),
            'pending_installation' => Customer::query()->where('status', CustomerStatus::PendingInstalasi)->count(),
            'fo_count' => Customer::query()->whereRaw('UPPER(lastmile) = ?', ['FO'])->count(),
            'wireless_count' => Customer::query()->whereRaw('UPPER(lastmile) = ?', ['WIRELESS'])->count(),
            'manage_service_count' => Customer::query()->where('service', 'MANAGE SERVICE')->count(),
            'non_manage_service_count' => Customer::query()->where('service', 'NON MANAGE SERVICE')->count(),
            'total_bts' => BtsBsc::query()->count(),
            'active_bts' => BtsBsc::query()->where('status', 'aktif')->count(),
        ];

        // 5. Perangkat Pelanggan (Customer Devices)
        $deviceOverview = [
            'total_devices' => CustomerDevice::query()->count(),
            'active_devices' => CustomerDevice::query()->where('category', 'aktif')->count(),
            'passive_devices' => CustomerDevice::query()->where('category', 'pasif')->count(),
            'recent_devices' => CustomerDevice::query()
                ->with('customer:id,nama_pelanggan,cid')
                ->latest('id')
                ->limit(5)
                ->get(),
        ];

        // 6. Action Alerts for SPV / Manager / Technician
        $actionAlerts = [
            'pending_approvals' => $stockStats['pending_approvals'] ?? 0,
            'waiting_verifications' => $woStats['waiting_verification'],
            'pending_continuations' => $woStats['pending_continuation'],
            'my_active_tasks' => $woStats['my_tasks_count'],
        ];

        // 7. Recent Activities (Log Aktivitas)
        $recentActivities = ActivityLog::query()
            ->latest('id')
            ->limit(6)
            ->get(['id', 'user_name', 'user_role', 'action', 'module', 'description', 'created_at']);

        return Inertia::render('Dashboard', [
            'stats' => array_merge($stockStats, [
                'total_work_orders' => $woStats['total'],
                'active_operations' => $woStats['active_operations'],
                'pending_continuation_wo' => $woStats['pending_continuation'],
                'waiting_verification_wo' => $woStats['waiting_verification'],
                'total_devices' => $deviceOverview['total_devices'],
                'my_tasks_count' => $woStats['my_tasks_count'],
            ]),
            'woStats' => $woStats,
            'recentWorkOrders' => $recentWorkOrders,
            'customerOverview' => $customerOverview,
            'deviceOverview' => $deviceOverview,
            'actionAlerts' => $actionAlerts,
            'recentActivities' => $recentActivities,
            'recentIncoming' => $reports->incoming([], 4),
            'recentOutgoing' => $reports->outgoing([], 4),
            'lowStock' => $lowStock,
            'technicianSchedules' => $technicianSchedules,
            'mySchedules' => $mySchedules,
            'myMetrics' => $myMetrics,
        ]);
    }
}
