<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\BtsBsc;
use App\Models\BtsPreventiveSchedule;
use App\Models\Customer;
use App\Models\CustomerVisitSchedule;
use App\Models\InfraPreventiveSchedule;
use App\Models\Item;
use App\Models\MaintenanceActivity;
use App\Models\User;
use App\Services\BtsPreventiveService;
use App\Services\CustomerVisitService;
use App\Services\InfraPreventiveService;
use App\Services\PortegoTicketingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RegularActivityController extends Controller
{
    /**
     * Halaman Reguler Activity di bawah menu Work Order.
     * Menampilkan jadwal preventive BTS/BSC, regular visit pelanggan, dan preventive infra FO.
     */
    public function index(
        Request $request,
        BtsPreventiveService $preventiveService,
        CustomerVisitService $customerVisitService,
        InfraPreventiveService $infraPreventiveService,
        PortegoTicketingService $portegoService,
    ): Response {
        $user = $request->user();
        $isTeknisi = $user->isTeknisi();

        $month = (string) $request->input('month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = now()->format('Y-m');
        }

        $tab = (string) $request->input('tab', 'bts');
        if (! in_array($tab, ['bts', 'customers', 'infra', 'maintenance'], true)) {
            $tab = 'bts';
        }

        $status = (string) $request->input('status', 'semua');
        $visitCycle = (string) $request->input('visit_cycle', 'semua');
        $klasifikasi = (string) $request->input('klasifikasi', 'semua');
        $btsId = $request->integer('bts_bsc_id');
        $technicianId = $request->integer('technician_id');
        $search = $request->string('q')->toString();

        $workingWeeks = $preventiveService->getWorkingWeeks($month);
        $currentWeek = $preventiveService->resolveCurrentWeek($month, $workingWeeks);

        // Minggu penempatan efektif: jika sudah ada scheduled_date, ikuti minggu dari tanggal tersebut
        $resolvePlacedWeek = static function (?\Carbon\CarbonInterface $scheduledDate, int $targetWeek) use ($preventiveService, $workingWeeks): int {
            if ($scheduledDate !== null) {
                return $preventiveService->resolveWeekForDate($scheduledDate->format('Y-m-d'), $workingWeeks, $targetWeek);
            }

            return max(1, min(4, $targetWeek));
        };

        // Default ke minggu berjalan agar rekomendasi jadwal minggu ini langsung tampil; 'all' untuk semua minggu
        $weekParam = $request->input('week');
        if ($weekParam === 'all') {
            $selectedWeek = null;
        } elseif (is_numeric($weekParam) && (int) $weekParam >= 1 && (int) $weekParam <= 4) {
            $selectedWeek = (int) $weekParam;
        } else {
            $selectedWeek = $currentWeek;
        }

        // Pastikan seluruh rekomendasi jadwal bulan ini tersedia
        $preventiveService->ensureMonthlySchedules($month);
        $visitAllocation = $customerVisitService->ensureMonthlySchedules($month);
        $infraAllocation = $infraPreventiveService->ensureMonthlySchedules($month);

        // 1. Preventive BTS / BSC
        // SPV / Manager melihat seluruh rekomendasi minggu berjalan (termasuk PENDING_SCHEDULE), Teknisi hanya yang ditugaskan
        $baseQuery = BtsPreventiveSchedule::query()
            ->with([
                'btsBsc:id,nama,alamat,monthly_visit_quota',
                'assignedTechnician:id,name,email,role',
                'assigner:id,name',
                'completer:id,name',
            ])
            ->forPeriod($month)
            ->when($isTeknisi, function ($q) use ($user) {
                $q->where('status', '!=', BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE)
                    ->whereNotNull('scheduled_date')
                    ->forTechnician($user->id);
            });

        $allMonthBts = (clone $baseQuery)->get();

        $btsWeeklySummary = collect($workingWeeks)->map(function (array $w) use ($allMonthBts, $currentWeek, $resolvePlacedWeek) {
            $weekNum = (int) $w['week'];
            $inWeek = $allMonthBts->filter(fn (BtsPreventiveSchedule $s) => $resolvePlacedWeek($s->scheduled_date, (int) $s->target_week) === $weekNum);
            $carryOver = $allMonthBts->filter(
                fn (BtsPreventiveSchedule $s) => $resolvePlacedWeek($s->scheduled_date, (int) $s->target_week) < $weekNum
                    && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED
            );

            return [
                'week' => $weekNum,
                'label' => $w['label'],
                'range_label' => $w['range_label'],
                'start_date' => $w['start_date'],
                'end_date' => $w['end_date'],
                'is_current' => $weekNum === $currentWeek,
                'total' => $inWeek->count(),
                'carry_over' => $carryOver->count(),
                'recommended_total' => $inWeek->count() + $carryOver->count(),
                'pending' => $inWeek->where('status', BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE)->count()
                    + $carryOver->where('status', BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE)->count(),
                'scheduled' => $inWeek->where('status', BtsPreventiveSchedule::STATUS_SCHEDULED)->count(),
                'in_progress' => $inWeek->where('status', BtsPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
                'completed' => $inWeek->where('status', BtsPreventiveSchedule::STATUS_COMPLETED)->count(),
            ];
        })->values();

        $filteredSchedules = $baseQuery
            ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
            ->when($btsId > 0, fn ($q) => $q->where('bts_bsc_id', $btsId))
            ->when(! $isTeknisi && $technicianId > 0, fn ($q) => $q->forTechnician($technicianId))
            ->when(filled($search), function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('notes', 'like', "%{$search}%")
                        ->orWhere('result_summary', 'like', "%{$search}%")
                        ->orWhereHas('btsBsc', fn ($b) => $b->where('nama', 'like', "%{$search}%")->orWhere('alamat', 'like', "%{$search}%"))
                        ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByRaw("CASE status WHEN 'WAITING_VALIDATION' THEN 0 WHEN 'IN_PROGRESS' THEN 1 WHEN 'SCHEDULED' THEN 2 WHEN 'PENDING_SCHEDULE' THEN 3 WHEN 'COMPLETED' THEN 4 ELSE 5 END")
            ->orderBy('target_week')
            ->orderBy('scheduled_date')
            ->orderBy('visit_sequence')
            ->get()
            ->when($selectedWeek !== null, function ($collection) use ($selectedWeek, $resolvePlacedWeek) {
                return $collection->filter(function (BtsPreventiveSchedule $s) use ($selectedWeek, $resolvePlacedWeek): bool {
                    $placedWeek = $resolvePlacedWeek($s->scheduled_date, (int) $s->target_week);

                    return $placedWeek === $selectedWeek
                        || ($placedWeek < $selectedWeek && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED);
                });
            })
            ->map(function (BtsPreventiveSchedule $s) use ($user, $selectedWeek, $currentWeek, $resolvePlacedWeek) {
                $refWeek = $selectedWeek ?? $currentWeek;
                $placedWeek = $resolvePlacedWeek($s->scheduled_date, (int) $s->target_week);
                $isAssignedToMe = $s->assigned_technician_id === $user->id
                    || in_array($user->id, $s->team_technician_ids ?? [], true);

                return [
                    'id' => $s->id,
                    'reference_code' => $s->reference_code,
                    'bts_bsc_id' => $s->bts_bsc_id,
                    'bts_nama' => $s->btsBsc?->nama ?? '-',
                    'bts_alamat' => $s->btsBsc?->alamat ?? '-',
                    'bts_quota' => (int) ($s->btsBsc?->monthly_visit_quota ?? 0),
                    'period_month' => $s->period_month,
                    'visit_sequence' => $s->visit_sequence,
                    'target_week' => $placedWeek,
                    'is_carry_over' => $placedWeek < $refWeek && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED,
                    'scheduled_date' => $s->scheduled_date?->format('Y-m-d'),
                    'assigned_technician_id' => $s->assigned_technician_id,
                    'assigned_technician' => $s->assignedTechnician ? [
                        'id' => $s->assignedTechnician->id,
                        'name' => $s->assignedTechnician->name,
                        'email' => $s->assignedTechnician->email,
                    ] : null,
                    'team_technician_ids' => array_map('intval', $s->team_technician_ids ?? []),
                    'team_technicians' => $s->team_technicians,
                    'status' => $s->status,
                    'status_label' => $s->statusLabel(),
                    'badge_class' => $s->badgeClass(),
                    'started_at' => $s->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $s->completed_at?->format('Y-m-d H:i'),
                    'notes' => $s->notes,
                    'result_summary' => $s->result_summary,
                    'docx_url' => filled($s->docx_path) ? "/bts-bsc/preventive/{$s->id}/docx" : null,
                    'validation_notes' => $s->validation_notes,
                    'validated_at' => $s->validated_at?->format('Y-m-d H:i'),
                    'checklist_data' => $s->checklist_data,
                    'attachments' => $s->attachments ?? [],
                    'assigner_name' => $s->assigner?->name,
                    'completer_name' => $s->completer?->name,
                    'can_execute' => $isAssignedToMe || $user->canSchedule(),
                    'can_validate' => $user->canSchedule(),
                ];
            })
            ->values();

        $summary = [
            'month' => $month,
            'total' => $allMonthBts->count(),
            'pending_schedule' => $allMonthBts->where('status', BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE)->count(),
            'scheduled' => $allMonthBts->where('status', BtsPreventiveSchedule::STATUS_SCHEDULED)->count(),
            'in_progress' => $allMonthBts->where('status', BtsPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
            'completed' => $allMonthBts->where('status', BtsPreventiveSchedule::STATUS_COMPLETED)->count(),
        ];

        // 2. Jadwal Regular Visit Pelanggan (/1 Bulan & /3 Bulan)
        $visitBaseQuery = CustomerVisitSchedule::query()
            ->with([
                'customer:id,nama_pelanggan,cid,tipe_pelanggan,alamat,kontak,visit,bts_bsc_id,lastmile,service',
                'customer.btsBsc:id,nama',
                'assignedTechnician:id,name,email,role',
                'assigner:id,name',
                'completer:id,name',
            ])
            ->forPeriod($month)
            ->when($isTeknisi, function ($q) use ($user) {
                $q->where('status', '!=', CustomerVisitSchedule::STATUS_PENDING_SCHEDULE)
                    ->forTechnician($user->id);
            });

        $allCustomerVisits = (clone $visitBaseQuery)->get();

        $customerWeeklySummary = collect($workingWeeks)->map(function (array $w) use ($allCustomerVisits, $currentWeek, $resolvePlacedWeek) {
            $weekNum = (int) $w['week'];
            $inWeek = $allCustomerVisits->filter(fn (CustomerVisitSchedule $cv) => $resolvePlacedWeek($cv->scheduled_date, (int) $cv->target_week) === $weekNum);
            $carryOver = $allCustomerVisits->filter(
                fn (CustomerVisitSchedule $cv) => $resolvePlacedWeek($cv->scheduled_date, (int) $cv->target_week) < $weekNum
                    && $cv->status !== CustomerVisitSchedule::STATUS_COMPLETED
            );

            return [
                'week' => $weekNum,
                'label' => $w['label'],
                'range_label' => $w['range_label'],
                'start_date' => $w['start_date'],
                'end_date' => $w['end_date'],
                'is_current' => $weekNum === $currentWeek,
                'total' => $inWeek->count(),
                'carry_over' => $carryOver->count(),
                'recommended_total' => $inWeek->count() + $carryOver->count(),
                'monthly_count' => $inWeek->where('visit_cycle', CustomerVisitSchedule::CYCLE_MONTHLY)->count(),
                'quarterly_count' => $inWeek->where('visit_cycle', CustomerVisitSchedule::CYCLE_QUARTERLY)->count(),
                'pending' => $inWeek->where('status', CustomerVisitSchedule::STATUS_PENDING_SCHEDULE)->count()
                    + $carryOver->where('status', CustomerVisitSchedule::STATUS_PENDING_SCHEDULE)->count(),
                'scheduled' => $inWeek->where('status', CustomerVisitSchedule::STATUS_SCHEDULED)->count(),
                'in_progress' => $inWeek->where('status', CustomerVisitSchedule::STATUS_IN_PROGRESS)->count(),
                'completed' => $inWeek->where('status', CustomerVisitSchedule::STATUS_COMPLETED)->count(),
            ];
        })->values();

        $filteredCustomerVisits = $visitBaseQuery
            ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
            ->when(in_array($visitCycle, [CustomerVisitSchedule::CYCLE_MONTHLY, CustomerVisitSchedule::CYCLE_QUARTERLY], true), fn ($q) => $q->where('visit_cycle', $visitCycle))
            ->when(! $isTeknisi && $technicianId > 0, fn ($q) => $q->forTechnician($technicianId))
            ->when(filled($search), function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('notes', 'like', "%{$search}%")
                        ->orWhere('result_summary', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($c) use ($search) {
                            $c->where('nama_pelanggan', 'like', "%{$search}%")
                                ->orWhere('cid', 'like', "%{$search}%")
                                ->orWhere('alamat', 'like', "%{$search}%");
                        })
                        ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByRaw("CASE status WHEN 'WAITING_VALIDATION' THEN 0 WHEN 'IN_PROGRESS' THEN 1 WHEN 'SCHEDULED' THEN 2 WHEN 'PENDING_SCHEDULE' THEN 3 WHEN 'COMPLETED' THEN 4 ELSE 5 END")
            ->orderBy('target_week')
            ->orderBy('scheduled_date')
            ->orderBy('id')
            ->get()
            ->when($selectedWeek !== null, function ($collection) use ($selectedWeek, $resolvePlacedWeek) {
                return $collection->filter(function (CustomerVisitSchedule $cv) use ($selectedWeek, $resolvePlacedWeek): bool {
                    $placedWeek = $resolvePlacedWeek($cv->scheduled_date, (int) $cv->target_week);

                    return $placedWeek === $selectedWeek
                        || ($placedWeek < $selectedWeek && $cv->status !== CustomerVisitSchedule::STATUS_COMPLETED);
                });
            })
            ->map(function (CustomerVisitSchedule $cv) use ($user, $selectedWeek, $currentWeek, $resolvePlacedWeek) {
                $refWeek = $selectedWeek ?? $currentWeek;
                $placedWeek = $resolvePlacedWeek($cv->scheduled_date, (int) $cv->target_week);
                $isAssignedToMe = (int) $cv->assigned_technician_id === $user->id
                    || in_array($user->id, array_map('intval', $cv->team_technician_ids ?? []), true);

                return [
                    'id' => $cv->id,
                    'reference_code' => $cv->reference_code,
                    'customer_id' => $cv->customer_id,
                    'customer_name' => $cv->customer?->nama_pelanggan ?? '-',
                    'customer_cid' => $cv->customer?->cid,
                    'customer_type' => $cv->customer?->tipe_pelanggan?->value ?? (string) ($cv->customer?->tipe_pelanggan ?? '-'),
                    'customer_alamat' => $cv->customer?->alamat ?? '-',
                    'customer_kontak' => $cv->customer?->kontak,
                    'customer_lastmile' => $cv->customer?->lastmile,
                    'customer_service' => $cv->customer?->service,
                    'customer_bts' => $cv->customer?->btsBsc?->nama,
                    'visit_cycle' => $cv->visit_cycle,
                    'cycle_label' => $cv->cycleLabel(),
                    'quarter_slot' => $cv->quarter_slot,
                    'period_month' => $cv->period_month,
                    'target_week' => $placedWeek,
                    'is_carry_over' => $placedWeek < $refWeek && $cv->status !== CustomerVisitSchedule::STATUS_COMPLETED,
                    'scheduled_date' => $cv->scheduled_date?->format('Y-m-d'),
                    'assigned_technician_id' => $cv->assigned_technician_id,
                    'assigned_technician' => $cv->assignedTechnician ? [
                        'id' => $cv->assignedTechnician->id,
                        'name' => $cv->assignedTechnician->name,
                        'email' => $cv->assignedTechnician->email,
                    ] : null,
                    'team_technician_ids' => array_map('intval', $cv->team_technician_ids ?? []),
                    'team_technicians' => $cv->team_technicians,
                    'status' => $cv->status,
                    'status_label' => $cv->statusLabel(),
                    'badge_class' => $cv->badgeClass(),
                    'started_at' => $cv->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $cv->completed_at?->format('Y-m-d H:i'),
                    'notes' => $cv->notes,
                    'result_summary' => $cv->result_summary,
                    'docx_url' => filled($cv->docx_path) ? "/work-orders/customer-visits/{$cv->id}/docx" : null,
                    'validation_notes' => $cv->validation_notes,
                    'validated_at' => $cv->validated_at?->format('Y-m-d H:i'),
                    'assigner_name' => $cv->assigner?->name,
                    'completer_name' => $cv->completer?->name,
                    'can_execute' => $isAssignedToMe || $user->canSchedule(),
                    'can_validate' => $user->canSchedule(),
                ];
            })
            ->values();

        $customerVisitSummary = [
            'month' => $month,
            'quarter_slot' => $visitAllocation['quarter_slot'],
            'quarter_months_label' => $visitAllocation['quarter_months_label'],
            'total_1_bulan' => $visitAllocation['total_1_bulan'],
            'total_3_bulan_all' => $visitAllocation['total_3_bulan_all'],
            'total_3_bulan_this_month' => $visitAllocation['total_3_bulan_this_month'],
            'total' => $allCustomerVisits->count(),
            'pending_schedule' => $allCustomerVisits->where('status', CustomerVisitSchedule::STATUS_PENDING_SCHEDULE)->count(),
            'scheduled' => $allCustomerVisits->where('status', CustomerVisitSchedule::STATUS_SCHEDULED)->count(),
            'in_progress' => $allCustomerVisits->where('status', CustomerVisitSchedule::STATUS_IN_PROGRESS)->count(),
            'completed' => $allCustomerVisits->where('status', CustomerVisitSchedule::STATUS_COMPLETED)->count(),
            'monthly_count' => $allCustomerVisits->where('visit_cycle', CustomerVisitSchedule::CYCLE_MONTHLY)->count(),
            'quarterly_count' => $allCustomerVisits->where('visit_cycle', CustomerVisitSchedule::CYCLE_QUARTERLY)->count(),
        ];

        // 3. Jadwal Preventive Infra (Infrastruktur Fiber Optik berdasarkan target_month bulanan)
        $infraBaseQuery = InfraPreventiveSchedule::query()
            ->with([
                'segment:id,segmen_id,nama_segmen,area_kota,klasifikasi,letak_kabel,jumlah_core,panjang_kabel,target_month,jumlah_tiang,jumlah_slack,odc,jb,odp',
                'assignedTechnician:id,name,email,role',
                'assigner:id,name',
                'completer:id,name',
            ])
            ->forPeriod($month)
            ->when($isTeknisi, function ($q) use ($user) {
                $q->where('status', '!=', InfraPreventiveSchedule::STATUS_PENDING_SCHEDULE)
                    ->forTechnician($user->id);
            });

        $allInfraSchedules = (clone $infraBaseQuery)->get();

        $infraWeeklySummary = collect($workingWeeks)->map(function (array $w) use ($allInfraSchedules, $currentWeek, $resolvePlacedWeek) {
            $weekNum = (int) $w['week'];
            $inWeek = $allInfraSchedules->filter(fn (InfraPreventiveSchedule $inf) => $resolvePlacedWeek($inf->scheduled_date, (int) $inf->target_week) === $weekNum);
            $carryOver = $allInfraSchedules->filter(
                fn (InfraPreventiveSchedule $inf) => $resolvePlacedWeek($inf->scheduled_date, (int) $inf->target_week) < $weekNum
                    && $inf->status !== InfraPreventiveSchedule::STATUS_COMPLETED
            );

            return [
                'week' => $weekNum,
                'label' => $w['label'],
                'range_label' => $w['range_label'],
                'start_date' => $w['start_date'],
                'end_date' => $w['end_date'],
                'is_current' => $weekNum === $currentWeek,
                'total' => $inWeek->count(),
                'carry_over' => $carryOver->count(),
                'recommended_total' => $inWeek->count() + $carryOver->count(),
                'pending' => $inWeek->where('status', InfraPreventiveSchedule::STATUS_PENDING_SCHEDULE)->count()
                    + $carryOver->where('status', InfraPreventiveSchedule::STATUS_PENDING_SCHEDULE)->count(),
                'scheduled' => $inWeek->where('status', InfraPreventiveSchedule::STATUS_SCHEDULED)->count(),
                'in_progress' => $inWeek->where('status', InfraPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
                'completed' => $inWeek->where('status', InfraPreventiveSchedule::STATUS_COMPLETED)->count(),
            ];
        })->values();

        $filteredInfraSchedules = $infraBaseQuery
            ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
            ->when(in_array($klasifikasi, ['Backbone', 'Distribusi'], true), fn ($q) => $q->whereHas('segment', fn ($s) => $s->where('klasifikasi', $klasifikasi)))
            ->when(! $isTeknisi && $technicianId > 0, fn ($q) => $q->forTechnician($technicianId))
            ->when(filled($search), function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('notes', 'like', "%{$search}%")
                        ->orWhere('result_summary', 'like', "%{$search}%")
                        ->orWhereHas('segment', function ($s) use ($search) {
                            $s->where('segmen_id', 'like', "%{$search}%")
                                ->orWhere('nama_segmen', 'like', "%{$search}%")
                                ->orWhere('area_kota', 'like', "%{$search}%");
                        })
                        ->orWhereHas('assignedTechnician', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByRaw("CASE status WHEN 'WAITING_VALIDATION' THEN 0 WHEN 'IN_PROGRESS' THEN 1 WHEN 'SCHEDULED' THEN 2 WHEN 'PENDING_SCHEDULE' THEN 3 WHEN 'COMPLETED' THEN 4 ELSE 5 END")
            ->orderBy('target_week')
            ->orderBy('scheduled_date')
            ->orderBy('visit_sequence')
            ->get()
            ->when($selectedWeek !== null, function ($collection) use ($selectedWeek, $resolvePlacedWeek) {
                return $collection->filter(function (InfraPreventiveSchedule $inf) use ($selectedWeek, $resolvePlacedWeek): bool {
                    $placedWeek = $resolvePlacedWeek($inf->scheduled_date, (int) $inf->target_week);

                    return $placedWeek === $selectedWeek
                        || ($placedWeek < $selectedWeek && $inf->status !== InfraPreventiveSchedule::STATUS_COMPLETED);
                });
            })
            ->map(function (InfraPreventiveSchedule $inf) use ($user, $selectedWeek, $currentWeek, $resolvePlacedWeek) {
                $refWeek = $selectedWeek ?? $currentWeek;
                $placedWeek = $resolvePlacedWeek($inf->scheduled_date, (int) $inf->target_week);
                $isAssignedToMe = (int) $inf->assigned_technician_id === $user->id
                    || in_array($user->id, array_map('intval', $inf->team_technician_ids ?? []), true);

                return [
                    'id' => $inf->id,
                    'reference_code' => $inf->reference_code,
                    'fiber_optic_segment_id' => $inf->fiber_optic_segment_id,
                    'segmen_id' => $inf->segment?->segmen_id ?? '-',
                    'nama_segmen' => $inf->segment?->nama_segmen ?? '-',
                    'area_kota' => $inf->segment?->area_kota ?? '-',
                    'klasifikasi' => $inf->segment?->klasifikasi ?? '-',
                    'letak_kabel' => $inf->segment?->letak_kabel ?? '-',
                    'jumlah_core' => (int) ($inf->segment?->jumlah_core ?? 0),
                    'panjang_kabel' => (float) ($inf->segment?->panjang_kabel ?? 0),
                    'target_month' => $inf->segment?->target_month ?? '-',
                    'jumlah_tiang' => (int) ($inf->segment?->jumlah_tiang ?? 0),
                    'jumlah_slack' => (int) ($inf->segment?->jumlah_slack ?? 0),
                    'odc' => $inf->segment?->odc,
                    'jb' => $inf->segment?->jb,
                    'odp' => $inf->segment?->odp,
                    'period_month' => $inf->period_month,
                    'visit_sequence' => $inf->visit_sequence,
                    'monthly_quota' => $inf->monthly_quota,
                    'target_week' => $placedWeek,
                    'is_carry_over' => $placedWeek < $refWeek && $inf->status !== InfraPreventiveSchedule::STATUS_COMPLETED,
                    'scheduled_date' => $inf->scheduled_date?->format('Y-m-d'),
                    'assigned_technician_id' => $inf->assigned_technician_id,
                    'assigned_technician' => $inf->assignedTechnician ? [
                        'id' => $inf->assignedTechnician->id,
                        'name' => $inf->assignedTechnician->name,
                        'email' => $inf->assignedTechnician->email,
                    ] : null,
                    'team_technician_ids' => array_map('intval', $inf->team_technician_ids ?? []),
                    'team_technicians' => $inf->team_technicians,
                    'status' => $inf->status,
                    'status_label' => $inf->statusLabel(),
                    'badge_class' => $inf->badgeClass(),
                    'started_at' => $inf->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $inf->completed_at?->format('Y-m-d H:i'),
                    'notes' => $inf->notes,
                    'result_summary' => $inf->result_summary,
                    'docx_url' => filled($inf->docx_path) ? "/work-orders/infra-preventive/{$inf->id}/docx" : null,
                    'validation_notes' => $inf->validation_notes,
                    'validated_at' => $inf->validated_at?->format('Y-m-d H:i'),
                    'assigner_name' => $inf->assigner?->name,
                    'completer_name' => $inf->completer?->name,
                    'can_execute' => $isAssignedToMe || $user->canSchedule(),
                    'can_validate' => $user->canSchedule(),
                ];
            })
            ->values();

        $infraSummary = [
            'month' => $month,
            'total_segments' => $infraAllocation['total_segments'],
            'backbone_slots' => $infraAllocation['backbone_slots'],
            'distribusi_slots' => $infraAllocation['distribusi_slots'],
            'total' => $allInfraSchedules->count(),
            'pending_schedule' => $allInfraSchedules->where('status', InfraPreventiveSchedule::STATUS_PENDING_SCHEDULE)->count(),
            'scheduled' => $allInfraSchedules->where('status', InfraPreventiveSchedule::STATUS_SCHEDULED)->count(),
            'in_progress' => $allInfraSchedules->where('status', InfraPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
            'completed' => $allInfraSchedules->where('status', InfraPreventiveSchedule::STATUS_COMPLETED)->count(),
        ];

        // 4. Kegiatan Maintenance (GET read-only dari BLiP Ticketing System / Portego + penjadwalan lokal)
        $portegoResult = $portegoService->fetchTickets($request->boolean('refresh_tickets'));
        $localMaintenances = MaintenanceActivity::query()
            ->with(['assignedTechnician:id,name,email', 'assigner:id,name', 'completer:id,name'])
            ->get()
            ->keyBy('portego_ticket_id');

        $allCustomers = Customer::query()
            ->with([
                'devices:id,customer_id,jenis_perangkat,merk,tipe_model,serial_number,mac_address',
                'serialNumbers:id,customer_id,item_id,serial_number',
                'serialNumbers.item:id,name',
            ])
            ->orderBy('nama_pelanggan')
            ->get(['id', 'nama_pelanggan', 'cid', 'sid', 'alamat', 'koordinat', 'pic', 'kontak', 'produk', 'bandwidth_main', 'service']);

        $formatCustomerDevices = static function (Customer $c): array {
            $list = [];
            $seen = [];
            foreach ($c->devices as $d) {
                $name = trim(implode(' ', array_filter([$d->jenis_perangkat, $d->merk, $d->tipe_model])));
                $sn = trim((string) ($d->serial_number ?: $d->mac_address ?: ''));
                $key = strtolower($name.'|'.$sn);
                if ($name !== '' && ! isset($seen[$key])) {
                    $seen[$key] = true;
                    $list[] = ['name' => $name, 'sn_mac' => $sn];
                }
            }
            foreach ($c->serialNumbers as $s) {
                $name = trim((string) ($s->item?->name ?: 'Perangkat'));
                $sn = trim((string) $s->serial_number);
                $key = strtolower($name.'|'.$sn);
                if ($sn !== '' && ! isset($seen[$key])) {
                    $seen[$key] = true;
                    $list[] = ['name' => $name, 'sn_mac' => $sn];
                }
            }

            return $list;
        };

        $customersBySid = [];
        $customersByCid = [];
        $customersByName = [];
        foreach ($allCustomers as $cust) {
            if (filled($cust->sid)) {
                $customersBySid[strtolower(trim((string) $cust->sid))] = $cust;
            }
            if (filled($cust->cid)) {
                $customersByCid[strtolower(trim((string) $cust->cid))] = $cust;
            }
            if (filled($cust->nama_pelanggan)) {
                $customersByName[strtolower(trim((string) $cust->nama_pelanggan))] = $cust;
            }
        }

        $matchCustomer = static function (?string $sid) use ($customersBySid, $customersByCid): ?Customer {
            $sidKey = strtolower(trim((string) $sid));
            if ($sidKey === '') {
                return null;
            }

            if (isset($customersBySid[$sidKey])) {
                return $customersBySid[$sidKey];
            }

            if (isset($customersByCid[$sidKey])) {
                return $customersByCid[$sidKey];
            }

            return null;
        };

        $userEmailLower = strtolower((string) $user->email);
        $allMaintenanceTickets = collect($portegoResult['tickets'] ?? [])
            ->map(function (array $ticket) use ($localMaintenances, $user, $matchCustomer, $formatCustomerDevices): array {
                /** @var MaintenanceActivity|null $local */
                $local = $localMaintenances->get($ticket['portego_ticket_id']);
                $isAssignedLocally = $local && (
                    (int) $local->assigned_technician_id === $user->id
                    || in_array($user->id, array_map('intval', $local->team_technician_ids ?? []), true)
                );
                $matchedCust = $matchCustomer($ticket['sid'] ?? null);

                return [
                    ...$ticket,
                    'matched_customer' => $matchedCust ? [
                        'id' => $matchedCust->id,
                        'nama_pelanggan' => $matchedCust->nama_pelanggan,
                        'cid' => $matchedCust->cid,
                        'sid' => $matchedCust->sid,
                        'alamat' => $matchedCust->alamat,
                        'koordinat' => $matchedCust->koordinat,
                        'pic' => $matchedCust->pic,
                        'kontak' => $matchedCust->kontak,
                        'produk' => $matchedCust->produk,
                        'bandwidth_main' => $matchedCust->bandwidth_main,
                        'service' => $matchedCust->service,
                        'existing_devices' => $formatCustomerDevices($matchedCust),
                    ] : null,
                    'local_id' => $local?->id,
                    'local_status' => $local?->status,
                    'local_status_label' => $local?->statusLabel(),
                    'local_badge_class' => $local?->badgeClass(),
                    'local_scheduled_date' => $local?->scheduled_date?->format('Y-m-d'),
                    'assigned_technician_id' => $local?->assigned_technician_id,
                    'assigned_technician' => $local?->assignedTechnician ? [
                        'id' => $local->assignedTechnician->id,
                        'name' => $local->assignedTechnician->name,
                        'email' => $local->assignedTechnician->email,
                    ] : null,
                    'team_technician_ids' => array_map('intval', $local?->team_technician_ids ?? []),
                    'team_technicians' => $local?->team_technicians ?? [],
                    'local_notes' => $local?->notes,
                    'local_result_summary' => $local?->result_summary,
                    'validation_notes' => $local?->validation_notes,
                    'validated_at' => $local?->validated_at?->format('Y-m-d H:i'),
                    'docx_url' => ($local && filled($local->docx_path)) ? "/work-orders/maintenance/{$local->id}/docx" : null,
                    'assigner_name' => $local?->assigner?->name,
                    'completer_name' => $local?->completer?->name,
                    'started_at' => $local?->started_at?->format('Y-m-d H:i'),
                    'started_at_iso' => $local?->started_at?->toIso8601String(),
                    'completed_at' => $local?->completed_at?->format('Y-m-d H:i'),
                    'can_execute' => $isAssignedLocally || $user->canSchedule(),
                    'can_validate' => $user->canSchedule(),
                ];
            })
            ->when($isTeknisi, function ($collection) use ($user, $userEmailLower) {
                return $collection->filter(function (array $t) use ($user, $userEmailLower): bool {
                    $matchesEmail = filled($t['assignee_email']) && $t['assignee_email'] === $userEmailLower;
                    $matchesLocal = (int) ($t['assigned_technician_id'] ?? 0) === $user->id
                        || in_array($user->id, $t['team_technician_ids'] ?? [], true);

                    return $matchesEmail || $matchesLocal;
                });
            })
            ->values();

        $isMaintenanceInProgress = static fn (array $t): bool => str_contains(strtolower(trim((string) ($t['status_name'] ?? ''))), 'progress');
        $isMaintenanceClosed = static fn (array $t): bool => in_array(strtolower(trim((string) ($t['status_name'] ?? ''))), ['resolved', 'closed', 'close', 'done'], true);

        $maintenanceSummary = [
            'total' => $allMaintenanceTickets->count(),
            'open' => $allMaintenanceTickets->filter(fn (array $t) => ! $isMaintenanceInProgress($t) && ! $isMaintenanceClosed($t))->count(),
            'in_progress' => $allMaintenanceTickets->filter($isMaintenanceInProgress)->count(),
            'resolved' => $allMaintenanceTickets->filter($isMaintenanceClosed)->count(),
            'scheduled_local' => $allMaintenanceTickets->filter(fn (array $t) => filled($t['local_id']))->count(),
            'synced_at' => $portegoResult['synced_at'] ?? null,
            'error' => $portegoResult['error'] ?? null,
            'configured' => (bool) ($portegoResult['configured'] ?? false),
            'types' => $allMaintenanceTickets->pluck('type_name')->filter()->unique()->sort()->values()->all(),
            'statuses' => $allMaintenanceTickets->pluck('status_name')->filter()->unique()->sort()->values()->all(),
        ];

        $customerOptions = $allCustomers->map(fn (Customer $c) => [
            'id' => $c->id,
            'nama_pelanggan' => $c->nama_pelanggan,
            'cid' => $c->cid,
            'sid' => $c->sid,
            'alamat' => $c->alamat,
            'koordinat' => $c->koordinat,
            'pic' => $c->pic,
            'kontak' => $c->kontak,
            'produk' => $c->produk,
            'bandwidth_main' => $c->bandwidth_main,
            'service' => $c->service,
            'existing_devices' => $formatCustomerDevices($c),
        ])->values();

        $warehouseItems = Item::query()
            ->withStockTotals()
            ->with(['availableSerialNumbers:id,item_id,serial_number'])
            ->orderBy('name')
            ->get()
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'type' => $item->type->value,
                'unit' => $item->unit,
                'remaining' => $item->remaining,
                'available_serials' => $item->availableSerialNumbers->pluck('serial_number')->values()->all(),
            ])
            ->values();

        $btsOptions = BtsBsc::query()
            ->orderBy('nama')
            ->get(['id', 'nama']);

        $technicians = ! $isTeknisi
            ? User::techniciansForScheduler($user)
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        return Inertia::render('work-orders/RegularActivity', [
            'schedules' => $filteredSchedules,
            'summary' => $summary,
            'btsWeeklySummary' => $btsWeeklySummary,
            'customerVisits' => $filteredCustomerVisits,
            'customerVisitSummary' => $customerVisitSummary,
            'customerWeeklySummary' => $customerWeeklySummary,
            'infraSchedules' => $filteredInfraSchedules,
            'infraSummary' => $infraSummary,
            'infraWeeklySummary' => $infraWeeklySummary,
            'maintenanceTickets' => $allMaintenanceTickets,
            'maintenanceSummary' => $maintenanceSummary,
            'customerOptions' => $customerOptions,
            'warehouseItems' => $warehouseItems,
            'workingWeeks' => array_values($workingWeeks),
            'currentWeek' => $currentWeek,
            'selectedWeek' => $selectedWeek,
            'btsOptions' => $btsOptions,
            'technicians' => $technicians,
            'isTeknisi' => $isTeknisi,
            'filters' => [
                'tab' => $tab,
                'month' => $month,
                'status' => $status,
                'visit_cycle' => $visitCycle,
                'klasifikasi' => $klasifikasi,
                'week' => $selectedWeek === null ? 'all' : (string) $selectedWeek,
                'bts_bsc_id' => $btsId ?: null,
                'technician_id' => $technicianId ?: null,
                'q' => $search,
            ],
        ]);
    }
}
