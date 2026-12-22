<?php

namespace App\Services;

use App\Models\FiberOpticSegment;
use App\Models\InfraPreventiveSchedule;

class InfraPreventiveService
{
    /**
     * Parse target visit bulanan dari kolom `fiber_optic_segments.target_month`
     * (mis. "4 x 1 Bulan", "2 x 1 Bulan", "2x 1 Bulan", "2X1 Bulan").
     */
    public function parseMonthlyQuota(?string $targetMonth): int
    {
        $raw = trim((string) $targetMonth);
        if ($raw === '') {
            return 0;
        }

        if (preg_match('/(\d+)\s*x/i', $raw, $m)) {
            return max(0, (int) $m[1]);
        }

        if (preg_match('/^(\d+)/', $raw, $m)) {
            return max(0, (int) $m[1]);
        }

        return 0;
    }

    /**
     * Membagi slot visit bulanan secara merata ke Minggu 1..4 (Senin - Jumat).
     */
    public function computeTargetWeek(int $segmentId, int $quota, int $sequence): int
    {
        if ($quota >= 4) {
            return (($sequence - 1) % 4) + 1;
        }

        if ($quota === 3) {
            return min(4, $sequence);
        }

        if ($quota === 2) {
            return ($segmentId % 2 === 0)
                ? ($sequence === 1 ? 1 : 3)
                : ($sequence === 1 ? 2 : 4);
        }

        return (($segmentId - 1) % 4) + 1;
    }

    /**
     * Memastikan seluruh segmen Infrastruktur FO yang memiliki target visit bulanan
     * otomatis memiliki slot jadwal Preventive Infra untuk periode bulan YYYY-MM.
     *
     * @return array{period_month: string, total_segments: int, total_slots: int, backbone_slots: int, distribusi_slots: int}
     */
    public function ensureMonthlySchedules(string $periodMonth): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
            $periodMonth = now()->format('Y-m');
        }

        $segments = FiberOpticSegment::query()
            ->orderBy('id')
            ->get(['id', 'klasifikasi', 'target_month']);

        $existingKeys = InfraPreventiveSchedule::query()
            ->where('period_month', $periodMonth)
            ->get(['fiber_optic_segment_id', 'visit_sequence'])
            ->map(fn ($r) => $r->fiber_optic_segment_id.':'.$r->visit_sequence)
            ->flip()
            ->all();

        $now = now();
        $toInsert = [];
        $totalSegmentsWithTarget = 0;
        $totalSlots = 0;
        $backboneSlots = 0;
        $distribusiSlots = 0;

        foreach ($segments as $seg) {
            $quota = $this->parseMonthlyQuota($seg->target_month);
            if ($quota <= 0) {
                continue;
            }

            $totalSegmentsWithTarget++;
            $totalSlots += $quota;
            if (strtolower((string) $seg->klasifikasi) === 'backbone') {
                $backboneSlots += $quota;
            } else {
                $distribusiSlots += $quota;
            }

            for ($seq = 1; $seq <= $quota; $seq++) {
                $key = $seg->id.':'.$seq;
                if (isset($existingKeys[$key])) {
                    continue;
                }

                $toInsert[] = [
                    'fiber_optic_segment_id' => $seg->id,
                    'period_month' => $periodMonth,
                    'visit_sequence' => $seq,
                    'monthly_quota' => $quota,
                    'target_week' => $this->computeTargetWeek($seg->id, $quota, $seq),
                    'status' => InfraPreventiveSchedule::STATUS_PENDING_SCHEDULE,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (! empty($toInsert)) {
            foreach (array_chunk($toInsert, 200) as $chunk) {
                InfraPreventiveSchedule::query()->insertOrIgnore($chunk);
            }
        }

        return [
            'period_month' => $periodMonth,
            'total_segments' => $totalSegmentsWithTarget,
            'total_slots' => $totalSlots,
            'backbone_slots' => $backboneSlots,
            'distribusi_slots' => $distribusiSlots,
        ];
    }
}
