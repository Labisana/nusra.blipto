<?php

namespace App\Http\Controllers\WorkOrders;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceActivity;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MaintenanceActivityController extends Controller
{
    /**
     * Simpan jadwal & penugasan lokal untuk tiket Maintenance (read-only terhadap Portego).
     */
    public function schedule(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->canSchedule(), 403, 'Hanya SPV, Manager, atau Coordinator Technical Support yang dapat menjadwalkan kegiatan maintenance.');

        $validated = $request->validate([
            'portego_ticket_id' => ['required', 'string', 'max:100'],
            'ticket_number' => ['required', 'string', 'max:100'],
            'subject' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'sid' => ['nullable', 'string', 'max:100'],
            'scheduled_date' => ['required', 'date'],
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

        $activity = MaintenanceActivity::query()->firstOrNew([
            'portego_ticket_id' => $validated['portego_ticket_id'],
        ]);

        $nextStatus = $activity->exists && $activity->status === MaintenanceActivity::STATUS_IN_PROGRESS
            ? MaintenanceActivity::STATUS_IN_PROGRESS
            : MaintenanceActivity::STATUS_SCHEDULED;

        $activity->fill([
            'ticket_number' => $validated['ticket_number'],
            'subject' => $validated['subject'] ?? $activity->subject,
            'customer_name' => $validated['customer_name'] ?? $activity->customer_name,
            'sid' => $validated['sid'] ?? $activity->sid,
            'scheduled_date' => $validated['scheduled_date'],
            'assigned_technician_id' => (int) $validated['assigned_technician_id'],
            'team_technician_ids' => $teamIds,
            'notes' => $validated['notes'] ?? null,
            'assigned_by' => $user->id,
            'status' => $nextStatus,
        ]);
        $activity->save();

        ActivityLogger::log(
            'maintenance_scheduled',
            'regular_activity',
            sprintf('Menjadwalkan Maintenance tiket %s (%s) pada %s', $activity->ticket_number, $activity->customer_name ?? '-', $validated['scheduled_date']),
            $activity,
            $activity->ticket_number,
            null,
            $user,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Jadwal Maintenance tiket {$activity->ticket_number} berhasil disimpan.",
        ]);
    }

    public function start(Request $request, MaintenanceActivity $maintenance): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = (int) $maintenance->assigned_technician_id === $user->id
            || in_array($user->id, array_map('intval', $maintenance->team_technician_ids ?? []), true);

        abort_unless($isAssigned || $user->canSchedule(), 403, 'Anda tidak memiliki akses memulai kegiatan maintenance ini.');

        if ($maintenance->status !== MaintenanceActivity::STATUS_SCHEDULED) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Jadwal maintenance harus berstatus Terjadwal terlebih dahulu.',
            ]);
        }

        $maintenance->update([
            'status' => MaintenanceActivity::STATUS_IN_PROGRESS,
            'started_at' => now(),
        ]);

        ActivityLogger::log(
            'maintenance_started',
            'regular_activity',
            sprintf('Memulai kegiatan Maintenance tiket %s (%s)', $maintenance->ticket_number, $maintenance->customer_name ?? '-'),
            $maintenance,
            $maintenance->ticket_number,
            null,
            $user,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Kegiatan Maintenance {$maintenance->ticket_number} dimulai.",
        ]);
    }

    public function complete(Request $request, MaintenanceActivity $maintenance): RedirectResponse
    {
        $user = $request->user();
        $isAssigned = (int) $maintenance->assigned_technician_id === $user->id
            || in_array($user->id, array_map('intval', $maintenance->team_technician_ids ?? []), true);

        abort_unless($isAssigned || $user->canSchedule(), 403, 'Anda tidak memiliki akses menyelesaikan kegiatan maintenance ini.');

        if ($maintenance->status !== MaintenanceActivity::STATUS_IN_PROGRESS) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Klik tombol Mulai terlebih dahulu sebelum menyelesaikan kegiatan maintenance.',
            ]);
        }

        $validated = $request->validate([
            'result_summary' => ['required', 'string', 'max:4000'],
            'report_data' => ['nullable', 'string'],
        ]);

        $reportData = null;
        if (! empty($validated['report_data'])) {
            $decoded = json_decode($validated['report_data'], true);
            if (is_array($decoded)) {
                $reportData = $decoded;
            }
        }

        $maintenance->update([
            'status' => MaintenanceActivity::STATUS_COMPLETED,
            'result_summary' => $validated['result_summary'],
            'report_data' => $reportData,
            'completed_by' => $user->id,
            'completed_at' => now(),
        ]);

        ActivityLogger::log(
            'maintenance_completed',
            'regular_activity',
            sprintf('Menyelesaikan kegiatan Maintenance tiket %s (%s)', $maintenance->ticket_number, $maintenance->customer_name ?? '-'),
            $maintenance,
            $maintenance->ticket_number,
            null,
            $user,
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Kegiatan Maintenance {$maintenance->ticket_number} berhasil diselesaikan.",
        ]);
    }
}
