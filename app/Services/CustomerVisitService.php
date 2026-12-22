<?php

namespace App\Services;

use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\CustomerVisitSchedule;

class CustomerVisitService
{
    /**
     * Mengenali siklus visit dari kolom `customers.visit` (mis. "/1Bulan", "/1 Bulan", "/3Bulan", "/3 Bulan").
     */
    public function parseVisitCycle(?string $visit): ?string
    {
        $normalized = strtolower(preg_replace('/\s+/', '', (string) $visit));
        if ($normalized === '') {
            return null;
        }

        if (str_contains($normalized, '1bulan') || $normalized === '1' || $normalized === '/1') {
            return CustomerVisitSchedule::CYCLE_MONTHLY;
        }

        if (str_contains($normalized, '3bulan') || $normalized === '3' || $normalized === '/3') {
            return CustomerVisitSchedule::CYCLE_QUARTERLY;
        }

        return null;
    }

    /**
     * Menentukan kloter bulan (1, 2, atau 3) untuk periode YYYY-MM dalam siklus 3 bulanan:
     * - Kloter 1: Jan, Apr, Jul, Okt
     * - Kloter 2: Feb, Mei, Agu, Nov
     * - Kloter 3: Mar, Jun, Sep, Des
     */
    public function quarterSlotForMonth(string $periodMonth): int
    {
        if (! preg_match('/^\d{4}-(\d{2})$/', $periodMonth, $m)) {
            $monthNum = (int) now()->format('n');
        } else {
            $monthNum = (int) $m[1];
        }

        return (($monthNum - 1) % 3) + 1;
    }

    public function quarterMonthsLabel(int $slot): string
    {
        return match ($slot) {
            1 => 'Jan / Apr / Jul / Okt',
            2 => 'Feb / Mei / Agu / Nov',
            default => 'Mar / Jun / Sep / Des',
        };
    }

    /**
     * Menghasilkan slot jadwal regular visit pelanggan untuk periode bulan YYYY-MM:
     * - Pelanggan aktif dengan visit /1 Bulan: muncul SEMUA di bulan berjalan.
     * - Pelanggan aktif dengan visit /3 Bulan: total akumulasi dibagi rata menjadi 3 kloter bulan
     *   (masing-masing 1/3 dari total) dan munculkan kloter sesuai bulan berjalan.
     *
     * @return array{
     *   period_month: string,
     *   quarter_slot: int,
     *   quarter_months_label: string,
     *   total_1_bulan: int,
     *   total_3_bulan_all: int,
     *   total_3_bulan_this_month: int,
     *   total_target_this_month: int
     * }
     */
    public function ensureMonthlySchedules(string $periodMonth): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periodMonth)) {
            $periodMonth = now()->format('Y-m');
        }

        $quarterSlot = $this->quarterSlotForMonth($periodMonth);

        $activeCustomers = Customer::query()
            ->where('status', CustomerStatus::Aktif)
            ->whereNotNull('visit')
            ->where('visit', '!=', '')
            ->orderBy('id')
            ->get(['id', 'visit']);

        $monthlyIds = [];
        $quarterlyIds = [];

        foreach ($activeCustomers as $cust) {
            $cycle = $this->parseVisitCycle($cust->visit);
            if ($cycle === CustomerVisitSchedule::CYCLE_MONTHLY) {
                $monthlyIds[] = (int) $cust->id;
            } elseif ($cycle === CustomerVisitSchedule::CYCLE_QUARTERLY) {
                $quarterlyIds[] = (int) $cust->id;
            }
        }

        // Bagi total pelanggan /3 Bulan secara merata ke 3 kloter (slot 1, 2, 3)
        $quarterlyForThisMonth = [];
        foreach ($quarterlyIds as $idx => $custId) {
            $slot = ($idx % 3) + 1;
            if ($slot === $quarterSlot) {
                $quarterlyForThisMonth[] = $custId;
            }
        }

        $existingCustomerIds = CustomerVisitSchedule::query()
            ->where('period_month', $periodMonth)
            ->pluck('customer_id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();

        $now = now();
        $toInsert = [];

        foreach ($monthlyIds as $idx => $custId) {
            if (isset($existingCustomerIds[$custId])) {
                continue;
            }
            $toInsert[] = [
                'customer_id' => $custId,
                'period_month' => $periodMonth,
                'visit_cycle' => CustomerVisitSchedule::CYCLE_MONTHLY,
                'quarter_slot' => 0,
                'target_week' => ($idx % 4) + 1,
                'status' => CustomerVisitSchedule::STATUS_PENDING_SCHEDULE,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($quarterlyForThisMonth as $idx => $custId) {
            if (isset($existingCustomerIds[$custId])) {
                continue;
            }
            $toInsert[] = [
                'customer_id' => $custId,
                'period_month' => $periodMonth,
                'visit_cycle' => CustomerVisitSchedule::CYCLE_QUARTERLY,
                'quarter_slot' => $quarterSlot,
                'target_week' => ($idx % 4) + 1,
                'status' => CustomerVisitSchedule::STATUS_PENDING_SCHEDULE,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($toInsert)) {
            foreach (array_chunk($toInsert, 200) as $chunk) {
                CustomerVisitSchedule::query()->insertOrIgnore($chunk);
            }
        }

        return [
            'period_month' => $periodMonth,
            'quarter_slot' => $quarterSlot,
            'quarter_months_label' => $this->quarterMonthsLabel($quarterSlot),
            'total_1_bulan' => count($monthlyIds),
            'total_3_bulan_all' => count($quarterlyIds),
            'total_3_bulan_this_month' => count($quarterlyForThisMonth),
            'total_target_this_month' => count($monthlyIds) + count($quarterlyForThisMonth),
        ];
    }
}
