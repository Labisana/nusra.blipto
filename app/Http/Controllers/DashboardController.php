<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Enums\WorkOrderStatus;
use App\Models\ActivityLog;
use App\Models\BtsBsc;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Item;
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

        // 2. Work Order Stats
        $woStats = [
            'total' => WorkOrder::query()->count(),
            'pending_schedule' => WorkOrder::query()->pendingSchedule()->count(),
            'scheduled' => WorkOrder::query()->scheduled()->count(),
            'in_progress' => WorkOrder::query()->inProgress()->count(),
            'pending_continuation' => WorkOrder::query()->pendingContinuation()->count(),
            'waiting_verification' => WorkOrder::query()->waitingVerification()->count(),
            'completed' => WorkOrder::query()->completed()->count(),
            'active_operations' => WorkOrder::query()->whereIn('status', [
                WorkOrderStatus::Scheduled,
                WorkOrderStatus::InProgress,
                WorkOrderStatus::PendingContinuation,
                WorkOrderStatus::WaitingVerification,
            ])->count(),
            'my_tasks_count' => $user && $user->isTeknisi()
                ? WorkOrder::query()->forTechnician($user->id)->whereNotIn('status', [
                    WorkOrderStatus::Completed,
                    WorkOrderStatus::Cancelled,
                ])->count()
                : 0,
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
        ]);
    }
}
