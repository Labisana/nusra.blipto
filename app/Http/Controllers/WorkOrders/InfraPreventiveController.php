<?php

namespace App\Http\Controllers\WorkOrders;

use App\Http\Controllers\Controller;
use App\Models\InfraPreventiveSchedule;
use App\Support\ActivityDocxStorage;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InfraPreventiveController extends Controller
{
    public function schedule(Request $request, InfraPreventiveSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->canSchedule(), 403, 'Hanya SPV, Manager, atau Coordinator Technical Support yang dapat mengatur jadwal Preventive Infra.');

        if ($schedule->status === InfraPreventiveSchedule::STATUS_COMPLETED) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'Jadwal Preventive Infra yang sudah selesai tidak dapat diubah.',
            ]);
        }

        $validated = $request->validate([
            'scheduled_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (Carbon::parse((string) $value)->dayOfWeekIso > 5) {
                        $fail('Jadwal Preventive Infra hanya dapat ditentukan pada hari kerja (Senin - Jumat).');
                    }
                },
            ],
            'assigned_technician_id' => ['required', 'integer', 'exists:users,id'],
            'team_technician_ids' => ['nullable', 'array'],
            'team_technician_ids.*' => ['integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $teamIds = collect($validated['team_technician_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id !== (int) $validated['assigned_technician_id'])
            ->unique()
            ->values()
            ->all();

        $user->assertCanAssignTechnicians((int) $validated['assigned_technician_id'], $teamIds);

        $nextStatus = $schedule->status === InfraPreventiveSchedule::STATUS_PENDING_SCHEDULE
            ? InfraPreventiveSchedule::STATUS_SCHEDULED
            : $schedule->status;

        $preventiveService = app(\App\Services\BtsPreventiveService::class);
        $workingWeeks = $preventiveService->getWorkingWeeks($schedule->period_month);
        $placedWeek = $preventiveService->resolveWeekForDate($validated['scheduled_date'], $workingWeeks, (int) $schedule->target_week);

        $schedule->update([
            'target_week' => $placedWeek,
            'scheduled_date' => $validated['scheduled_date'],
            'assigned_technician_id' => (int) $validated['assigned_technician_id'],
            'team_technician_ids' => $teamIds,
            'notes' => $validated['notes'] ?? null,
            'assigned_by' => $user->id,
            'status' => $nextStatus,
        ]);

        ActivityLogger::log(
            'infra_preventive_scheduled',
            'regular_activity',
            sprintf(
                'Menjadwalkan Preventive Infra %s (Visit #%d/%d) pada %s',
                $schedule->segment?->nama_segmen ?? $schedule->reference_code,
                $schedule->visit_sequence,
                $schedule->monthly_quota,
                $validated['scheduled_date'],
            ),
            $schedule,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Jadwal Preventive Infra berhasil disimpan.',
        ]);
    }

    public function start(Request $request, InfraPreventiveSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = (int) $schedule->assigned_technician_id === $user->id
            || in_array($user->id, array_map('intval', $schedule->team_technician_ids ?? []), true);

        abort_unless($isAssigned || $user->canSchedule(), 403, 'Anda tidak memiliki akses memulai Preventive Infra ini.');

        if ($schedule->status !== InfraPreventiveSchedule::STATUS_SCHEDULED) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Jadwal Preventive Infra harus berstatus Terjadwal terlebih dahulu.',
            ]);
        }

        $schedule->update([
            'status' => InfraPreventiveSchedule::STATUS_IN_PROGRESS,
            'started_at' => now(),
        ]);

        ActivityLogger::log(
            'infra_preventive_started',
            'regular_activity',
            sprintf('Memulai Preventive Infra %s (%s)', $schedule->segment?->nama_segmen ?? '-', $schedule->reference_code),
            $schedule,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Preventive Infra dimulai. Silakan lengkapi checklist, foto, tanda tangan, dan unduh Word setelah selesai.',
        ]);
    }

    public function complete(Request $request, InfraPreventiveSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = (int) $schedule->assigned_technician_id === $user->id
            || in_array($user->id, array_map('intval', $schedule->team_technician_ids ?? []), true);

        abort_unless($isAssigned || $user->canSchedule(), 403, 'Anda tidak memiliki akses menyelesaikan Preventive Infra ini.');

        if ($schedule->status !== InfraPreventiveSchedule::STATUS_IN_PROGRESS) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Klik tombol Mulai Preventive terlebih dahulu sebelum mengisi hasil.',
            ]);
        }

        $validated = $request->validate([
            'result_summary' => ['required', 'string', 'max:2000'],
            'checklist_data' => ['nullable', 'string'],
            'docx_file' => ['nullable', 'file', 'max:35840'],
        ]);

        $checklistData = null;
        if (! empty($validated['checklist_data'])) {
            $decoded = json_decode($validated['checklist_data'], true);
            if (is_array($decoded)) {
                $checklistData = $decoded;
            }
        }

        $docxPath = ActivityDocxStorage::store(
            $request,
            'preventive-infra',
            'Preventive_Infra_' . ($schedule->segment?->segmen_id ?? 'Segmen') . '_' . $schedule->reference_code,
            $schedule->docx_path,
        );

        $schedule->update([
            'status' => InfraPreventiveSchedule::STATUS_COMPLETED,
            'result_summary' => trim($validated['result_summary']),
            'checklist_data' => $checklistData,
            'docx_path' => $docxPath,
            'completed_at' => now(),
            'completed_by' => $user->id,
        ]);

        ActivityLogger::log(
            'infra_preventive_completed',
            'regular_activity',
            sprintf('Menyelesaikan Preventive Infra %s (%s)', $schedule->segment?->nama_segmen ?? '-', $schedule->reference_code),
            $schedule,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Hasil Preventive Infra berhasil disimpan.',
        ]);
    }

    public function downloadDocx(InfraPreventiveSchedule $schedule)
    {
        return ActivityDocxStorage::download(
            $schedule->docx_path,
            'Preventive_Infra_' . ($schedule->segment?->segmen_id ?? 'Segmen') . '_' . $schedule->reference_code,
        );
    }
}
