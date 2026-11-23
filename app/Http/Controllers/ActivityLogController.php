<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(
            $request->user()->canViewActivityLogs(),
            403,
            'Hanya SPV dan Manager yang memiliki akses ke Log Aktivitas.',
        );

        $q = $request->string('q')->toString();
        $module = $request->string('module')->toString();
        $action = $request->string('action')->toString();
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $logs = ActivityLog::query()
            ->with('user')
            ->search($q)
            ->module($module)
            ->action($action)
            ->betweenDates($startDate, $endDate)
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total_logs' => ActivityLog::query()->count(),
            'today_logs' => ActivityLog::query()->whereDate('created_at', today())->count(),
            'total_approvals' => ActivityLog::query()->whereIn('action', ['APPROVE', 'REJECT'])->count(),
            'total_work_orders' => ActivityLog::query()->where('module', 'work_order')->count(),
        ];

        $modules = [
            ['value' => 'work_order', 'label' => 'Work Order'],
            ['value' => 'barang_keluar', 'label' => 'Barang Keluar'],
            ['value' => 'barang_masuk', 'label' => 'Barang Masuk'],
            ['value' => 'pelanggan', 'label' => 'Pelanggan'],
            ['value' => 'stok', 'label' => 'Stok Barang'],
            ['value' => 'pengguna', 'label' => 'Pengguna'],
        ];

        $actions = [
            ['value' => 'CREATE', 'label' => 'Tambah / Buat'],
            ['value' => 'UPDATE', 'label' => 'Perbarui / Ubah'],
            ['value' => 'DELETE', 'label' => 'Hapus'],
            ['value' => 'APPROVE', 'label' => 'Persetujuan (Approve)'],
            ['value' => 'REJECT', 'label' => 'Penolakan (Reject)'],
            ['value' => 'SCHEDULE', 'label' => 'Penjadwalan (Schedule)'],
            ['value' => 'START', 'label' => 'Mulai Kerja (Start)'],
            ['value' => 'SUBMIT_REPORT', 'label' => 'Kirim Laporan (Report)'],
        ];

        return Inertia::render('activity-logs/Index', [
            'logs' => $logs,
            'stats' => $stats,
            'modules' => $modules,
            'actions' => $actions,
            'filters' => [
                'q' => $q,
                'module' => $module,
                'action' => $action,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }
}
