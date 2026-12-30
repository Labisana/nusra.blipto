<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\BtsPreventiveSchedule;
use App\Models\CustomerVisitSchedule;
use App\Models\InfraPreventiveSchedule;
use App\Models\MaintenanceActivity;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TechnicianActivityController extends Controller
{
    /**
     * Halaman Rekap Kegiatan Teknisi Lapangan (SPV, Manager, dan Coordinator Technical Support per departemen).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $user->canViewRecap(),
            403,
            'Halaman Rekap Kegiatan Teknisi khusus untuk Supervisor (SPV), Manager, dan Coordinator Technical Support.',
        );

        [$deptTechIds, $departmentScope] = $this->resolveDepartmentScope($user);
        [$activities, $filters] = $this->collectActivities($request, $deptTechIds);

        // Rekap KPI Ringkasan
        $totalActivities = $activities->count();
        $completedCount = $activities->where('status', WorkOrderStatus::Completed->value)->count();
        $inProgressCount = $activities->where('status', WorkOrderStatus::InProgress->value)->count();
        $waitingVerificationCount = $activities->where('status', WorkOrderStatus::WaitingVerification->value)->count();
        $scheduledCount = $activities->where('status', WorkOrderStatus::Scheduled->value)->count();

        $durations = $activities->pluck('duration_minutes')->filter(fn ($d) => ! is_null($d));
        $avgDurationMinutes = $durations->count() > 0 ? (int) round($durations->avg()) : 0;
        $totalHours = (float) round($durations->sum() / 60, 1);

        // Performa per teknisi / coordinator yang dijadwalkan
        $allTechnicians = User::techniciansForScheduler($request->user())
            ->when($deptTechIds !== null, fn ($q) => $q->whereIn('id', $deptTechIds))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $technicianPerformance = $allTechnicians->map(function (User $tech) use ($activities) {
            $techTasks = $activities->filter(function ($a) use ($tech) {
                if ($a['assigned_technician'] && $a['assigned_technician']['id'] === $tech->id) {
                    return true;
                }
                if (! empty($a['team_technicians']) && is_array($a['team_technicians'])) {
                    return in_array($tech->id, array_column($a['team_technicians'], 'id'));
                }

                return false;
            });

            $total = $techTasks->count();
            $completed = $techTasks->where('status', WorkOrderStatus::Completed->value)->count();
            $inProgress = $techTasks->where('status', WorkOrderStatus::InProgress->value)->count();
            $durationsTech = $techTasks->pluck('duration_minutes')->filter(fn ($d) => ! is_null($d));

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
            'departmentScope' => $departmentScope,
            'filters' => $filters,
        ]);
    }

    /**
     * Export rekap kegiatan ke CSV untuk supervisor.
     */
    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless(
            $user->canViewRecap(),
            403,
            'Akses khusus Supervisor (SPV), Manager, dan Coordinator Technical Support.',
        );

        [$deptTechIds] = $this->resolveDepartmentScope($user);
        [$activities] = $this->collectActivities($request, $deptTechIds);

        $filename = 'rekap_kegiatan_teknisi_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($activities) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($handle, [
                'No',
                'Nomor Referensi / WO / Tiket',
                'Jenis Kegiatan',
                'Detail Kegiatan',
                'Pelanggan / Lokasi / Segmen',
                'CID / SID / Periode',
                'Lastmile / Kategori',
                'Cabang / Area',
                'Alamat',
                'Teknisi Utama',
                'Tim Pendamping',
                'Jadwal',
                'Waktu Mulai',
                'Waktu Selesai',
                'Durasi (Menit)',
                'Status Pengerjaan',
                'Catatan / Instruksi',
                'Ringkasan Hasil Lapangan',
                'Perangkat / Material',
                'Status Verifikasi',
                'Catatan Verifikasi',
            ]);

            $i = 1;
            foreach ($activities as $act) {
                $teamNames = ! empty($act['team_technicians'])
                    ? collect($act['team_technicians'])->pluck('name')->implode(', ')
                    : '-';

                $report = $act['latest_installation_report'] ?? null;
                $materialsSummary = '';
                if (! empty($report['materials'])) {
                    $materialsSummary = collect($report['materials'])->map(function ($m) {
                        $sn = ! empty($m['serial_numbers']) ? ' (SN: ' . implode(',', $m['serial_numbers']) . ')' : '';

                        return ($m['item_name'] ?? 'Item') . ' ' . ($m['quantity'] ?? 1) . $sn;
                    })->implode('; ');
                }

                fputcsv($handle, [
                    $i++,
                    $act['wo_number'] ?? '-',
                    $act['activity_type_label'] ?? '-',
                    $act['detail_kegiatan'] ?? '-',
                    $act['customer']['nama_pelanggan'] ?? '-',
                    $act['customer']['cid'] ?? '-',
                    $act['customer']['lastmile'] ?? '-',
                    $act['customer']['cabang'] ?? '-',
                    $act['customer']['alamat'] ?? '-',
                    $act['assigned_technician']['name'] ?? 'Belum Ditugaskan',
                    $teamNames,
                    $act['scheduled_at'] ?? '-',
                    $act['started_at'] ?? '-',
                    $act['completed_at'] ?? ($report['actual_finished_at'] ?? '-'),
                    $act['duration_minutes'] !== null ? (string) $act['duration_minutes'] : '-',
                    $act['status_label'] ?? '-',
                    $act['notes'] ?? '-',
                    $report['technical_summary'] ?? '-',
                    $materialsSummary ?: '-',
                    $report['verification_status'] ?? '-',
                    $report['verification_notes'] ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Kumpulkan & normalkan seluruh kegiatan tim teknis dari 5 sumber:
     * 1. Work Order (Instalasi / Dismantle)
     * 2. Preventive BTS/BSC
     * 3. Reguler Visit Pelanggan
     * 4. Preventive Infra FO
     * 5. Maintenance (Tiket Portego)
     *
     * @param  array<int, int>|null  $deptTechIds
     * @return array{0: Collection<int, array<string, mixed>>, 1: array<string, mixed>}
     */
    private function collectActivities(Request $request, ?array $deptTechIds): array
    {
        $period = $request->input('period', 'this_month');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $technicianId = $request->integer('technician_id');
        if ($deptTechIds !== null && $technicianId && ! in_array($technicianId, $deptTechIds, true)) {
            $technicianId = 0;
        }
        $status = $request->input('status', 'semua');
        $activityType = $request->input('activity_type', 'semua');
        $search = trim($request->string('q')->toString());

        [$startDate, $endDate] = $this->resolveDateRange($period, $dateFrom, $dateTo);

        $includeType = fn (string $type): bool => $activityType === 'semua' || $activityType === '' || $activityType === $type;

        $all = collect();

        // 1. WORK ORDER (Instalasi & Dismantle)
        if ($includeType('WORK_ORDER')) {
            $woQuery = WorkOrder::query()
                ->with([
                    'customer:id,nama_pelanggan,cid,sid,tipe_pelanggan,lastmile,cabang,alamat,kontak,status',
                    'assignedTechnician:id,name,email',
                    'creator:id,name',
                    'latestInstallationReport.submitter:id,name',
                    'latestInstallationReport.verifier:id,name',
                ])
                ->when($deptTechIds !== null, fn ($q) => $this->applyDepartmentFilter($q, $deptTechIds))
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
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('wo_number', 'like', "%{$search}%")
                            ->orWhere('notes', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn ($c) => $c->where('nama_pelanggan', 'like', "%{$search}%")->orWhere('cid', 'like', "%{$search}%")->orWhere('sid', 'like', "%{$search}%")->orWhere('alamat', 'like', "%{$search}%"))
                            ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                    });
                })
                ->orderByDesc('scheduled_at')
                ->orderByDesc('id');

            $woActivities = $woQuery->get()->map(function (WorkOrder $wo) {
                $durationMinutes = null;
                if ($wo->started_at && $wo->completed_at) {
                    $durationMinutes = $wo->started_at->diffInMinutes($wo->completed_at);
                } elseif ($wo->started_at && $wo->latestInstallationReport?->actual_finished_at) {
                    $durationMinutes = $wo->started_at->diffInMinutes(Carbon::parse($wo->latestInstallationReport->actual_finished_at));
                }

                $isDismantle = $wo->isDismantle();
                $isRequestVisit = $wo->isRequestVisit();
                $lastmile = $wo->customer?->lastmile ?? 'FO';
                $cabang = $wo->customer?->cabang;
                $detailParts = [
                    $isDismantle
                        ? 'Dismantle perangkat pelanggan'
                        : ($isRequestVisit ? 'Request Visit (Visit Berbayar)' : "Instalasi layanan {$lastmile}"),
                ];
                if ($cabang) {
                    $detailParts[] = "Area {$cabang}";
                }
                if (filled($wo->notes)) {
                    $detailParts[] = $wo->notes;
                }

                return [
                    'id' => $wo->id,
                    'uid' => 'wo-' . $wo->id,
                    'activity_type' => 'WORK_ORDER',
                    'activity_type_label' => $isDismantle
                        ? 'WO Dismantle'
                        : ($isRequestVisit ? 'WO Request Visit' : 'WO Instalasi'),
                    'activity_type_badge' => $isDismantle
                        ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/30'
                        : ($isRequestVisit
                            ? 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/30'
                            : 'bg-orange-500/15 text-orange-700 dark:text-orange-300 border border-orange-500/30'),
                    'detail_kegiatan' => implode(' · ', $detailParts),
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
                    'docx_url' => filled($wo->latestInstallationReport?->docx_path) ? "/work-orders/{$wo->id}/docx" : null,
                    'customer' => $wo->customer ? [
                        'id' => $wo->customer->id,
                        'nama_pelanggan' => $wo->customer->nama_pelanggan,
                        'cid' => $wo->customer->cid ?? $wo->customer->sid,
                        'cabang' => $wo->customer->cabang,
                        'lastmile' => $lastmile,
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
                    '_sort_at' => ($wo->completed_at ?? $wo->started_at ?? $wo->scheduled_at ?? $wo->created_at)?->timestamp ?? 0,
                ];
            });

            $all = $all->concat($woActivities);
        }

        // 2. PREVENTIVE BTS/BSC (Semua jadwal aktif & selesai, kecuali PENDING_SCHEDULE)
        if ($includeType('PREVENTIVE_BTS') && $this->statusMatchesRegular($status)) {
            $btsQuery = BtsPreventiveSchedule::query()
                ->where('status', '!=', BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE)
                ->with([
                    'btsBsc:id,nama,alamat',
                    'assignedTechnician:id,name,email',
                    'completer:id,name',
                ])
                ->when($deptTechIds !== null, fn ($q) => $this->applyDepartmentFilter($q, $deptTechIds))
                ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                    $q->where(function ($sub) use ($startDate, $endDate) {
                        $sub->whereBetween('scheduled_date', [$startDate->toDateString(), $endDate->toDateString()])
                            ->orWhereBetween('started_at', [$startDate, $endDate])
                            ->orWhereBetween('completed_at', [$startDate, $endDate]);
                    });
                })
                ->when($technicianId, fn ($q) => $q->forTechnician($technicianId))
                ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('period_month', 'like', "%{$search}%")
                            ->orWhere('notes', 'like', "%{$search}%")
                            ->orWhere('result_summary', 'like', "%{$search}%")
                            ->orWhereHas('btsBsc', fn ($b) => $b->where('nama', 'like', "%{$search}%")->orWhere('alamat', 'like', "%{$search}%"))
                            ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                    });
                })
                ->orderByDesc('scheduled_date')
                ->orderByDesc('id');

            $btsActivities = $btsQuery->get()->map(function (BtsPreventiveSchedule $s) {
                $durationMinutes = ($s->started_at && $s->completed_at)
                    ? max(1, $s->started_at->diffInMinutes($s->completed_at))
                    : null;

                $siteName = $s->btsBsc?->nama ?? 'BTS/BSC';
                $detailParts = [
                    "Preventive site {$siteName} (Visit #{$s->visit_sequence})",
                    "Periode {$s->period_month} · Minggu {$s->target_week}",
                ];
                if (filled($s->notes)) {
                    $detailParts[] = $s->notes;
                }

                $hasReport = $s->status === BtsPreventiveSchedule::STATUS_COMPLETED
                    || filled($s->result_summary)
                    || ! empty($s->attachments);

                return [
                    'id' => $s->id,
                    'uid' => 'bts-' . $s->id,
                    'activity_type' => 'PREVENTIVE_BTS',
                    'activity_type_label' => 'Preventive BTS/BSC',
                    'activity_type_badge' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30',
                    'detail_kegiatan' => implode(' · ', $detailParts),
                    'wo_number' => $s->reference_code,
                    'status' => $s->status,
                    'status_label' => $s->statusLabel(),
                    'badge_class' => $s->badgeClass(),
                    'scheduled_at' => $s->scheduled_date?->format('Y-m-d'),
                    'started_at' => $s->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $s->completed_at?->format('Y-m-d H:i'),
                    'duration_minutes' => $durationMinutes,
                    'duration_formatted' => $this->formatDuration($durationMinutes),
                    'notes' => $s->notes,
                    'docx_url' => filled($s->docx_path) ? "/bts-bsc/preventive/{$s->id}/docx" : null,
                    'customer' => [
                        'id' => $s->bts_bsc_id,
                        'nama_pelanggan' => "{$siteName} (Visit #{$s->visit_sequence})",
                        'cid' => $s->period_month,
                        'cabang' => 'BTS/BSC',
                        'lastmile' => 'PREVENTIVE BTS',
                        'alamat' => $s->btsBsc?->alamat,
                        'kontak' => null,
                    ],
                    'assigned_technician' => $s->assignedTechnician ? [
                        'id' => $s->assignedTechnician->id,
                        'name' => $s->assignedTechnician->name,
                        'email' => $s->assignedTechnician->email,
                    ] : null,
                    'team_technicians' => $s->team_technicians,
                    'warehouse_outgoing_items' => [],
                    'latest_installation_report' => $hasReport ? [
                        'id' => $s->id,
                        'actual_finished_at' => $s->completed_at?->toIso8601String(),
                        'technical_summary' => $s->result_summary ?: 'Preventive rutin BTS/BSC telah diselesaikan.',
                        'attachments' => $s->attachments ?? [],
                        'materials' => [],
                        'network_details' => null,
                        'verification_status' => 'APPROVED',
                        'verification_notes' => 'Preventive rutin BTS/BSC.',
                        'verifier' => $s->completer ? ['name' => $s->completer->name] : null,
                        'verified_at' => $s->completed_at?->toIso8601String(),
                    ] : null,
                    '_sort_at' => ($s->completed_at ?? $s->started_at ?? $s->scheduled_date ?? $s->created_at)?->timestamp ?? 0,
                ];
            });

            $all = $all->concat($btsActivities);
        }

        // 3. REGULER VISIT PELANGGAN
        if ($includeType('REGULER_VISIT') && $this->statusMatchesRegular($status)) {
            $visitQuery = CustomerVisitSchedule::query()
                ->where('status', '!=', CustomerVisitSchedule::STATUS_PENDING_SCHEDULE)
                ->with([
                    'customer:id,nama_pelanggan,cid,sid,cabang,lastmile,alamat,kontak',
                    'assignedTechnician:id,name,email',
                    'completer:id,name',
                ])
                ->when($deptTechIds !== null, fn ($q) => $this->applyDepartmentFilter($q, $deptTechIds))
                ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                    $q->where(function ($sub) use ($startDate, $endDate) {
                        $sub->whereBetween('scheduled_date', [$startDate->toDateString(), $endDate->toDateString()])
                            ->orWhereBetween('started_at', [$startDate, $endDate])
                            ->orWhereBetween('completed_at', [$startDate, $endDate]);
                    });
                })
                ->when($technicianId, fn ($q) => $q->forTechnician($technicianId))
                ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('period_month', 'like', "%{$search}%")
                            ->orWhere('notes', 'like', "%{$search}%")
                            ->orWhere('result_summary', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn ($c) => $c->where('nama_pelanggan', 'like', "%{$search}%")->orWhere('cid', 'like', "%{$search}%")->orWhere('sid', 'like', "%{$search}%")->orWhere('alamat', 'like', "%{$search}%"))
                            ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                    });
                })
                ->orderByDesc('scheduled_date')
                ->orderByDesc('id');

            $visitActivities = $visitQuery->get()->map(function (CustomerVisitSchedule $v) {
                $durationMinutes = ($v->started_at && $v->completed_at)
                    ? max(1, $v->started_at->diffInMinutes($v->completed_at))
                    : null;

                $detailParts = [
                    "Kunjungan rutin pelanggan ({$v->cycleLabel()})",
                    "Periode {$v->period_month} · Minggu {$v->target_week}",
                ];
                if (filled($v->notes)) {
                    $detailParts[] = $v->notes;
                }

                $hasReport = $v->status === CustomerVisitSchedule::STATUS_COMPLETED || filled($v->result_summary);

                return [
                    'id' => $v->id,
                    'uid' => 'visit-' . $v->id,
                    'activity_type' => 'REGULER_VISIT',
                    'activity_type_label' => 'Reguler Visit',
                    'activity_type_badge' => 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/30',
                    'detail_kegiatan' => implode(' · ', $detailParts),
                    'wo_number' => $v->reference_code,
                    'status' => $v->status,
                    'status_label' => $v->statusLabel(),
                    'badge_class' => $v->badgeClass(),
                    'scheduled_at' => $v->scheduled_date?->format('Y-m-d'),
                    'started_at' => $v->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $v->completed_at?->format('Y-m-d H:i'),
                    'duration_minutes' => $durationMinutes,
                    'duration_formatted' => $this->formatDuration($durationMinutes),
                    'notes' => $v->notes,
                    'docx_url' => filled($v->docx_path) ? "/work-orders/customer-visits/{$v->id}/docx" : null,
                    'customer' => $v->customer ? [
                        'id' => $v->customer->id,
                        'nama_pelanggan' => $v->customer->nama_pelanggan,
                        'cid' => $v->customer->cid ?? $v->customer->sid,
                        'cabang' => $v->customer->cabang,
                        'lastmile' => $v->customer->lastmile ?? 'FO',
                        'alamat' => $v->customer->alamat,
                        'kontak' => $v->customer->kontak,
                    ] : null,
                    'assigned_technician' => $v->assignedTechnician ? [
                        'id' => $v->assignedTechnician->id,
                        'name' => $v->assignedTechnician->name,
                        'email' => $v->assignedTechnician->email,
                    ] : null,
                    'team_technicians' => $v->team_technicians,
                    'warehouse_outgoing_items' => [],
                    'latest_installation_report' => $hasReport ? [
                        'id' => $v->id,
                        'actual_finished_at' => $v->completed_at?->toIso8601String(),
                        'technical_summary' => $v->result_summary ?: 'Reguler visit pelanggan selesai dilakukan.',
                        'attachments' => [],
                        'materials' => [],
                        'network_details' => null,
                        'verification_status' => 'APPROVED',
                        'verification_notes' => 'Reguler visit pelanggan ' . $v->cycleLabel() . '.',
                        'verifier' => $v->completer ? ['name' => $v->completer->name] : null,
                        'verified_at' => $v->completed_at?->toIso8601String(),
                    ] : null,
                    '_sort_at' => ($v->completed_at ?? $v->started_at ?? $v->scheduled_date ?? $v->created_at)?->timestamp ?? 0,
                ];
            });

            $all = $all->concat($visitActivities);
        }

        // 4. PREVENTIVE INFRA FO
        if ($includeType('PREVENTIVE_INFRA') && $this->statusMatchesRegular($status)) {
            $infraQuery = InfraPreventiveSchedule::query()
                ->where('status', '!=', InfraPreventiveSchedule::STATUS_PENDING_SCHEDULE)
                ->with([
                    'segment:id,segmen_id,nama_segmen,area_kota,klasifikasi,letak_kabel,jumlah_core,panjang_kabel',
                    'assignedTechnician:id,name,email',
                    'completer:id,name',
                ])
                ->when($deptTechIds !== null, fn ($q) => $this->applyDepartmentFilter($q, $deptTechIds))
                ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                    $q->where(function ($sub) use ($startDate, $endDate) {
                        $sub->whereBetween('scheduled_date', [$startDate->toDateString(), $endDate->toDateString()])
                            ->orWhereBetween('started_at', [$startDate, $endDate])
                            ->orWhereBetween('completed_at', [$startDate, $endDate]);
                    });
                })
                ->when($technicianId, fn ($q) => $q->forTechnician($technicianId))
                ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('period_month', 'like', "%{$search}%")
                            ->orWhere('notes', 'like', "%{$search}%")
                            ->orWhere('result_summary', 'like', "%{$search}%")
                            ->orWhereHas('segment', fn ($s) => $s->where('nama_segmen', 'like', "%{$search}%")->orWhere('segmen_id', 'like', "%{$search}%")->orWhere('area_kota', 'like', "%{$search}%"))
                            ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                    });
                })
                ->orderByDesc('scheduled_date')
                ->orderByDesc('id');

            $infraActivities = $infraQuery->get()->map(function (InfraPreventiveSchedule $inf) {
                $durationMinutes = ($inf->started_at && $inf->completed_at)
                    ? max(1, $inf->started_at->diffInMinutes($inf->completed_at))
                    : null;

                $seg = $inf->segment;
                $segName = $seg?->nama_segmen ?? 'Segmen FO';
                $detailParts = [
                    "Patroli Infra FO {$segName} (Visit #{$inf->visit_sequence}/{$inf->monthly_quota})",
                    "Periode {$inf->period_month} · Minggu {$inf->target_week}",
                ];
                if (filled($inf->notes)) {
                    $detailParts[] = $inf->notes;
                }

                $segSpecs = $seg
                    ? implode(' · ', array_filter([
                        $seg->area_kota,
                        $seg->letak_kabel,
                        $seg->jumlah_core ? "{$seg->jumlah_core} Core" : null,
                        $seg->panjang_kabel ? "{$seg->panjang_kabel} m" : null,
                    ]))
                    : null;

                $hasReport = $inf->status === InfraPreventiveSchedule::STATUS_COMPLETED || filled($inf->result_summary);

                return [
                    'id' => $inf->id,
                    'uid' => 'infra-' . $inf->id,
                    'activity_type' => 'PREVENTIVE_INFRA',
                    'activity_type_label' => 'Preventive Infra FO',
                    'activity_type_badge' => 'bg-teal-500/15 text-teal-700 dark:text-teal-300 border border-teal-500/30',
                    'detail_kegiatan' => implode(' · ', $detailParts),
                    'wo_number' => $inf->reference_code,
                    'status' => $inf->status,
                    'status_label' => $inf->statusLabel(),
                    'badge_class' => $inf->badgeClass(),
                    'scheduled_at' => $inf->scheduled_date?->format('Y-m-d'),
                    'started_at' => $inf->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $inf->completed_at?->format('Y-m-d H:i'),
                    'duration_minutes' => $durationMinutes,
                    'duration_formatted' => $this->formatDuration($durationMinutes),
                    'notes' => $inf->notes,
                    'docx_url' => filled($inf->docx_path) ? "/work-orders/infra-preventive/{$inf->id}/docx" : null,
                    'customer' => [
                        'id' => $inf->fiber_optic_segment_id,
                        'nama_pelanggan' => $segName,
                        'cid' => $seg?->segmen_id ?? $inf->period_month,
                        'cabang' => $seg?->area_kota ?? 'Infra FO',
                        'lastmile' => strtoupper($seg?->klasifikasi ?? 'INFRA FO'),
                        'alamat' => $segSpecs,
                        'kontak' => null,
                    ],
                    'assigned_technician' => $inf->assignedTechnician ? [
                        'id' => $inf->assignedTechnician->id,
                        'name' => $inf->assignedTechnician->name,
                        'email' => $inf->assignedTechnician->email,
                    ] : null,
                    'team_technicians' => $inf->team_technicians,
                    'warehouse_outgoing_items' => [],
                    'latest_installation_report' => $hasReport ? [
                        'id' => $inf->id,
                        'actual_finished_at' => $inf->completed_at?->toIso8601String(),
                        'technical_summary' => $inf->result_summary ?: 'Patroli & preventive infrastruktur FO selesai dikerjakan.',
                        'attachments' => [],
                        'materials' => [],
                        'network_details' => null,
                        'verification_status' => 'APPROVED',
                        'verification_notes' => 'Preventive infrastruktur Fiber Optik.',
                        'verifier' => $inf->completer ? ['name' => $inf->completer->name] : null,
                        'verified_at' => $inf->completed_at?->toIso8601String(),
                    ] : null,
                    '_sort_at' => ($inf->completed_at ?? $inf->started_at ?? $inf->scheduled_date ?? $inf->created_at)?->timestamp ?? 0,
                ];
            });

            $all = $all->concat($infraActivities);
        }

        // 5. MAINTENANCE (Tiket Portego)
        if ($includeType('MAINTENANCE') && $this->statusMatchesRegular($status)) {
            $maintQuery = MaintenanceActivity::query()
                ->with([
                    'customer:id,nama_pelanggan,cid,sid,cabang,lastmile,alamat,kontak',
                    'assignedTechnician:id,name,email',
                    'completer:id,name',
                ])
                ->when($deptTechIds !== null, fn ($q) => $this->applyDepartmentFilter($q, $deptTechIds))
                ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                    $q->where(function ($sub) use ($startDate, $endDate) {
                        $sub->whereBetween('scheduled_date', [$startDate->toDateString(), $endDate->toDateString()])
                            ->orWhereBetween('started_at', [$startDate, $endDate])
                            ->orWhereBetween('completed_at', [$startDate, $endDate])
                            ->orWhereBetween('created_at', [$startDate, $endDate]);
                    });
                })
                ->when($technicianId, function ($q) use ($technicianId) {
                    $q->where(function ($sub) use ($technicianId) {
                        $sub->where('assigned_technician_id', $technicianId)
                            ->orWhereJsonContains('team_technician_ids', $technicianId);
                    });
                })
                ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('ticket_number', 'like', "%{$search}%")
                            ->orWhere('subject', 'like', "%{$search}%")
                            ->orWhere('customer_name', 'like', "%{$search}%")
                            ->orWhere('sid', 'like', "%{$search}%")
                            ->orWhere('notes', 'like', "%{$search}%")
                            ->orWhere('result_summary', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn ($c) => $c->where('nama_pelanggan', 'like', "%{$search}%")->orWhere('cid', 'like', "%{$search}%")->orWhere('alamat', 'like', "%{$search}%"))
                            ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                    });
                })
                ->orderByDesc('scheduled_date')
                ->orderByDesc('id');

            $maintActivities = $maintQuery->get()->map(function (MaintenanceActivity $m) {
                $durationMinutes = ($m->started_at && $m->completed_at)
                    ? max(1, $m->started_at->diffInMinutes($m->completed_at))
                    : null;

                $ticketNo = filled($m->ticket_number)
                    ? '#' . ltrim((string) $m->ticket_number, '#')
                    : "MNT-{$m->id}";

                $detailParts = [
                    filled($m->subject) ? $m->subject : 'Penanganan gangguan / maintenance pelanggan',
                ];
                if (filled($m->notes)) {
                    $detailParts[] = $m->notes;
                }

                $reportData = is_array($m->report_data) ? $m->report_data : [];
                $newDevices = collect($reportData['new_devices'] ?? [])
                    ->filter(fn ($d) => is_array($d) && filled($d['name'] ?? $d['item_name'] ?? null))
                    ->map(fn ($d) => [
                        'item_id' => $d['item_id'] ?? '',
                        'item_name' => (string) ($d['item_name'] ?? $d['name'] ?? 'Perangkat'),
                        'quantity' => (int) ($d['qty'] ?? $d['quantity'] ?? 1),
                        'serial_numbers' => ! empty($d['sn']) ? [(string) $d['sn']] : [],
                    ])
                    ->values()
                    ->all();

                $summaryText = $m->result_summary
                    ?: ($reportData['action_taken'] ?? $reportData['conclusion'] ?? null);

                $hasReport = $m->status === MaintenanceActivity::STATUS_COMPLETED
                    || filled($summaryText)
                    || ! empty($newDevices);

                return [
                    'id' => $m->id,
                    'uid' => 'maint-' . $m->id,
                    'activity_type' => 'MAINTENANCE',
                    'activity_type_label' => 'Maintenance',
                    'activity_type_badge' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30',
                    'detail_kegiatan' => implode(' · ', $detailParts),
                    'wo_number' => $ticketNo,
                    'status' => $m->status,
                    'status_label' => $m->statusLabel(),
                    'badge_class' => $m->badgeClass(),
                    'scheduled_at' => $m->scheduled_date?->format('Y-m-d'),
                    'started_at' => $m->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $m->completed_at?->format('Y-m-d H:i'),
                    'duration_minutes' => $durationMinutes,
                    'duration_formatted' => $this->formatDuration($durationMinutes),
                    'notes' => $m->notes,
                    'docx_url' => filled($m->docx_path) ? "/work-orders/maintenance/{$m->id}/docx" : null,
                    'customer' => [
                        'id' => $m->customer?->id ?? 0,
                        'nama_pelanggan' => $m->customer?->nama_pelanggan ?? $m->customer_name ?? 'Pelanggan',
                        'cid' => $m->sid ?? $m->customer?->sid ?? $m->customer?->cid,
                        'cabang' => $m->customer?->cabang ?? 'Maintenance',
                        'lastmile' => $m->customer?->lastmile ?? 'MAINTENANCE',
                        'alamat' => $m->customer?->alamat,
                        'kontak' => $m->customer?->kontak,
                    ],
                    'assigned_technician' => $m->assignedTechnician ? [
                        'id' => $m->assignedTechnician->id,
                        'name' => $m->assignedTechnician->name,
                        'email' => $m->assignedTechnician->email,
                    ] : null,
                    'team_technicians' => $m->team_technicians,
                    'warehouse_outgoing_items' => [],
                    'latest_installation_report' => $hasReport ? [
                        'id' => $m->id,
                        'actual_finished_at' => $m->completed_at?->toIso8601String(),
                        'technical_summary' => $summaryText ?: 'Penanganan maintenance selesai dikerjakan.',
                        'attachments' => [],
                        'materials' => $newDevices,
                        'network_details' => null,
                        'verification_status' => 'APPROVED',
                        'verification_notes' => 'Maintenance tiket ' . $ticketNo . '.',
                        'verifier' => $m->completer ? ['name' => $m->completer->name] : null,
                        'verified_at' => $m->completed_at?->toIso8601String(),
                    ] : null,
                    '_sort_at' => ($m->completed_at ?? $m->started_at ?? $m->scheduled_date ?? $m->created_at)?->timestamp ?? 0,
                ];
            });

            $all = $all->concat($maintActivities);
        }

        $activities = $all
            ->sortByDesc('_sort_at')
            ->values();

        $filters = [
            'period' => $period,
            'date_from' => $startDate?->format('Y-m-d') ?? $dateFrom,
            'date_to' => $endDate?->format('Y-m-d') ?? $dateTo,
            'technician_id' => $technicianId ?: null,
            'status' => $status,
            'activity_type' => $activityType,
            'q' => $search,
        ];

        return [$activities, $filters];
    }

    private function statusMatchesRegular(string $status): bool
    {
        return in_array($status, [
            '',
            'semua',
            WorkOrderStatus::Scheduled->value,
            WorkOrderStatus::InProgress->value,
            WorkOrderStatus::WaitingVerification->value,
            'WAITING_VALIDATION',
            WorkOrderStatus::Completed->value,
        ], true);
    }

    private function resolveDateRange(string $period, ?string $dateFrom, ?string $dateTo): array
    {
        return match ($period) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'last_7_days' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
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

    /**
     * Untuk Coordinator Technical Support, batasi rekap hanya ke teknisi pada departemen / sub bagian yang sama.
     *
     * @return array{0: array<int, int>|null, 1: string|null}
     */
    private function resolveDepartmentScope(User $user): array
    {
        if (! $user->isCoordinatorTs()) {
            return [null, null];
        }

        $query = User::query()->whereIn('role', Role::technicianRoles());
        $label = null;

        if (filled($user->sub_division)) {
            $query->where('sub_division', $user->sub_division);
            if (filled($user->division)) {
                $query->where('division', $user->division);
                $label = "{$user->division} · {$user->sub_division}";
            } else {
                $label = $user->sub_division;
            }
        } elseif (filled($user->division)) {
            $query->where('division', $user->division);
            $label = $user->division;
        } else {
            return [[(int) $user->id], 'Departemen belum diatur'];
        }

        $ids = $query->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! in_array((int) $user->id, $ids, true)) {
            $ids[] = (int) $user->id;
        }

        return [$ids, $label];
    }

    /**
     * Terapkan filter departemen pada query WorkOrder / BtsPreventiveSchedule.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  array<int, int>  $deptTechIds
     */
    private function applyDepartmentFilter($query, array $deptTechIds): void
    {
        if ($deptTechIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($sub) use ($deptTechIds): void {
            $sub->whereIn('assigned_technician_id', $deptTechIds);
            foreach ($deptTechIds as $tid) {
                $sub->orWhereJsonContains('team_technician_ids', $tid);
            }
        });
    }
}
