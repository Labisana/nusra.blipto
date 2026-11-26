<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TechnicianActivityController extends Controller
{
    /**
     * Halaman Rekap Kegiatan Teknisi Lapangan (Khusus Supervisor / SPV).
     */
    public function index(Request $request): Response
    {
        abort_unless(
            $request->user()->isSpv() || $request->user()->isManager(),
            403,
            'Halaman Rekap Kegiatan Teknisi khusus untuk Supervisor (SPV) dan Manager.',
        );

        $period = $request->input('period', 'this_month');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $technicianId = $request->integer('technician_id');
        $status = $request->input('status', 'semua');
        $search = $request->string('q')->toString();

        // Tentukan rentang tanggal berdasarkan filter period
        [$startDate, $endDate] = $this->resolveDateRange($period, $dateFrom, $dateTo);

        $query = WorkOrder::query()
            ->with([
                'customer:id,nama_pelanggan,cid,tipe_pelanggan,lastmile,cabang,alamat,kontak,status',
                'assignedTechnician:id,name,email',
                'creator:id,name',
                'latestInstallationReport.submitter:id,name',
                'latestInstallationReport.verifier:id,name',
            ])
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->where(function ($sub) use ($startDate, $endDate) {
                    $sub->whereBetween('scheduled_at', [$startDate, $endDate])
                        ->orWhereBetween('started_at', [$startDate, $endDate])
                        ->orWhereBetween('completed_at', [$startDate, $endDate])
                        ->orWhereBetween('created_at', [$startDate, $endDate]);
                });
            })
            ->when($technicianId, fn ($q) => $q->forTechnician($technicianId))
            ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('wo_number', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('nama_pelanggan', 'like', "%{$search}%")->orWhere('cid', 'like', "%{$search}%")->orWhere('alamat', 'like', "%{$search}%"))
                        ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id');

        $activities = $query->get()->map(function (WorkOrder $wo) {
            $durationMinutes = null;
            if ($wo->started_at && $wo->completed_at) {
                $durationMinutes = $wo->started_at->diffInMinutes($wo->completed_at);
            } elseif ($wo->started_at && $wo->latestInstallationReport?->actual_finished_at) {
                $durationMinutes = $wo->started_at->diffInMinutes(Carbon::parse($wo->latestInstallationReport->actual_finished_at));
            }

            return [
                'id' => $wo->id,
                'wo_number' => $wo->wo_number,
                'status' => $wo->status->value,
                'status_label' => $wo->status->label(),
                'badge_class' => $wo->status->badgeClass(),
                'scheduled_at' => $wo->scheduled_at?->format('Y-m-d H:i'),
                'started_at' => $wo->started_at?->format('Y-m-d H:i'),
                'completed_at' => $wo->completed_at?->format('Y-m-d H:i'),
                'duration_minutes' => $durationMinutes,
                'duration_formatted' => $this->formatDuration($durationMinutes),
                'notes' => $wo->notes,
                'customer' => $wo->customer ? [
                    'id' => $wo->customer->id,
                    'nama_pelanggan' => $wo->customer->nama_pelanggan,
                    'cid' => $wo->customer->cid,
                    'cabang' => $wo->customer->cabang,
                    'lastmile' => $wo->customer->lastmile ?? 'FO',
                    'alamat' => $wo->customer->alamat,
                    'kontak' => $wo->customer->kontak,
                ] : null,
                'assigned_technician' => $wo->assignedTechnician ? [
                    'id' => $wo->assignedTechnician->id,
                    'name' => $wo->assignedTechnician->name,
                    'email' => $wo->assignedTechnician->email,
                ] : null,
                'team_technicians' => $wo->team_technicians,
                'warehouse_outgoing_items' => $wo->warehouse_outgoing_items,
                'latest_installation_report' => $wo->latestInstallationReport ? [
                    'id' => $wo->latestInstallationReport->id,
                    'actual_finished_at' => $wo->latestInstallationReport->actual_finished_at,
                    'technical_summary' => $wo->latestInstallationReport->technical_summary,
                    'attachments' => $wo->latestInstallationReport->attachments ?? [],
                    'materials' => $wo->latestInstallationReport->materials ?? [],
                    'network_details' => $wo->latestInstallationReport->network_details ?? null,
                    'verification_status' => $wo->latestInstallationReport->verification_status,
                    'verification_notes' => $wo->latestInstallationReport->verification_notes,
                    'verifier' => $wo->latestInstallationReport->verifier ? [
                        'name' => $wo->latestInstallationReport->verifier->name,
                    ] : null,
                    'verified_at' => $wo->latestInstallationReport->verified_at,
                ] : null,
            ];
        });

        // Rekap KPI Ringkasan
        $totalActivities = $activities->count();
        $completedCount = $activities->where('status', WorkOrderStatus::Completed->value)->count();
        $inProgressCount = $activities->where('status', WorkOrderStatus::InProgress->value)->count();
        $waitingVerificationCount = $activities->where('status', WorkOrderStatus::WaitingVerification->value)->count();
        $scheduledCount = $activities->where('status', WorkOrderStatus::Scheduled->value)->count();

        $durations = $activities->pluck('duration_minutes')->filter(fn ($d) => !is_null($d));
        $avgDurationMinutes = $durations->count() > 0 ? (int) round($durations->avg()) : 0;
        $totalHours = (float) round($durations->sum() / 60, 1);

        // Performa per teknisi
        $allTechnicians = User::query()
            ->whereIn('role', Role::technicianRoles())
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $technicianPerformance = $allTechnicians->map(function (User $tech) use ($activities) {
            $techTasks = $activities->filter(function ($a) use ($tech) {
                if ($a['assigned_technician'] && $a['assigned_technician']['id'] === $tech->id) {
                    return true;
                }
                if (!empty($a['team_technicians']) && is_array($a['team_technicians'])) {
                    return in_array($tech->id, array_column($a['team_technicians'], 'id'));
                }
                return false;
            });

            $total = $techTasks->count();
            $completed = $techTasks->where('status', WorkOrderStatus::Completed->value)->count();
            $inProgress = $techTasks->where('status', WorkOrderStatus::InProgress->value)->count();
            $durationsTech = $techTasks->pluck('duration_minutes')->filter(fn ($d) => !is_null($d));

            return [
                'id' => $tech->id,
                'name' => $tech->name,
                'email' => $tech->email,
                'total_tasks' => $total,
                'completed_tasks' => $completed,
                'in_progress_tasks' => $inProgress,
                'completion_rate' => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
                'avg_duration' => $this->formatDuration($durationsTech->count() > 0 ? (int) round($durationsTech->avg()) : null),
            ];
        });

        return Inertia::render('work-orders/TechnicianRecap', [
            'activities' => $activities,
            'kpi' => [
                'total' => $totalActivities,
                'completed' => $completedCount,
                'in_progress' => $inProgressCount,
                'waiting_verification' => $waitingVerificationCount,
                'scheduled' => $scheduledCount,
                'avg_duration_formatted' => $this->formatDuration($avgDurationMinutes),
                'total_hours' => $totalHours,
            ],
            'technicians' => $allTechnicians,
            'technicianPerformance' => $technicianPerformance,
            'filters' => [
                'period' => $period,
                'date_from' => $startDate?->format('Y-m-d') ?? $dateFrom,
                'date_to' => $endDate?->format('Y-m-d') ?? $dateTo,
                'technician_id' => $technicianId ?: null,
                'status' => $status,
                'q' => $search,
            ],
        ]);
    }

    /**
     * Export rekap kegiatan ke CSV untuk supervisor.
     */
    public function export(Request $request): StreamedResponse
    {
        abort_unless(
            $request->user()->isSpv() || $request->user()->isManager(),
            403,
            'Akses khusus Supervisor (SPV) dan Manager.',
        );

        $period = $request->input('period', 'this_month');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $technicianId = $request->integer('technician_id');
        $status = $request->input('status', 'semua');
        $search = $request->string('q')->toString();

        [$startDate, $endDate] = $this->resolveDateRange($period, $dateFrom, $dateTo);

        $workOrders = WorkOrder::query()
            ->with([
                'customer',
                'assignedTechnician',
                'latestInstallationReport.submitter',
                'latestInstallationReport.verifier',
            ])
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->where(function ($sub) use ($startDate, $endDate) {
                    $sub->whereBetween('scheduled_at', [$startDate, $endDate])
                        ->orWhereBetween('started_at', [$startDate, $endDate])
                        ->orWhereBetween('completed_at', [$startDate, $endDate])
                        ->orWhereBetween('created_at', [$startDate, $endDate]);
                });
            })
            ->when($technicianId, fn ($q) => $q->forTechnician($technicianId))
            ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('wo_number', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('nama_pelanggan', 'like', "%{$search}%")->orWhere('cid', 'like', "%{$search}%"))
                        ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('scheduled_at')
            ->get();

        $filename = 'rekap_kegiatan_teknisi_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($workOrders) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($handle, [
                'No',
                'Nomor Work Order',
                'Pelanggan',
                'CID',
                'Lastmile',
                'Cabang',
                'Alamat',
                'Teknisi Utama',
                'Tim Pendamping',
                'Jadwal Instalasi',
                'Waktu Mulai',
                'Waktu Selesai',
                'Durasi (Menit)',
                'Status Pengerjaan',
                'Ringkasan Lapangan',
                'Perangkat Terpasang (Aktif/Pasif)',
                'Status Verifikasi SPV',
                'Catatan Verifikasi',
            ]);

            $i = 1;
            foreach ($workOrders as $wo) {
                $duration = '';
                if ($wo->started_at && $wo->completed_at) {
                    $duration = (string) $wo->started_at->diffInMinutes($wo->completed_at);
                } elseif ($wo->started_at && $wo->latestInstallationReport?->actual_finished_at) {
                    $duration = (string) $wo->started_at->diffInMinutes(Carbon::parse($wo->latestInstallationReport->actual_finished_at));
                }

                $teamNames = !empty($wo->team_technician_ids)
                    ? User::whereIn('id', $wo->team_technician_ids)->pluck('name')->implode(', ')
                    : '-';

                $materialsSummary = '';
                if (!empty($wo->latestInstallationReport?->materials)) {
                    $materialsSummary = collect($wo->latestInstallationReport->materials)->map(function ($m) {
                        $sn = !empty($m['serial_numbers']) ? ' (SN: ' . implode(',', $m['serial_numbers']) . ')' : '';
                        return ($m['item_name'] ?? 'Item') . ' ' . ($m['quantity'] ?? 1) . $sn;
                    })->implode('; ');
                }

                fputcsv($handle, [
                    $i++,
                    $wo->wo_number,
                    $wo->customer?->nama_pelanggan ?? '-',
                    $wo->customer?->cid ?? '-',
                    $wo->customer?->lastmile ?? 'FO',
                    $wo->customer?->cabang ?? '-',
                    $wo->customer?->alamat ?? '-',
                    $wo->assignedTechnician?->name ?? 'Belum Ditugaskan',
                    $teamNames,
                    $wo->scheduled_at ? $wo->scheduled_at->format('Y-m-d H:i') : '-',
                    $wo->started_at ? $wo->started_at->format('Y-m-d H:i') : '-',
                    $wo->completed_at ? $wo->completed_at->format('Y-m-d H:i') : ($wo->latestInstallationReport?->actual_finished_at ? Carbon::parse($wo->latestInstallationReport->actual_finished_at)->format('Y-m-d H:i') : '-'),
                    $duration ?: '-',
                    $wo->status->label(),
                    $wo->latestInstallationReport?->technical_summary ?? '-',
                    $materialsSummary ?: '-',
                    $wo->latestInstallationReport?->verification_status ?? '-',
                    $wo->latestInstallationReport?->verification_notes ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function resolveDateRange(string $period, ?string $dateFrom, ?string $dateTo): array
    {
        return match ($period) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'this_week' => [now()->startOfWeek(), now()->endOfWeek()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            'custom' => [
                $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : null,
                $dateTo ? Carbon::parse($dateTo)->endOfDay() : null,
            ],
            default => [null, null], // 'all'
        };
    }

    private function formatDuration(?int $minutes): string
    {
        if (is_null($minutes) || $minutes <= 0) {
            return '-';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0 && $remainingMinutes > 0) {
            return "{$hours}j {$remainingMinutes}m";
        } elseif ($hours > 0) {
            return "{$hours} jam";
        }

        return "{$minutes} menit";
    }
}
