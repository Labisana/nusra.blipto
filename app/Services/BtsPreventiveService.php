<?php

namespace App\Services;

use App\Enums\BtsStatus;
use App\Models\BtsBsc;
use App\Models\BtsPreventiveSchedule;

class BtsPreventiveService
{
    /**
     * Memastikan seluruh BTS/BSC aktif yang memiliki jatah bulanan
     * otomatis memiliki slot jadwal preventive untuk periode bulan tertentu (YYYY-MM).
     * Berulang otomatis setiap bulan tanpa menimpa slot yang sudah ada.
     */
    public function ensureMonthlySchedules(string $periodMonth): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
            $periodMonth = now()->format('Y-m');
        }

        $btsSites = BtsBsc::query()
            ->where('status', BtsStatus::Aktif)
            ->where('monthly_visit_quota', '>', 0)
            ->get(['id', 'monthly_visit_quota']);

        if ($btsSites->isEmpty()) {
            return;
        }

        $existingSlots = BtsPreventiveSchedule::query()
            ->where('period_month', $periodMonth)
            ->get(['bts_bsc_id', 'visit_sequence'])
            ->groupBy('bts_bsc_id')
            ->map(fn ($rows) => $rows->pluck('visit_sequence')->all());

        $now = now();
        $toInsert = [];

        foreach ($btsSites as $bts) {
            $existing = $existingSlots->get($bts->id, []);
            for ($seq = 1; $seq <= $bts->monthly_visit_quota; $seq++) {
                if (! in_array($seq, $existing, true)) {
                    $toInsert[] = [
                        'bts_bsc_id' => $bts->id,
                        'period_month' => $periodMonth,
                        'visit_sequence' => $seq,
                        'status' => BtsPreventiveSchedule::STATUS_PENDING_SCHEDULE,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        if (! empty($toInsert)) {
            BtsPreventiveSchedule::query()->insert($toInsert);
        }
    }
}
