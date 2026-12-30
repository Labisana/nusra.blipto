<?php

namespace App\Http\Controllers\WorkOrders;

use App\Http\Controllers\Controller;
use App\Models\CustomerVisitSchedule;
use App\Support\ActivityDocxStorage;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomerVisitController extends Controller
{
    public function schedule(Request $request, CustomerVisitSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->canSchedule(), 403, 'Hanya SPV, Manager, atau Coordinator Technical Support yang dapat mengatur jadwal visit pelanggan.');

        $validated = $request->validate([
            'scheduled_date' => ['required', 'date'],
            'assigned_technician_id' => ['required', 'integer', 'exists:users,id'],
            'team_technician_ids' => ['nullable', 'array'],
            'team_technician_ids.*' => ['integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $teamIds = collect($validated['team_technician_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id !== (int) $validated['assigned_technician_id'])
            ->unique()
            ->values()
            ->all();

        $user->assertCanAssignTechnicians((int) $validated['assigned_technician_id'], $teamIds);

        $nextStatus = $schedule->status === CustomerVisitSchedule::STATUS_PENDING_SCHEDULE
            ? CustomerVisitSchedule::STATUS_SCHEDULED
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
            'customer_visit_scheduled',
            'regular_activity',
            sprintf(
                'Menjadwalkan regular visit %s (%s) pada %s',
                $schedule->customer?->nama_pelanggan ?? 'Pelanggan',
                $schedule->cycleLabel(),
                $validated['scheduled_date'],
            ),
            $schedule,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Jadwal regular visit pelanggan berhasil disimpan.',
        ]);
    }

    public function start(Request $request, CustomerVisitSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = (int) $schedule->assigned_technician_id === $user->id
            || in_array($user->id, array_map('intval', $schedule->team_technician_ids ?? []), true);

        abort_unless($isAssigned || $user->canSchedule(), 403, 'Anda tidak memiliki akses memulai visit ini.');

        if ($schedule->status !== CustomerVisitSchedule::STATUS_SCHEDULED) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Jadwal visit harus berstatus Terjadwal terlebih dahulu.',
            ]);
        }

        $schedule->update([
            'status' => CustomerVisitSchedule::STATUS_IN_PROGRESS,
            'started_at' => now(),
        ]);

        ActivityLogger::log(
            'customer_visit_started',
            'regular_activity',
            sprintf('Memulai regular visit pelanggan %s (%s)', $schedule->customer?->nama_pelanggan ?? '-', $schedule->reference_code),
            $schedule,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Regular visit pelanggan dimulai. Silakan isi hasil kunjungan setelah selesai.',
        ]);
    }

    public function complete(Request $request, CustomerVisitSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = (int) $schedule->assigned_technician_id === $user->id
            || in_array($user->id, array_map('intval', $schedule->team_technician_ids ?? []), true);

        abort_unless($isAssigned || $user->canSchedule(), 403, 'Anda tidak memiliki akses menyelesaikan visit ini.');

        if ($schedule->status !== CustomerVisitSchedule::STATUS_IN_PROGRESS) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Klik tombol Mulai Visit terlebih dahulu sebelum mengisi hasil.',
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
            'reguler-visit',
            'BA_Reguler_Visit_' . ($schedule->customer?->nama_pelanggan ?? 'Pelanggan') . '_' . $schedule->reference_code,
            $schedule->docx_path,
        );

        $schedule->update([
            'status' => CustomerVisitSchedule::STATUS_WAITING_VALIDATION,
            'result_summary' => trim($validated['result_summary']),
            'checklist_data' => $checklistData,
            'docx_path' => $docxPath,
            'completed_at' => now(),
            'completed_by' => $user->id,
            'validation_notes' => null,
        ]);

        ActivityLogger::log(
            'customer_visit_submitted_validation',
            'regular_activity',
            sprintf('Mengirim laporan regular visit pelanggan %s (%s) untuk validasi Coordinator/SPV/Manager', $schedule->customer?->nama_pelanggan ?? '-', $schedule->reference_code),
            $schedule,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Hasil regular visit pelanggan dikirim untuk validasi Coordinator / SPV / Manager.',
        ]);
    }

    public function validateReport(Request $request, CustomerVisitSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canSchedule(), 403, 'Hanya Coordinator Technical Support, SPV, atau Manager yang dapat memvalidasi kegiatan ini.');

        if ($schedule->status !== CustomerVisitSchedule::STATUS_WAITING_VALIDATION) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Kegiatan ini tidak berada pada tahap Menunggu Validasi.',
            ]);
        }

        $validated = $request->validate([
            'approved' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['approved']) {
            $schedule->update([
                'status' => CustomerVisitSchedule::STATUS_COMPLETED,
                'validated_by' => $user->id,
                'validated_at' => now(),
                'validation_notes' => $validated['notes'] ?? null,
            ]);

            ActivityLogger::log(
                'customer_visit_validated',
                'regular_activity',
                sprintf('Memvalidasi regular visit pelanggan %s (%s)', $schedule->customer?->nama_pelanggan ?? '-', $schedule->reference_code),
                $schedule,
            );

            return back()->with('toast', [
                'type' => 'success',
                'message' => 'Regular visit pelanggan berhasil divalidasi & diselesaikan.',
            ]);
        }

        if (blank($validated['notes'] ?? null)) {
            return back()->withErrors(['notes' => 'Catatan alasan revisi wajib diisi.']);
        }

        $schedule->update([
            'status' => CustomerVisitSchedule::STATUS_IN_PROGRESS,
            'validated_by' => $user->id,
            'validated_at' => now(),
            'validation_notes' => trim((string) $validated['notes']),
        ]);

        ActivityLogger::log(
            'customer_visit_rejected',
            'regular_activity',
            sprintf('Meminta revisi regular visit pelanggan %s: %s', $schedule->customer?->nama_pelanggan ?? '-', $validated['notes']),
            $schedule,
        );

        return back()->with('toast', [
            'type' => 'warning',
            'message' => 'Regular visit pelanggan dikembalikan ke teknisi untuk revisi.',
        ]);
    }

    public function downloadDocx(CustomerVisitSchedule $schedule)
    {
        return ActivityDocxStorage::download(
            $schedule->docx_path,
            'BA_Reguler_Visit_' . ($schedule->customer?->nama_pelanggan ?? 'Pelanggan') . '_' . $schedule->reference_code,
        );
    }
}
