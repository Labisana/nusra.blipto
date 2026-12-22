<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\BtsBsc;
use App\Models\BtsPreventiveSchedule;
use App\Models\CustomerVisitSchedule;
use App\Models\User;
use App\Services\BtsPreventiveService;
use App\Services\CustomerVisitService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RegularActivityController extends Controller
{
    /**
     * Halaman Reguler Activity di bawah menu Work Order.
     * Menampilkan jadwal preventive BTS/BSC dan regular visit pelanggan (/1 Bulan & /3 Bulan).
     */
    public function index(
        Request $request,
        BtsPreventiveService $preventiveService,
        CustomerVisitService $customerVisitService,
    ): Response {
        $user = $request->user();
        $isTeknisi = $user->isTeknisi();

        $month = (string) $request->input('month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = now()->format('Y-m');
        }

        $tab = (string) $request->input('tab', 'bts');
        if (! in_array($tab, ['bts', 'customers'], true)) {
            $tab = 'bts';
        }

        $status = (string) $request->input('status', 'semua');
        $visitCycle = (string) $request->input('visit_cycle', 'semua');
        $targetWeek = $request->integer('week');
        $btsId = $request->integer('bts_bsc_id');
        $technicianId = $request->integer('technician_id');
        $search = $request->string('q')->toString();

        $workingWeeks = $preventiveService->getWorkingWeeks($month);
        $currentWeek = $preventiveService->resolveCurrentWeek($month, $workingWeeks);

        // Pastikan seluruh jadwal regular visit pelanggan untuk bulan berjalan terbentuk otomatis
        $visitAllocation = $customerVisitService->ensureMonthlySchedules($month);

        // Ambil hanya jadwal yang SUDAH diberikan/ditentukan oleh SPV/Manager
        $baseQuery = BtsPreventiveSchedule::query()
            ->with([
                'btsBsc:id,nama,alamat,monthly_visit_quota',
                'assignedTechnician:id,name,email,role',
                'assigner:id,name',
                'completer:id,name',
            ])
            ->forPeriod($month)
            ->where('status', '!=', BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE)
            ->whereNotNull('scheduled_date')
            ->when($isTeknisi, fn ($q) => $q->forTechnician($user->id));

        $allAssigned = (clone $baseQuery)->get();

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
            ->orderByRaw("CASE status WHEN 'IN_PROGRESS' THEN 1 WHEN 'SCHEDULED' THEN 2 WHEN 'COMPLETED' THEN 3 ELSE 4 END")
            ->orderBy('scheduled_date')
            ->orderBy('visit_sequence')
            ->get()
            ->map(function (BtsPreventiveSchedule $s) use ($user, $currentWeek) {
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
                    'target_week' => (int) $s->target_week,
                    'is_carry_over' => $s->target_week < $currentWeek && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED,
                    'scheduled_date' => $s->scheduled_date?->format('Y-m-d'),
                    'assigned_technician_id' => $s->assigned_technician_id,
                    'assigned_technician' => $s->assignedTechnician ? [
                        'id' => $s->assignedTechnician->id,
                        'name' => $s->assignedTechnician->name,
                        'email' => $s->assignedTechnician->email,
                    ] : null,
                    'team_technicians' => $s->team_technicians,
                    'status' => $s->status,
                    'status_label' => $s->statusLabel(),
                    'badge_class' => $s->badgeClass(),
                    'started_at' => $s->started_at?->format('Y-m-d H:i'),
                    'completed_at' => $s->completed_at?->format('Y-m-d H:i'),
                    'notes' => $s->notes,
                    'result_summary' => $s->result_summary,
                    'checklist_data' => $s->checklist_data,
                    'attachments' => $s->attachments ?? [],
                    'assigner_name' => $s->assigner?->name ?? 'SPV',
                    'completer_name' => $s->completer?->name,
                    'can_execute' => $isAssignedToMe || $user->isSpv() || $user->isManager(),
                ];
            })
            ->values();

        $summary = [
            'month' => $month,
            'total' => $allAssigned->count(),
            'scheduled' => $allAssigned->where('status', BtsPreventiveSchedule::STATUS_SCHEDULED)->count(),
            'in_progress' => $allAssigned->where('status', BtsPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
            'completed' => $allAssigned->where('status', BtsPreventiveSchedule::STATUS_COMPLETED)->count(),
        ];

        // Jadwal Regular Visit Pelanggan (/1 Bulan & /3 Bulan)
        $visitBaseQuery = CustomerVisitSchedule::query()
            ->with([
                'customer:id,nama_pelanggan,cid,tipe_pelanggan,alamat,kontak,visit,bts_bsc_id,lastmile',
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

        $filteredCustomerVisits = $visitBaseQuery
            ->when($status !== 'semua' && filled($status), fn ($q) => $q->where('status', $status))
            ->when(in_array($visitCycle, [CustomerVisitSchedule::CYCLE_MONTHLY, CustomerVisitSchedule::CYCLE_QUARTERLY], true), fn ($q) => $q->where('visit_cycle', $visitCycle))
            ->when($targetWeek >= 1 && $targetWeek <= 4, fn ($q) => $q->where('target_week', $targetWeek))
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
            ->orderByRaw("CASE status WHEN 'IN_PROGRESS' THEN 1 WHEN 'SCHEDULED' THEN 2 WHEN 'PENDING_SCHEDULE' THEN 3 WHEN 'COMPLETED' THEN 4 ELSE 5 END")
            ->orderBy('target_week')
            ->orderBy('scheduled_date')
            ->orderBy('id')
            ->get()
            ->map(function (CustomerVisitSchedule $cv) use ($user, $currentWeek) {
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
                    'customer_bts' => $cv->customer?->btsBsc?->nama,
                    'visit_cycle' => $cv->visit_cycle,
                    'cycle_label' => $cv->cycleLabel(),
                    'quarter_slot' => $cv->quarter_slot,
                    'period_month' => $cv->period_month,
                    'target_week' => (int) $cv->target_week,
                    'is_carry_over' => $cv->target_week < $currentWeek && $cv->status !== CustomerVisitSchedule::STATUS_COMPLETED,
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
                    'assigner_name' => $cv->assigner?->name,
                    'completer_name' => $cv->completer?->name,
                    'can_execute' => $isAssignedToMe || $user->isSpv() || $user->isManager(),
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

        $btsOptions = BtsBsc::query()
            ->orderBy('nama')
            ->get(['id', 'nama']);

        $technicians = ! $isTeknisi
            ? User::query()
                ->whereIn('role', Role::technicianRoles())
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        return Inertia::render('work-orders/RegularActivity', [
            'schedules' => $filteredSchedules,
            'summary' => $summary,
            'customerVisits' => $filteredCustomerVisits,
            'customerVisitSummary' => $customerVisitSummary,
            'workingWeeks' => $workingWeeks,
            'currentWeek' => $currentWeek,
            'btsOptions' => $btsOptions,
            'technicians' => $technicians,
            'isTeknisi' => $isTeknisi,
            'filters' => [
                'tab' => $tab,
                'month' => $month,
                'status' => $status,
                'visit_cycle' => $visitCycle,
                'week' => $targetWeek ?: null,
                'bts_bsc_id' => $btsId ?: null,
                'technician_id' => $technicianId ?: null,
                'q' => $search,
            ],
        ]);
    }
}
