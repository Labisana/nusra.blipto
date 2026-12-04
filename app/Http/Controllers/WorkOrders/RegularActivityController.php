<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\BtsBsc;
use App\Models\BtsPreventiveSchedule;
use App\Models\User;
use App\Services\BtsPreventiveService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RegularActivityController extends Controller
{
    /**
     * Halaman Reguler Activity di bawah menu Work Order.
     * Menampilkan jadwal preventive/visit yang sudah diberikan oleh SPV/Manager.
     */
    public function index(Request $request, BtsPreventiveService $preventiveService): Response
    {
        $user = $request->user();
        $isTeknisi = $user->isTeknisi();

        $month = (string) $request->input('month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = now()->format('Y-m');
        }

        $status = (string) $request->input('status', 'semua');
        $btsId = $request->integer('bts_bsc_id');
        $technicianId = $request->integer('technician_id');
        $search = $request->string('q')->toString();

        $workingWeeks = $preventiveService->getWorkingWeeks($month);
        $currentWeek = $preventiveService->resolveCurrentWeek($month, $workingWeeks);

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
            'btsOptions' => $btsOptions,
            'technicians' => $technicians,
            'isTeknisi' => $isTeknisi,
            'filters' => [
                'month' => $month,
                'status' => $status,
                'bts_bsc_id' => $btsId ?: null,
                'technician_id' => $technicianId ?: null,
                'q' => $search,
            ],
        ]);
    }
}
