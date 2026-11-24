<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerDevice;
use Illuminate\Database\Seeder;

class CustomerDeviceSeeder extends Seeder
{
    public function run(): void
    {
        $customers = Customer::all();

        if ($customers->isEmpty()) {
            return;
        }

        foreach ($customers as $index => $customer) {
            // Tahun pemasangan berjenjang untuk keperluan demo rekap tahunan (2024, 2025, 2026)
            $years = [2024, 2025, 2026];
            $baseYear = $years[$index % count($years)];

            // 1. Perangkat Aktif (Active Devices)
            // A. ONT / ONU
            CustomerDevice::query()->create([
                'customer_id' => $customer->id,
                'category' => 'aktif',
                'jenis_perangkat' => 'ONT/ONU',
                'merk' => 'ZTE',
                'tipe_model' => 'ZXHN F609 V9',
                'serial_number' => 'ZTEG' . str_pad((string) ($index + 1), 6, '0', STR_PAD_LEFT),
                'mac_address' => '74:B5:7E:' . sprintf('%02X:%02X:%02X', $index + 1, ($index * 7) % 256, ($index * 13) % 256),
                'spesifikasi' => '1 GE + 3 FE + 1 POTS + WiFi 2.4GHz GPON ONT',
                'jumlah' => 1,
                'satuan' => 'Unit',
                'tahun_pasang' => $baseYear,
                'tanggal_pasang' => "{$baseYear}-02-15",
                'kondisi' => 'Baik',
                'status' => 'Terpasang',
                'lokasi_titik' => 'Ruang Utama / Server Rak',
                'keterangan' => 'Perangkat utama terminasi FO pelanggan dari ODP',
            ]);

            // B. Router
            $routerModels = [
                ['merk' => 'Mikrotik', 'tipe' => 'RB750Gr3 (hEX)', 'spec' => '5x Gigabit Ethernet, Dual-Core 880MHz, 256MB RAM'],
                ['merk' => 'Mikrotik', 'tipe' => 'CCR1009-7G-1C-1S+', 'spec' => '9-Core Cloud Core Router, 1x SFP+, 7x Gigabit'],
                ['merk' => 'Mikrotik', 'tipe' => 'RB4011iGS+RM', 'spec' => '10x Gigabit Ethernet, 1x SFP+ 10Gbps, Quad-Core 1.4GHz'],
            ];
            $chosenRouter = $routerModels[$index % count($routerModels)];

            CustomerDevice::query()->create([
                'customer_id' => $customer->id,
                'category' => 'aktif',
                'jenis_perangkat' => 'Router',
                'merk' => $chosenRouter['merk'],
                'tipe_model' => $chosenRouter['tipe'],
                'serial_number' => 'MTK-' . $baseYear . '-' . str_pad((string) ($index + 101), 4, '0', STR_PAD_LEFT),
                'mac_address' => '48:8F:5A:' . sprintf('%02X:%02X:%02X', $index + 5, ($index * 11) % 256, ($index * 17) % 256),
                'spesifikasi' => $chosenRouter['spec'],
                'jumlah' => 1,
                'satuan' => 'Unit',
                'tahun_pasang' => $baseYear,
                'tanggal_pasang' => "{$baseYear}-02-15",
                'kondisi' => 'Baik',
                'status' => 'Terpasang',
                'lokasi_titik' => 'Rack Mount / Meja NOC',
                'keterangan' => 'Core routing & Bandwidth Management',
            ]);

            // C. Access Point (untuk sebagian pelanggan)
            if ($index % 2 === 0) {
                CustomerDevice::query()->create([
                    'customer_id' => $customer->id,
                    'category' => 'aktif',
                    'jenis_perangkat' => 'Access Point',
                    'merk' => 'Ruijie Reyee',
                    'tipe_model' => 'RG-RAP2200(E)',
                    'serial_number' => 'RJ-RAP-' . str_pad((string) ($index + 501), 5, '0', STR_PAD_LEFT),
                    'mac_address' => '00:1A:2B:' . sprintf('%02X:%02X:%02X', $index + 12, ($index * 3) % 256, ($index * 9) % 256),
                    'spesifikasi' => 'Dual-Band Gigabit Ceiling Mount AP, MU-MIMO Wave2 1267Mbps',
                    'jumlah' => 2,
                    'satuan' => 'Unit',
                    'tahun_pasang' => $baseYear,
                    'tanggal_pasang' => "{$baseYear}-03-10",
                    'kondisi' => 'Baik',
                    'status' => 'Terpasang',
                    'lokasi_titik' => 'Plafon Lt. 1 & Lt. 2',
                    'keterangan' => 'WiFi operasional staff dan tamu',
                ]);
            }

            // 2. Perangkat Pasif (Passive Devices / Materials)
            // A. Drop Cable Fiber Optic
            $cableLength = 75 + (($index * 25) % 150);
            CustomerDevice::query()->create([
                'customer_id' => $customer->id,
                'category' => 'pasif',
                'jenis_perangkat' => 'Drop Core Fiber Optik',
                'merk' => 'Preformed / Fiberhome',
                'tipe_model' => 'Drop Cable 1 Core G.657A',
                'spesifikasi' => 'Single Mode, 1 Core with Messenger Wire Outdoor',
                'jumlah' => $cableLength,
                'satuan' => 'Meter',
                'tahun_pasang' => $baseYear,
                'tanggal_pasang' => "{$baseYear}-02-15",
                'kondisi' => 'Baik',
                'status' => 'Terpasang',
                'lokasi_titik' => 'Jalur Tiang Distribusi ke Rumah Pelanggan',
                'keterangan' => "Panjang tarikan kabel {$cableLength} meter, redaman -19.5 dBm",
            ]);

            // B. Roset FO / OTB Mini
            CustomerDevice::query()->create([
                'customer_id' => $customer->id,
                'category' => 'pasif',
                'jenis_perangkat' => 'Roset Optik / Wall Outlet',
                'merk' => 'BLiP Standard',
                'tipe_model' => 'Roset FO 2 Port SC-UPC',
                'spesifikasi' => 'Indoor Wall Mount Box, termasuk Adapter SC-UPC',
                'jumlah' => 1,
                'satuan' => 'Unit',
                'tahun_pasang' => $baseYear,
                'tanggal_pasang' => "{$baseYear}-02-15",
                'kondisi' => 'Baik',
                'status' => 'Terpasang',
                'lokasi_titik' => 'Dinding Dekat Stopkontak Utama',
                'keterangan' => 'Titik terminasi kabel drop core indoor',
            ]);

            // C. Patch Cord FO
            CustomerDevice::query()->create([
                'customer_id' => $customer->id,
                'category' => 'pasif',
                'jenis_perangkat' => 'Patch Cord Fiber Optik',
                'merk' => 'Netlink',
                'tipe_model' => 'Patch Cord SC/UPC to SC/UPC 3m Simplex',
                'spesifikasi' => 'Simplex Single Mode 2.0mm LSZH Yellow, Panjang 3 Meter',
                'jumlah' => 2,
                'satuan' => 'Pcs',
                'tahun_pasang' => $baseYear,
                'tanggal_pasang' => "{$baseYear}-02-15",
                'kondisi' => 'Baik',
                'status' => 'Terpasang',
                'lokasi_titik' => 'Koneksi Roset ke ONT/ONU',
                'keterangan' => 'Kabel jumper optik transmisi data',
            ]);

            // D. Kabel UTP / LAN
            CustomerDevice::query()->create([
                'customer_id' => $customer->id,
                'category' => 'pasif',
                'jenis_perangkat' => 'Kabel UTP / LAN Cat6',
                'merk' => 'Belden',
                'tipe_model' => 'Cat6 UTP 4 Pair 24 AWG',
                'spesifikasi' => 'Gigabit Ethernet Cable Indoor',
                'jumlah' => 20,
                'satuan' => 'Meter',
                'tahun_pasang' => $baseYear,
                'tanggal_pasang' => "{$baseYear}-02-15",
                'kondisi' => 'Baik',
                'status' => 'Terpasang',
                'lokasi_titik' => 'Jalur ONT ke Router & Switch',
                'keterangan' => 'Crimping RJ45 AMP original',
            ]);
        }
    }
}
