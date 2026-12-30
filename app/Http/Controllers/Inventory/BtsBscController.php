<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\BtsStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bts\StoreBtsBscRequest;
use App\Http\Requests\Bts\UpdateBtsBscRequest;
use App\Http\Resources\BtsBscResource;
use App\Models\BtsBsc;
use App\Models\BtsPreventiveSchedule;
use App\Models\User;
use App\Services\BtsPreventiveService;
use App\Support\ActivityDocxStorage;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BtsBscController extends Controller
{
    public function index(Request $request, BtsPreventiveService $preventiveService): Response
    {
        $user = $request->user();
        $canViewPreventive = $user->canSchedule();

        $search = $request->string('q')->toString();
        $month = (string) $request->input('month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = now()->format('Y-m');
        }

        $workingWeeks = $preventiveService->getWorkingWeeks($month);
        $defaultWeek = $preventiveService->resolveCurrentWeek($month, $workingWeeks);
        $requestedWeek = (int) $request->input('week', $defaultWeek);
        $selectedWeek = isset($workingWeeks[$requestedWeek]) ? $requestedWeek : $defaultWeek;

        // Otomatis memastikan seluruh BTS/BSC aktif memiliki jatah jadwal preventive pada bulan terpilih
        if ($canViewPreventive) {
            $preventiveService->ensureMonthlySchedules($month);
        }

        $btsModels = BtsBsc::query()
            ->search($search)
            ->orderBy('id')
            ->get();

        $allMonthSchedules = $canViewPreventive
            ? BtsPreventiveSchedule::query()
                ->with([
                    'btsBsc:id,nama,alamat,monthly_visit_quota',
                    'assignedTechnician:id,name,email,role',
                    'assigner:id,name',
                    'completer:id,name',
                ])
                ->forPeriod($month)
                ->orderBy('target_week')
                ->orderBy('bts_bsc_id')
                ->orderBy('visit_sequence')
                ->get()
            : collect();

        $progressByBts = [];
        foreach ($allMonthSchedules as $s) {
            $bid = $s->bts_bsc_id;
            if (! isset($progressByBts[$bid])) {
                $progressByBts[$bid] = [
                    'total' => 0,
                    'pending_schedule' => 0,
                    'scheduled' => 0,
                    'in_progress' => 0,
                    'completed' => 0,
                ];
            }
            $progressByBts[$bid]['total']++;
            match ($s->status) {
                BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE => $progressByBts[$bid]['pending_schedule']++,
                BtsPreventiveSchedule::STATUS_SCHEDULED => $progressByBts[$bid]['scheduled']++,
                BtsPreventiveSchedule::STATUS_IN_PROGRESS => $progressByBts[$bid]['in_progress']++,
                BtsPreventiveSchedule::STATUS_COMPLETED => $progressByBts[$bid]['completed']++,
                default => null,
            };
        }

        // Hitung ringkasan per minggu (termasuk lanjutan dari minggu sebelumnya yang belum selesai)
        $weeklyTabs = [];
        foreach ($workingWeeks as $wNum => $wMeta) {
            $ownWeek = $allMonthSchedules->where('target_week', $wNum);
            $carryOver = $allMonthSchedules->filter(
                fn (BtsPreventiveSchedule $s) => $s->target_week < $wNum
                    && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED,
            );
            $weeklyTabs[] = [
                ...$wMeta,
                'own_total' => $ownWeek->count(),
                'carry_over_count' => $carryOver->count(),
                'total' => $ownWeek->count() + $carryOver->count(),
                'completed' => $ownWeek->where('status', BtsPreventiveSchedule::STATUS_COMPLETED)->count(),
                'is_current' => $wNum === $defaultWeek,
            ];
        }

        // Tampilkan hanya jadwal minggu terpilih + lanjutan dari minggu sebelumnya yang belum selesai
        $schedules = $allMonthSchedules
            ->filter(fn (BtsPreventiveSchedule $s) => $s->target_week === $selectedWeek
                || ($s->target_week < $selectedWeek && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED))
            ->sortBy([
                fn (BtsPreventiveSchedule $a, BtsPreventiveSchedule $b) => ($a->target_week < $selectedWeek ? 0 : 1) <=> ($b->target_week < $selectedWeek ? 0 : 1),
                ['target_week', 'asc'],
                ['bts_bsc_id', 'asc'],
                ['visit_sequence', 'asc'],
            ])
            ->values();

        $btsList = $btsModels->map(function (BtsBsc $bts) use ($progressByBts, $request) {
            $base = (new BtsBscResource($bts))->resolve($request);
            $base['preventive_progress'] = $progressByBts[$bts->id] ?? [
                'total' => 0,
                'pending_schedule' => 0,
                'scheduled' => 0,
                'in_progress' => 0,
                'completed' => 0,
            ];

            return $base;
        })->values();

        $preventiveSchedules = $schedules->map(fn (BtsPreventiveSchedule $s) => [
            'id' => $s->id,
            'reference_code' => $s->reference_code,
            'bts_bsc_id' => $s->bts_bsc_id,
            'bts_nama' => $s->btsBsc?->nama ?? '-',
            'bts_alamat' => $s->btsBsc?->alamat ?? '-',
            'bts_quota' => (int) ($s->btsBsc?->monthly_visit_quota ?? 0),
            'period_month' => $s->period_month,
            'visit_sequence' => $s->visit_sequence,
            'target_week' => (int) $s->target_week,
            'is_carry_over' => $s->target_week < $selectedWeek && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED,
            'scheduled_date' => $s->scheduled_date?->format('Y-m-d'),
            'assigned_technician_id' => $s->assigned_technician_id,
            'assigned_technician' => $s->assignedTechnician ? [
                'id' => $s->assignedTechnician->id,
                'name' => $s->assignedTechnician->name,
                'email' => $s->assignedTechnician->email,
            ] : null,
            'team_technician_ids' => $s->team_technician_ids ?? [],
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
            'assigner_name' => $s->assigner?->name,
            'completer_name' => $s->completer?->name,
        ])->values();

        $technicianOptions = collect();
        if ($canViewPreventive) {
            $technicianRoleValues = array_map(fn (Role $r) => $r->value, Role::technicianRoles());
            $technicians = User::techniciansForScheduler($user)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role']);

            // Jika belum ada user dengan role teknisi, tampilkan semua user aktif agar SPV/Manager tetap bisa menugaskan
            if ($technicians->isEmpty() && ! $user->isCoordinatorTs()) {
                $technicians = User::query()
                    ->orderBy('name')
                    ->get(['id', 'name', 'email', 'role']);
            }

            $technicianOptions = $technicians->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role_label' => $u->role?->label() ?? (string) $u->role,
                'is_technician_role' => in_array($u->role?->value ?? (string) $u->role, $technicianRoleValues, true),
            ])->values();
        }

        $preventiveSummary = [
            'month' => $month,
            'selected_week' => $selectedWeek,
            'selected_week_meta' => $workingWeeks[$selectedWeek] ?? null,
            'monthly_total_quota' => $allMonthSchedules->count(),
            'monthly_completed' => $allMonthSchedules->where('status', BtsPreventiveSchedule::STATUS_COMPLETED)->count(),
            'total_quota' => $schedules->count(),
            'carry_over_count' => $schedules->filter(fn (BtsPreventiveSchedule $s) => $s->target_week < $selectedWeek && $s->status !== BtsPreventiveSchedule::STATUS_COMPLETED)->count(),
            'pending_schedule' => $schedules->where('status', BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE)->count(),
            'scheduled' => $schedules->where('status', BtsPreventiveSchedule::STATUS_SCHEDULED)->count(),
            'in_progress' => $schedules->where('status', BtsPreventiveSchedule::STATUS_IN_PROGRESS)->count(),
            'completed' => $schedules->where('status', BtsPreventiveSchedule::STATUS_COMPLETED)->count(),
        ];

        return Inertia::render('bts/Index', [
            'btsList' => $btsList,
            'preventiveSchedules' => $preventiveSchedules,
            'preventiveSummary' => $preventiveSummary,
            'weeklyTabs' => $canViewPreventive ? $weeklyTabs : [],
            'technicians' => $technicianOptions,
            'canViewPreventive' => $canViewPreventive,
            'filters' => [
                'q' => $search,
                'month' => $month,
                'week' => $selectedWeek,
            ],
            'statuses' => BtsStatus::values(),
        ]);
    }

    public function store(StoreBtsBscRequest $request, BtsPreventiveService $preventiveService): RedirectResponse
    {
        $data = $request->validated();
        $data['monthly_visit_quota'] = (int) ($data['monthly_visit_quota'] ?? 0);

        $btsBsc = BtsBsc::query()->create($data);

        if ($btsBsc->monthly_visit_quota > 0) {
            $preventiveService->ensureMonthlySchedules(now()->format('Y-m'));
        }

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Data {$btsBsc->nama} berhasil ditambahkan.",
        ]);
    }

    public function update(UpdateBtsBscRequest $request, BtsBsc $btsBsc, BtsPreventiveService $preventiveService): RedirectResponse
    {
        $data = $request->validated();
        if (array_key_exists('monthly_visit_quota', $data)) {
            $data['monthly_visit_quota'] = (int) ($data['monthly_visit_quota'] ?? 0);
        }

        $btsBsc->update($data);

        if ($btsBsc->monthly_visit_quota > 0) {
            $preventiveService->ensureMonthlySchedules(now()->format('Y-m'));
        }

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Data {$btsBsc->nama} berhasil diperbarui.",
        ]);
    }

    public function destroy(Request $request, BtsBsc $btsBsc): RedirectResponse
    {
        if (! $request->user()->can('delete', $btsBsc)) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => $request->user()->canManage()
                    ? 'Data BTS/BSC tidak dapat dihapus karena masih digunakan oleh pelanggan.'
                    : 'Anda tidak memiliki akses untuk menghapus data BTS/BSC.',
            ]);
        }

        $btsBsc->delete();

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Data {$btsBsc->nama} berhasil dihapus.",
        ]);
    }

    /**
     * SPV / Manager menentukan tanggal jadwal & tim teknisi untuk slot preventive BTS/BSC.
     */
    public function schedulePreventive(Request $request, BtsPreventiveSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user->canSchedule(),
            403,
            'Hanya SPV, Manager, atau Coordinator Technical Support yang dapat menentukan jadwal preventive BTS/BSC.',
        );

        if ($schedule->status === BtsPreventiveSchedule::STATUS_COMPLETED) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'Jadwal preventive yang sudah selesai tidak dapat diubah.',
            ]);
        }

        $validated = $request->validate([
            'scheduled_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $dayOfWeek = Carbon::parse((string) $value)->dayOfWeekIso;
                    if ($dayOfWeek > 5) {
                        $fail('Jadwal preventive hanya dapat ditentukan pada hari kerja (Senin - Jumat).');
                    }
                },
            ],
            'assigned_technician_id' => ['required', 'integer', 'exists:users,id'],
            'team_technician_ids' => ['nullable', 'array'],
            'team_technician_ids.*' => ['integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $teamIds = array_values(array_unique(array_filter(
            array_map('intval', $validated['team_technician_ids'] ?? []),
            fn (int $id) => $id !== (int) $validated['assigned_technician_id'],
        )));

        $user->assertCanAssignTechnicians((int) $validated['assigned_technician_id'], $teamIds);

        $preventiveService = app(BtsPreventiveService::class);
        $workingWeeks = $preventiveService->getWorkingWeeks($schedule->period_month);
        $placedWeek = $preventiveService->resolveWeekForDate($validated['scheduled_date'], $workingWeeks, (int) $schedule->target_week);

        $schedule->update([
            'target_week' => $placedWeek,
            'scheduled_date' => $validated['scheduled_date'],
            'assigned_technician_id' => (int) $validated['assigned_technician_id'],
            'team_technician_ids' => $teamIds,
            'notes' => $validated['notes'] ?? null,
            'assigned_by' => $user->id,
            'status' => $schedule->status === BtsPreventiveSchedule::STATUS_IN_PROGRESS
                ? BtsPreventiveSchedule::STATUS_IN_PROGRESS
                : BtsPreventiveSchedule::STATUS_SCHEDULED,
        ]);

        $schedule->load(['btsBsc', 'assignedTechnician']);

        ActivityLogger::log(
            'UPDATE',
            'bts_preventive',
            "Menjadwalkan preventive {$schedule->btsBsc?->nama} (Visit #{$schedule->visit_sequence} - {$schedule->period_month}) untuk {$schedule->assignedTechnician?->name} pada {$validated['scheduled_date']}",
            $schedule,
            $schedule->reference_code,
            [
                'bts_nama' => $schedule->btsBsc?->nama,
                'period_month' => $schedule->period_month,
                'visit_sequence' => $schedule->visit_sequence,
                'scheduled_date' => $validated['scheduled_date'],
            ],
            $user,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Jadwal preventive {$schedule->btsBsc?->nama} (Visit #{$schedule->visit_sequence}) berhasil ditetapkan.",
        ]);
    }

    /**
     * Tim teknisi (atau SPV/Manager) memulai pekerjaan preventive BTS/BSC.
     */
    public function startPreventive(Request $request, BtsPreventiveSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = $schedule->assigned_technician_id === $user->id
            || in_array($user->id, $schedule->team_technician_ids ?? [], true);

        abort_unless(
            $isAssigned || $user->canSchedule(),
            403,
            'Anda tidak terdaftar pada tim preventive ini.',
        );

        if ($schedule->status !== BtsPreventiveSchedule::STATUS_SCHEDULED) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'Hanya jadwal berstatus Terjadwal yang dapat dimulai.',
            ]);
        }

        $schedule->update([
            'status' => BtsPreventiveSchedule::STATUS_IN_PROGRESS,
            'started_at' => now(),
        ]);

        $schedule->load('btsBsc');

        ActivityLogger::log(
            'UPDATE',
            'bts_preventive',
            "Memulai kegiatan preventive {$schedule->btsBsc?->nama} (Visit #{$schedule->visit_sequence} - {$schedule->period_month})",
            $schedule,
            $schedule->reference_code,
            null,
            $user,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Preventive {$schedule->btsBsc?->nama} (Visit #{$schedule->visit_sequence}) dimulai.",
        ]);
    }

    /**
     * Tim teknisi (atau SPV/Manager) menyelesaikan preventive & mencatat hasil kegiatan
     * agar otomatis masuk ke menu Rekap Kegiatan.
     */
    public function completePreventive(Request $request, BtsPreventiveSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = $schedule->assigned_technician_id === $user->id
            || in_array($user->id, $schedule->team_technician_ids ?? [], true);

        abort_unless(
            $isAssigned || $user->canSchedule(),
            403,
            'Anda tidak terdaftar pada tim preventive ini.',
        );

        if ($schedule->status !== BtsPreventiveSchedule::STATUS_IN_PROGRESS) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'Silakan klik tombol Mulai terlebih dahulu sebelum mengisi hasil dan menyelesaikan kegiatan.',
            ]);
        }

        $validated = $request->validate([
            'result_summary' => ['required', 'string', 'min:3', 'max:3000'],
            'checklist_data' => ['nullable'],
            'docx_file' => ['nullable', 'file', 'max:35840'],
        ]);

        $checklistData = $validated['checklist_data'] ?? null;
        if (is_string($checklistData)) {
            $decoded = json_decode($checklistData, true);
            $checklistData = is_array($decoded) ? $decoded : null;
        }

        $schedule->load('btsBsc');
        $docxPath = ActivityDocxStorage::store(
            $request,
            'bts-preventive',
            'Preventive_BTS_' . ($schedule->btsBsc?->nama ?? 'BTS') . '_' . $schedule->reference_code,
            $schedule->docx_path,
        );

        // Photo dokumentasi hanya dimasukkan ke file Word (.docx) dan tidak disimpan ke database
        $schedule->update([
            'status' => BtsPreventiveSchedule::STATUS_WAITING_VALIDATION,
            'started_at' => $schedule->started_at ?? now(),
            'completed_at' => now(),
            'completed_by' => $user->id,
            'result_summary' => $validated['result_summary'],
            'checklist_data' => $checklistData,
            'docx_path' => $docxPath,
            'attachments' => [],
            'validation_notes' => null,
        ]);

        ActivityLogger::log(
            'SUBMIT_VALIDATION',
            'bts_preventive',
            "Mengirim laporan preventive {$schedule->btsBsc?->nama} (Visit #{$schedule->visit_sequence} - {$schedule->period_month}) untuk validasi & TTD Atasan",
            $schedule,
            $schedule->reference_code,
            [
                'bts_nama' => $schedule->btsBsc?->nama,
                'result_summary' => $validated['result_summary'],
            ],
            $user,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Laporan preventive {$schedule->btsBsc?->nama} dikirim untuk validasi & TTD Atasan (Coordinator / SPV / Manager).",
        ]);
    }

    public function validatePreventive(Request $request, BtsPreventiveSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user->canSchedule(),
            403,
            'Hanya Coordinator Technical Support, SPV, atau Manager yang dapat memvalidasi kegiatan ini.',
        );

        if ($schedule->status !== BtsPreventiveSchedule::STATUS_WAITING_VALIDATION) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Kegiatan ini tidak berada pada tahap Menunggu Validasi.',
            ]);
        }

        $validated = $request->validate([
            'approved' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'supervisor_signer_name' => ['nullable', 'string', 'max:120'],
            'supervisor_signature' => ['nullable', 'string'],
        ]);

        $schedule->load('btsBsc');

        if ($validated['approved']) {
            if (empty($validated['supervisor_signature'])) {
                return back()->withErrors([
                    'supervisor_signature' => 'Tanda tangan Atasan wajib dibubuhkan untuk menyetujui Preventive BTS/BSC.',
                ]);
            }

            $signerName = trim((string) ($validated['supervisor_signer_name'] ?: $user->name));
            ActivityDocxStorage::embedSupervisorSignature(
                $schedule->docx_path,
                $validated['supervisor_signature'],
                $signerName,
            );

            $checklist = is_array($schedule->checklist_data) ? $schedule->checklist_data : [];
            $checklist['signatures'] = array_merge($checklist['signatures'] ?? [], [
                'customer_name' => $signerName,
                'customer_signed' => true,
            ]);

            $schedule->update([
                'status' => BtsPreventiveSchedule::STATUS_COMPLETED,
                'checklist_data' => $checklist,
                'validated_by' => $user->id,
                'validated_at' => now(),
                'validation_notes' => $validated['notes'] ?? null,
            ]);

            ActivityLogger::log(
                'VALIDATE_APPROVED',
                'bts_preventive',
                "Memvalidasi & menandatangani preventive {$schedule->btsBsc?->nama} (Visit #{$schedule->visit_sequence})",
                $schedule,
                $schedule->reference_code,
                ['validator' => $signerName, 'notes' => $validated['notes'] ?? null],
                $user,
            );

            return back()->with('toast', [
                'type' => 'success',
                'message' => "Preventive {$schedule->btsBsc?->nama} telah divalidasi & TTD Atasan berhasil disematkan ke file Word.",
            ]);
        }

        if (blank($validated['notes'] ?? null)) {
            return back()->withErrors([
                'notes' => 'Catatan alasan revisi wajib diisi saat menolak validasi.',
            ]);
        }

        $schedule->update([
            'status' => BtsPreventiveSchedule::STATUS_IN_PROGRESS,
            'validated_by' => $user->id,
            'validated_at' => now(),
            'validation_notes' => trim((string) $validated['notes']),
        ]);

        ActivityLogger::log(
            'VALIDATE_REJECTED',
            'bts_preventive',
            "Meminta revisi preventive {$schedule->btsBsc?->nama}: {$validated['notes']}",
            $schedule,
            $schedule->reference_code,
            ['notes' => $validated['notes']],
            $user,
        );

        return back()->with('toast', [
            'type' => 'warning',
            'message' => "Preventive {$schedule->btsBsc?->nama} dikembalikan ke teknisi untuk revisi.",
        ]);
    }

    public function downloadPreventiveDocx(BtsPreventiveSchedule $schedule)
    {
        return ActivityDocxStorage::download(
            $schedule->docx_path,
            'Preventive_BTS_' . ($schedule->btsBsc?->nama ?? 'BTS') . '_' . $schedule->reference_code,
        );
    }
}
