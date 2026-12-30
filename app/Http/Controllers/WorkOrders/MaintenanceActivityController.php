<?php

namespace App\Http\Controllers\WorkOrders;

use App\Enums\TransactionActivity;
use App\Enums\TransactionDirection;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Item;
use App\Models\MaintenanceActivity;
use App\Services\Inventory\StockTransactionService;
use App\Support\ActivityDocxStorage;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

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

        $matchedCustomer = MaintenanceActivity::findCustomerBySid($validated['sid'] ?? null);

        $activity->fill([
            'ticket_number' => $validated['ticket_number'],
            'subject' => $validated['subject'] ?? $activity->subject,
            'customer_name' => $matchedCustomer?->nama_pelanggan ?? $validated['customer_name'] ?? $activity->customer_name,
            'sid' => $validated['sid'] ?? $activity->sid,
            'customer_id' => $matchedCustomer?->id ?? $activity->customer_id,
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

    public function complete(Request $request, MaintenanceActivity $maintenance, StockTransactionService $stockService): RedirectResponse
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
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'docx_file' => ['nullable', 'file', 'max:35840'],
        ]);

        $reportData = null;
        if (! empty($validated['report_data'])) {
            $decoded = json_decode($validated['report_data'], true);
            if (is_array($decoded)) {
                $reportData = $decoded;
            }
        }

        // Resolve customer via SID (prioritas utama), atau customer_id yang dipilih di form
        $customer = MaintenanceActivity::findCustomerBySid($maintenance->sid)
            ?? (! empty($validated['customer_id']) ? Customer::find((int) $validated['customer_id']) : null)
            ?? $maintenance->customer;

        $docxPath = ActivityDocxStorage::store(
            $request,
            'maintenance',
            'Dokumentasi_Maintenance_' . ($customer?->nama_pelanggan ?? $maintenance->customer_name ?? 'Pelanggan') . '_' . ($maintenance->ticket_number ?? $maintenance->id),
            $maintenance->docx_path,
        );

        $maintenance->update([
            'customer_id' => $customer?->id ?? $maintenance->customer_id,
            'customer_name' => $customer?->nama_pelanggan ?? $maintenance->customer_name,
            'status' => MaintenanceActivity::STATUS_WAITING_VALIDATION,
            'result_summary' => $validated['result_summary'],
            'report_data' => $reportData,
            'docx_path' => $docxPath,
            'completed_by' => $user->id,
            'completed_at' => now(),
            'validation_notes' => null,
        ]);

        $syncNotes = [];
        if ($customer && is_array($reportData)) {
            // 1. Sinkronkan koordinat jika sebelumnya kosong di data pelanggan
            $koordinat = trim((string) ($reportData['tiket_pelanggan']['koordinat'] ?? ''));
            if ($koordinat !== '' && blank($customer->koordinat)) {
                $customer->update(['koordinat' => $koordinat]);
            }

            // 2. Sinkronkan C.1 Perangkat Eksisting yang Diganti pada aset pelanggan
            $replacedCount = 0;
            foreach (($reportData['perangkat_eksisting'] ?? []) as $ex) {
                if (! is_array($ex)) {
                    continue;
                }
                $snLama = trim((string) ($ex['sn_lama'] ?? ''));
                $perangkatLama = trim((string) ($ex['perangkat'] ?? ''));
                $statusLama = trim((string) ($ex['status_lama'] ?? 'Diganti'));

                if ($snLama === '' && $perangkatLama === '') {
                    continue;
                }

                $deviceQuery = CustomerDevice::query()->where('customer_id', $customer->id);
                if ($snLama !== '') {
                    $deviceQuery->where(function ($q) use ($snLama): void {
                        $q->whereRaw('LOWER(TRIM(serial_number)) = ?', [strtolower($snLama)])
                            ->orWhereRaw('LOWER(TRIM(mac_address)) = ?', [strtolower($snLama)]);
                    });
                } else {
                    $deviceQuery->where('jenis_perangkat', 'like', "%{$perangkatLama}%");
                }

                $existingDevice = $deviceQuery->first();
                if ($existingDevice) {
                    $existingDevice->update([
                        'status' => 'diganti',
                        'kondisi' => str_contains(strtolower($statusLama), 'rusak') ? 'rusak' : ($existingDevice->kondisi ?: 'diganti'),
                        'keterangan' => trim(($existingDevice->keterangan ? $existingDevice->keterangan.' | ' : '')."Diganti via Maintenance {$maintenance->ticket_number} ({$statusLama})"),
                    ]);
                    $replacedCount++;
                }
            }
            if ($replacedCount > 0) {
                $syncNotes[] = "{$replacedCount} perangkat eksisting diperbarui";
            }

            // 3. Sinkronkan C.2 Perangkat / Material Baru ke Gudang (Barang Keluar Maintenance) & Aset Pelanggan
            $warehouseLines = [];
            $newDevices = is_array($reportData['perangkat_baru_gudang'] ?? null) ? $reportData['perangkat_baru_gudang'] : [];
            $installedCount = 0;

            foreach ($newDevices as $nd) {
                if (! is_array($nd)) {
                    continue;
                }
                $itemId = ! empty($nd['item_id']) ? (int) $nd['item_id'] : null;
                $perangkatName = trim((string) ($nd['perangkat'] ?? ''));
                $snBaru = trim((string) ($nd['sn_baru'] ?? ''));
                $qty = max(1, (int) ($nd['qty'] ?? 1));
                $unit = trim((string) ($nd['unit'] ?? 'pcs'));
                $ket = trim((string) ($nd['keterangan'] ?? ''));

                if ($itemId) {
                    $item = Item::find($itemId);
                    if ($item) {
                        if ($item->isSerial() && $snBaru !== '') {
                            $warehouseLines[] = [
                                'item_id' => $item->id,
                                'quantity' => 1,
                                'serials' => [$snBaru],
                            ];
                        } elseif (! $item->isSerial()) {
                            $warehouseLines[] = [
                                'item_id' => $item->id,
                                'quantity' => $qty,
                                'serials' => [],
                            ];
                        }

                        // Catat ke aset perangkat pelanggan (customer_devices)
                        CustomerDevice::query()->create([
                            'customer_id' => $customer->id,
                            'category' => $item->isSerial() ? 'aktif' : 'pasif',
                            'jenis_perangkat' => $item->name,
                            'serial_number' => $snBaru !== '' ? $snBaru : null,
                            'jumlah' => $item->isSerial() ? 1 : $qty,
                            'satuan' => $item->unit ?: $unit,
                            'tahun_pasang' => (int) now()->year,
                            'tanggal_pasang' => now()->toDateString(),
                            'kondisi' => 'baik',
                            'status' => 'aktif',
                            'keterangan' => trim("Terpasang via Maintenance {$maintenance->ticket_number}".($ket !== '' ? " ({$ket})" : '')),
                        ]);
                        $installedCount++;
                    }
                } elseif ($perangkatName !== '') {
                    CustomerDevice::query()->create([
                        'customer_id' => $customer->id,
                        'category' => $snBaru !== '' ? 'aktif' : 'pasif',
                        'jenis_perangkat' => $perangkatName,
                        'serial_number' => $snBaru !== '' ? $snBaru : null,
                        'jumlah' => $qty,
                        'satuan' => $unit,
                        'tahun_pasang' => (int) now()->year,
                        'tanggal_pasang' => now()->toDateString(),
                        'kondisi' => 'baik',
                        'status' => 'aktif',
                        'keterangan' => trim("Terpasang via Maintenance {$maintenance->ticket_number}".($ket !== '' ? " ({$ket})" : '')),
                    ]);
                    $installedCount++;
                }
            }

            if ($warehouseLines !== []) {
                try {
                    $tx = $stockService->create(TransactionDirection::Out, [
                        'activity' => TransactionActivity::Maintenance->value,
                        'customer_id' => $customer->id,
                        'transaction_date' => now()->toDateString(),
                        'note' => "Otomatis dari Maintenance Tiket {$maintenance->ticket_number} ({$customer->nama_pelanggan})",
                        'items' => $warehouseLines,
                    ], $user);
                    $syncNotes[] = "Barang Keluar {$tx->reference} tercatat di Gudang";
                } catch (Throwable $e) {
                    Log::warning('Maintenance warehouse sync skipped', [
                        'ticket' => $maintenance->ticket_number,
                        'error' => $e->getMessage(),
                    ]);
                    $syncNotes[] = 'Catatan: stok gudang belum dipotong otomatis ('.$e->getMessage().')';
                }
            }

            if ($installedCount > 0) {
                $syncNotes[] = "{$installedCount} perangkat baru disinkronkan ke aset pelanggan";
            }
        }

        ActivityLogger::log(
            'maintenance_submitted_validation',
            'regular_activity',
            sprintf('Mengirim laporan Maintenance tiket %s (%s) untuk validasi Coordinator/SPV/Manager', $maintenance->ticket_number, $maintenance->customer_name ?? '-'),
            $maintenance,
            $maintenance->ticket_number,
            $syncNotes !== [] ? ['sync' => $syncNotes] : null,
            $user,
        );

        $toastMsg = "Laporan Maintenance {$maintenance->ticket_number} dikirim untuk validasi Coordinator / SPV / Manager.";
        if ($syncNotes !== []) {
            $toastMsg .= ' '.implode(' · ', $syncNotes).'.';
        }

        return back()->with('toast', [
            'type' => 'success',
            'message' => $toastMsg,
        ]);
    }

    public function validateReport(Request $request, MaintenanceActivity $maintenance): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canSchedule(), 403, 'Hanya Coordinator Technical Support, SPV, atau Manager yang dapat memvalidasi kegiatan ini.');

        if ($maintenance->status !== MaintenanceActivity::STATUS_WAITING_VALIDATION) {
            return back()->with('toast', [
                'type' => 'warning',
                'message' => 'Kegiatan maintenance ini tidak berada pada tahap Menunggu Validasi.',
            ]);
        }

        $validated = $request->validate([
            'approved' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['approved']) {
            $maintenance->update([
                'status' => MaintenanceActivity::STATUS_COMPLETED,
                'validated_by' => $user->id,
                'validated_at' => now(),
                'validation_notes' => $validated['notes'] ?? null,
            ]);

            ActivityLogger::log(
                'maintenance_validated',
                'regular_activity',
                sprintf('Memvalidasi kegiatan Maintenance tiket %s (%s)', $maintenance->ticket_number, $maintenance->customer_name ?? '-'),
                $maintenance,
                $maintenance->ticket_number,
                null,
                $user,
            );

            return back()->with('toast', [
                'type' => 'success',
                'message' => "Maintenance {$maintenance->ticket_number} berhasil divalidasi & diselesaikan.",
            ]);
        }

        if (blank($validated['notes'] ?? null)) {
            return back()->withErrors(['notes' => 'Catatan alasan revisi wajib diisi.']);
        }

        $maintenance->update([
            'status' => MaintenanceActivity::STATUS_IN_PROGRESS,
            'validated_by' => $user->id,
            'validated_at' => now(),
            'validation_notes' => trim((string) $validated['notes']),
        ]);

        ActivityLogger::log(
            'maintenance_rejected',
            'regular_activity',
            sprintf('Meminta revisi Maintenance tiket %s: %s', $maintenance->ticket_number, $validated['notes']),
            $maintenance,
            $maintenance->ticket_number,
            null,
            $user,
        );

        return back()->with('toast', [
            'type' => 'warning',
            'message' => "Maintenance {$maintenance->ticket_number} dikembalikan ke teknisi untuk revisi.",
        ]);
    }

    public function downloadDocx(MaintenanceActivity $maintenance)
    {
        return ActivityDocxStorage::download(
            $maintenance->docx_path,
            'Dokumentasi_Maintenance_' . ($maintenance->customer_name ?? 'Pelanggan') . '_' . ($maintenance->ticket_number ?? $maintenance->id),
        );
    }
}
