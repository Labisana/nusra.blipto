<?php

namespace App\Services;

use App\Enums\BtsStatus;
use App\Models\BtsBsc;
use App\Models\BtsPreventiveSchedule;
use Carbon\Carbon;

class BtsPreventiveService
{
    /**
     * Menghitung pembagian minggu (1..4) secara merata dari kuota bulanan BTS/BSC.
     * - 8x/bln -> 2x per minggu (M1, M2, M3, M4)
     * - 4x/bln -> 1x per minggu (M1, M2, M3, M4)
     * - 2x/bln -> selang-seling (M1 & M3 atau M2 & M4 agar beban mingguan seimbang)
     * - 1x/bln -> disebar ke M1..M4 berdasarkan urutan ID BTS
     */
    public function computeTargetWeek(int $btsId, int $quota, int $sequence): int
    {
        if ($quota >= 4) {
            return (($sequence - 1) % 4) + 1;
        }

        if ($quota === 3) {
            return min(4, $sequence);
        }

        if ($quota === 2) {
            $evenBts = ($btsId % 2 === 0);

            return $evenBts
                ? ($sequence === 1 ? 1 : 3)
                : ($sequence === 1 ? 2 : 4);
        }

        // quota === 1
        return (($btsId - 1) % 4) + 1;
    }

    /**
     * Memastikan seluruh BTS/BSC aktif yang memiliki jatah bulanan
     * otomatis memiliki slot jadwal preventive untuk periode bulan tertentu (YYYY-MM)
     * lengkap dengan pembagian minggu (1..4).
     */
    public function ensureMonthlySchedules(string $periodMonth): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
            $periodMonth = now()->format('Y-m');
        }

        $btsSites = BtsBsc::query()
            ->where('status', BtsStatus::Aktif)
            ->where('monthly_visit_quota', '>', 0)
            ->orderBy('id')
            ->get(['id', 'monthly_visit_quota']);

        if ($btsSites->isEmpty()) {
            return;
        }

        $existingSlots = BtsPreventiveSchedule::query()
            ->where('period_month', $periodMonth)
            ->get(['id', 'bts_bsc_id', 'visit_sequence', 'target_week'])
            ->groupBy('bts_bsc_id');

        $now = now();
        $toInsert = [];

        foreach ($btsSites as $bts) {
            $existingForBts = $existingSlots->get($bts->id, collect())->keyBy('visit_sequence');

            for ($seq = 1; $seq <= $bts->monthly_visit_quota; $seq++) {
                $week = $this->computeTargetWeek($bts->id, $bts->monthly_visit_quota, $seq);

                if (! $existingForBts->has($seq)) {
                    $toInsert[] = [
                        'bts_bsc_id' => $bts->id,
                        'period_month' => $periodMonth,
                        'visit_sequence' => $seq,
                        'target_week' => $week,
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

    /**
     * Mengatur ulang target_week pada bulan tertentu agar terdistribusi merata M1..M4.
     */
    public function syncTargetWeeksForPeriod(string $periodMonth): void
    {
        $btsQuotas = BtsBsc::query()->pluck('monthly_visit_quota', 'id');
        $rows = BtsPreventiveSchedule::query()
            ->where('period_month', $periodMonth)
            ->get();

        foreach ($rows as $row) {
            $quota = (int) ($btsQuotas[$row->bts_bsc_id] ?? 1);
            $week = $this->computeTargetWeek($row->bts_bsc_id, max(1, $quota), $row->visit_sequence);
            if ($row->target_week !== $week) {
                $row->update(['target_week' => $week]);
            }
        }
    }

    /**
     * Menghasilkan 4 periode minggu kerja (Senin - Jumat) untuk bulan YYYY-MM.
     *
     * @return array<int, array{week: int, label: string, start_date: string, end_date: string, range_label: string}>
     */
    public function getWorkingWeeks(string $periodMonth): array
    {
        $start = Carbon::createFromFormat('Y-m', $periodMonth)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // Kumpulkan seluruh hari kerja (Senin=1 .. Jumat=5) dikelompokkan berdasarkan Senin pekan tsb
        $isoBuckets = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            if ($cursor->dayOfWeekIso <= 5) {
                $mondayKey = $cursor->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
                $isoBuckets[$mondayKey][] = $cursor->copy();
            }
            $cursor->addDay();
        }

        $buckets = array_values($isoBuckets);

        // Jika dalam 1 bulan ada 5 pekan parsial (Senin-Jumat), gabungkan pekan ke-5 ke Minggu 4
        while (count($buckets) > 4) {
            $last = array_pop($buckets);
            $buckets[count($buckets) - 1] = array_merge($buckets[count($buckets) - 1], $last);
        }

        $shortMonths = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $shortDays = [
            1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min',
        ];

        $weeks = [];
        foreach ($buckets as $idx => $days) {
            $weekNum = $idx + 1;
            /** @var Carbon $firstDay */
            $firstDay = $days[0];
            /** @var Carbon $lastDay */
            $lastDay = $days[count($days) - 1];

            $mLabel = $shortMonths[$firstDay->month] ?? $firstDay->format('M');
            $rangeLabel = sprintf(
                '%s %d – %s %d %s',
                $shortDays[$firstDay->dayOfWeekIso] ?? '',
                $firstDay->day,
                $shortDays[$lastDay->dayOfWeekIso] ?? '',
                $lastDay->day,
                $mLabel,
            );

            $weeks[$weekNum] = [
                'week' => $weekNum,
                'label' => "Minggu {$weekNum}",
                'start_date' => $firstDay->format('Y-m-d'),
                'end_date' => $lastDay->format('Y-m-d'),
                'range_label' => $rangeLabel,
            ];
        }

        return $weeks;
    }

    /**
     * Menentukan minggu aktif default (1..4) berdasarkan tanggal hari ini.
     *
     * @param  array<int, array{week: int, start_date: string, end_date: string}>  $weeks
     */
    public function resolveCurrentWeek(string $periodMonth, array $weeks): int
    {
        if (empty($weeks)) {
            return 1;
        }

        if ($periodMonth !== now()->format('Y-m')) {
            return 1;
        }

        $today = now()->format('Y-m-d');
        foreach ($weeks as $w) {
            if ($today <= $w['end_date']) {
                return (int) $w['week'];
            }
        }

        return max(array_keys($weeks));
    }

    /**
     * Menentukan minggu kerja (1..4) berdasarkan tanggal penempatan (scheduled_date).
     *
     * @param  array<int, array{week: int, start_date: string, end_date: string}>  $weeks
     */
    public function resolveWeekForDate(?string $date, array $weeks, int $fallback = 1): int
    {
        if (blank($date) || empty($weeks)) {
            return max(1, min(4, $fallback));
        }

        $dateStr = Carbon::parse($date)->format('Y-m-d');
        foreach ($weeks as $w) {
            if ($dateStr <= $w['end_date']) {
                return (int) $w['week'];
            }
        }

        return (int) max(array_keys($weeks));
    }
}
