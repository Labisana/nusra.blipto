<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Seeder;

class ActivityLogSeeder extends Seeder
{
    public function run(): void
    {
        $spv = User::where('role', Role::Spv)->first() ?? User::first();
        $manager = User::where('role', Role::Manager)->first() ?? $spv;
        $admin = User::where('role', Role::Admin)->first() ?? $spv;
        $teknisi = User::where('role', Role::Teknisi)->first() ?? $spv;

        $logs = [];

        // 1. Initial master stock items
        $firstItem = Item::first();
        if ($firstItem) {
            $logs[] = [
                'user_id' => $spv?->id,
                'user_name' => $spv?->name ?? 'Supervisor Gudang',
                'user_role' => $spv?->role?->value ?? 'spv',
                'action' => 'CREATE',
                'module' => 'stok',
                'subject_type' => Item::class,
                'subject_id' => $firstItem->id,
                'subject_ref' => $firstItem->code,
                'description' => "Menambahkan master barang {$firstItem->name} ({$firstItem->code})",
                'properties' => json_encode(['type' => $firstItem->type->value ?? (string) $firstItem->type, 'min_stock' => $firstItem->min_stock]),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subDays(3)->setTime(8, 30),
            ];
        }

        // 2. Incoming stock transactions
        $inTx = StockTransaction::where('direction', 'in')->first();
        if ($inTx) {
            $logs[] = [
                'user_id' => $spv?->id,
                'user_name' => $spv?->name ?? 'Supervisor Gudang',
                'user_role' => $spv?->role?->value ?? 'spv',
                'action' => 'CREATE',
                'module' => 'barang_masuk',
                'subject_type' => StockTransaction::class,
                'subject_id' => $inTx->id,
                'subject_ref' => $inTx->reference,
                'description' => "Membuat transaksi Barang Masuk {$inTx->reference} (Pengadaan Baru)",
                'properties' => json_encode(['direction' => 'in', 'activity' => 'in_procurement']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subDays(2)->setTime(9, 15),
            ];

            $logs[] = [
                'user_id' => $manager?->id,
                'user_name' => $manager?->name ?? 'Branch Manager',
                'user_role' => $manager?->role?->value ?? 'manager',
                'action' => 'APPROVE',
                'module' => 'barang_masuk',
                'subject_type' => StockTransaction::class,
                'subject_id' => $inTx->id,
                'subject_ref' => $inTx->reference,
                'description' => "Menyetujui transaksi Barang Masuk {$inTx->reference}",
                'properties' => json_encode(['status' => 'approved']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subDays(2)->setTime(9, 45),
            ];
        }

        // 3. Customer registrations
        $customers = Customer::limit(2)->get();
        foreach ($customers as $c) {
            $logs[] = [
                'user_id' => $admin?->id,
                'user_name' => $admin?->name ?? 'Administrator',
                'user_role' => $admin?->role?->value ?? 'admin',
                'action' => 'CREATE',
                'module' => 'pelanggan',
                'subject_type' => Customer::class,
                'subject_id' => $c->id,
                'subject_ref' => $c->customer_id,
                'description' => "Menambahkan pelanggan baru {$c->nama_pelanggan} ({$c->customer_id})",
                'properties' => json_encode(['paket' => $c->paket_layanan, 'status' => $c->status->value ?? (string) $c->status]),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subDays(1)->setTime(10, 0),
            ];
        }

        // 4. Work Orders
        $workOrders = WorkOrder::with(['customer', 'assignedTechnician'])->limit(3)->get();
        if ($workOrders->count() > 0) {
            foreach ($workOrders as $wo) {
                $logs[] = [
                    'user_id' => $admin?->id,
                    'user_name' => $admin?->name ?? 'Administrator',
                    'user_role' => $admin?->role?->value ?? 'admin',
                    'action' => 'CREATE',
                    'module' => 'work_order',
                    'subject_type' => WorkOrder::class,
                    'subject_id' => $wo->id,
                    'subject_ref' => $wo->wo_number,
                    'description' => "Membuat Work Order {$wo->wo_number} untuk pelanggan {$wo->customer?->nama_pelanggan}",
                    'properties' => json_encode(['customer_id' => $wo->customer_id, 'status' => $wo->status->value ?? (string) $wo->status]),
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                    'created_at' => now()->subDay()->setTime(10, 5),
                ];

                if ($wo->assigned_technician_id) {
                    $logs[] = [
                        'user_id' => $spv?->id,
                        'user_name' => $spv?->name ?? 'Supervisor Gudang',
                        'user_role' => $spv?->role?->value ?? 'spv',
                        'action' => 'SCHEDULE',
                        'module' => 'work_order',
                        'subject_type' => WorkOrder::class,
                        'subject_id' => $wo->id,
                        'subject_ref' => $wo->wo_number,
                        'description' => "Menjadwalkan Work Order {$wo->wo_number} ke teknisi " . ($wo->assignedTechnician?->name ?? 'Teknisi Lapangan'),
                        'properties' => json_encode(['technician' => $wo->assignedTechnician?->name, 'scheduled_at' => $wo->scheduled_at]),
                        'ip_address' => '127.0.0.1',
                        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                        'created_at' => now()->subDay()->setTime(11, 0),
                    ];
                }
            }
        } else {
            // Sample work order logs
            $logs[] = [
                'user_id' => $admin?->id,
                'user_name' => $admin?->name ?? 'Administrator',
                'user_role' => $admin?->role?->value ?? 'admin',
                'action' => 'CREATE',
                'module' => 'work_order',
                'subject_type' => WorkOrder::class,
                'subject_id' => 1,
                'subject_ref' => 'WO-202611-0001',
                'description' => 'Membuat Work Order WO-202611-0001 (Instalasi Pelanggan Baru)',
                'properties' => json_encode(['customer' => 'PT Nusa Raya Solusindo', 'service' => 'Dedicated Fiber 100 Mbps']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subDay()->setTime(10, 5),
            ];

            $logs[] = [
                'user_id' => $spv?->id,
                'user_name' => $spv?->name ?? 'Supervisor Gudang',
                'user_role' => $spv?->role?->value ?? 'spv',
                'action' => 'SCHEDULE',
                'module' => 'work_order',
                'subject_type' => WorkOrder::class,
                'subject_id' => 1,
                'subject_ref' => 'WO-202611-0001',
                'description' => 'Menjadwalkan Work Order WO-202611-0001 ke Teknisi Lapangan (22 Nov 2026 13:00)',
                'properties' => json_encode(['technician' => 'Budi Santoso', 'scheduled_at' => '2026-11-22 13:00:00']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subDay()->setTime(11, 0),
            ];

            $logs[] = [
                'user_id' => $teknisi?->id,
                'user_name' => $teknisi?->name ?? 'Teknisi Lapangan',
                'user_role' => $teknisi?->role?->value ?? 'teknisi',
                'action' => 'START',
                'module' => 'work_order',
                'subject_type' => WorkOrder::class,
                'subject_id' => 1,
                'subject_ref' => 'WO-202611-0001',
                'description' => 'Teknisi memulai pelaksanaan instalasi Work Order WO-202611-0001 di lokasi',
                'properties' => json_encode(['location' => 'Site Gedung Cyber Lt 2']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Linux; Android 14; SM-G998B)',
                'created_at' => now()->subDay()->setTime(13, 10),
            ];

            $logs[] = [
                'user_id' => $teknisi?->id,
                'user_name' => $teknisi?->name ?? 'Teknisi Lapangan',
                'user_role' => $teknisi?->role?->value ?? 'teknisi',
                'action' => 'SUBMIT_REPORT',
                'module' => 'work_order',
                'subject_type' => WorkOrder::class,
                'subject_id' => 1,
                'subject_ref' => 'WO-202611-0001',
                'description' => 'Teknisi mengirim formulir penyelesaian instalasi WO-202611-0001 (menunggu verifikasi SPV)',
                'properties' => json_encode(['onu_ont' => 'ZTE F609', 'rx_power' => '-19.2 dBm', 'status' => 'waiting_verification']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Linux; Android 14; SM-G998B)',
                'created_at' => now()->subDay()->setTime(15, 30),
            ];

            $logs[] = [
                'user_id' => $spv?->id,
                'user_name' => $spv?->name ?? 'Supervisor Gudang',
                'user_role' => $spv?->role?->value ?? 'spv',
                'action' => 'APPROVE',
                'module' => 'work_order',
                'subject_type' => WorkOrder::class,
                'subject_id' => 1,
                'subject_ref' => 'WO-202611-0001',
                'description' => 'Menyetujui verifikasi instalasi WO-202611-0001 & mengaktifkan status pelanggan',
                'properties' => json_encode(['verified_at' => now()->subDay()->setTime(16, 0)->toIso8601String()]),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subDay()->setTime(16, 0),
            ];
        }

        // 5. Outgoing stock transactions
        $outTx = StockTransaction::where('direction', 'out')->first();
        if ($outTx) {
            $logs[] = [
                'user_id' => $spv?->id,
                'user_name' => $spv?->name ?? 'Supervisor Gudang',
                'user_role' => $spv?->role?->value ?? 'spv',
                'action' => 'CREATE',
                'module' => 'barang_keluar',
                'subject_type' => StockTransaction::class,
                'subject_id' => $outTx->id,
                'subject_ref' => $outTx->reference,
                'description' => "Membuat pengeluaran barang {$outTx->reference} untuk instalasi",
                'properties' => json_encode(['direction' => 'out', 'activity' => 'out_installation']),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
                'created_at' => now()->subHours(5),
            ];
        }

        foreach ($logs as $logData) {
            ActivityLog::query()->create($logData);
        }
    }
}
