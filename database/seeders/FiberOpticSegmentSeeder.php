<?php

namespace Database\Seeders;

use App\Models\FiberOpticSegment;
use Illuminate\Database\Seeder;

class FiberOpticSegmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = [
            [1, 'NSR-MTR-BB-001', 'JL.Airlangga-Panca Usaha-Tumpang Sari-Selaparan-TGH Faesal', 'MATARAM', 'Backbone', 'Udara', 96, 8000, '4 x 1 Bulan'],
            [2, 'NSR-MTR-DIST-001', 'Jl.Flamboyan-Pariwisata-Transmigrasi-Gora1', 'MATARAM', 'Distribusi', 'Udara', 24, 4000, '2 x 1 Bulan'],
            [3, 'NSR-MTR-DIST-002', 'Jl.WR Supratman-Arif Rahman-Sriwijaya-Bung Karno', 'MATARAM', 'Distribusi', 'Udara', 24, 2500, '2 x 1 Bulan'],
            [4, 'NSR-MTR-DIST-003', 'Jl.Pejanggik-Kebudayaan-Tenun-Selaparang', 'MATARAM', 'Distribusi', 'Udara', 24, 4000, '2 x 1 Bulan'],
            [5, 'NSR-MTR-DIST-004', 'Jl.Peternakan-Gora1', 'MATARAM', 'Distribusi', 'Udara', 24, 2000, '2 x 1 Bulan'],
            [6, 'NSR-MTR-DIST-005', 'Jl.Amir Hamzan-Ismail Marzuki-AA Gede Ngurah', 'MATARAM', 'Distribusi', 'Udara', 24, 4000, '2 x 1 Bulan'],
            [7, 'NSR-MTR-DIST-006', 'Jl.Nalaya-Khairil Anwar-Nagapasa-Brawijaya', 'MATARAM', 'Distribusi', 'Udara', 24, 2000, '2 x 1 Bulan'],
            [8, 'NSR-MTR-DIST-007', 'Jl.Sandubaya', 'MATARAM', 'Distribusi', 'Udara', 24, 2000, '2 x 1 Bulan'],
            [9, 'NSR-MTR-DIST-008', 'Jl.Lalu Mesir-Prabu Rangkasari', 'MATARAM', 'Distribusi', 'Udara', 24, 4000, '2 x 1 Bulan'],
            [10, 'NSR-MTR-DIST-009', 'Jl.Caturwarga-Udayana', 'MATARAM', 'Distribusi', 'Udara', 24, 1000, '2 x 1 Bulan'],
            [11, 'NSR-MTR-DIST-010', 'Jl.Pendidikan-Langko', 'MATARAM', 'Distribusi', 'Udara', 12, 800, '2 x 1 Bulan'],
            [12, 'NSR-MTR-BB-002', 'Jl.Airlangga-Gajahmada-Dr Sujono', 'MATARAM', 'Backbone', 'Udara', 144, 4000, '4 x 1 Bulan'],
            [13, 'NSR-MTR-DIST-011', 'Jl.Majapahit', 'MATARAM', 'Distribusi', 'Udara', 6, 600, '2 x 1 Bulan'],
            [14, 'NSR-MTR-DIST-012', 'Jl.Pemuda', 'MATARAM', 'Distribusi', 'Udara', 6, 600, '2 x 1 Bulan'],
            [15, 'NSR-MTR-DIST-013', 'Jl.Pramuka', 'MATARAM', 'Distribusi', 'Udara', 24, 1000, '2 x 1 Bulan'],
            [16, 'NSR-MTR-DIST-014', 'Jl.Gora2', 'MATARAM', 'Distribusi', 'Udara', 6, 1000, '2 x 1 Bulan'],
            [17, 'NSR-MTR-BB-003', 'Jl. Dr Sujono (Lingkar Selatan)', 'MATARAM', 'Backbone', 'Udara', 96, 3000, '4 x 1 Bulan'],
            [18, 'NSR-MTR-DIST-015', 'Jl. Langko', 'MATARAM', 'Distribusi', 'Udara', 24, 1800, '2 x 1 Bulan'],
            [19, 'NSR-MTR-DIST-017', 'Jl. Terusan Bung Hatta - Jl. Sudirman', 'MATARAM', 'Distribusi', 'Udara', 24, 4000, '2 x 1 Bulan'],
            [20, 'NSR-MTR-DIST-018', 'Jl.Sandubaya - Grimax', 'MATARAM', 'Distribusi', 'Udara', 24, 2200, '2x 1 Bulan'],
            [21, 'NSR-MTR-DIST-019', 'Jl.Sriwijaya - Epicentrum', 'MATARAM', 'Distribusi', 'Udara', 24, 650, '2x 1 Bulan'],
            [22, 'NSR-MTR-DIST-020', 'Jl.Pendidikan', 'MATARAM', 'Distribusi', 'Udara', 24, 1500, '2 x 1 Bulan'],
            [23, 'NSR-MTR-DIST-021', 'Jl.Gn Kawi - Jl.Panjitilar Negara', 'MATARAM', 'Distribusi', 'Udara', 6, 1450, '2 x 1 Bulan'],
            [24, 'NSR-MTR-DIST-016', 'Jl. Bengkel Merembu', 'KEDIRI', 'Distribusi', 'Udara', 24, 2850, '2 x 1 Bulan'],
            [25, 'NSR-KDR-DIST-001', 'Jl.TGh Faesal-Raya Kediri', 'KEDIRI', 'Distribusi', 'Udara', 6, 1700, '2 x 1 Bulan'],
            [26, 'NSR-KDR-DIST-002', 'Jl.Raya Kediri', 'KEDIRI', 'Distribusi', 'Udara', 24, 5000, '2 x 1 Bulan'],
            [27, 'NSR-KTA-DIST-001', 'Jl.Raya Kuta-Pariwisata Pantai Kuta', 'KUTA', 'Distribusi', 'Udara', 24, 1200, '2 x 1 Bulan'],
            [28, 'NSR-KTA-DIST-002', 'Jl. Mawun', 'KUTA', 'Distribusi', 'Udara', 24, 4000, '2 x 1 Bulan'],
            [29, 'NSR-KTA-DIST-003', 'Jl. Merendeng', 'KUTA', 'Distribusi', 'Udara', 24, 2000, '2 x 1 Bulan'],
            [30, 'NSR-PRY-DIST-001', 'Jl.TGH Lopan-Ahmad Yani', 'PRAYA', 'Distribusi', 'Udara', 24, 700, '2 x 1 Bulan'],
            [31, 'NSR-PRY-BB-001', 'Jl. Gajah Mada-Jl. Sultan Hasanudin-Jl. Rinjani-Sulawesi-Soekarno Hatta', 'PRAYA', 'Backbone', 'Udara', 96, 3800, '4 x 1 Bulan'],
            [32, 'NSR-PRY-DIST-002', 'Jl.Sukarno-Hatta-Jl.Pahlawan', 'PRAYA', 'Distribusi', 'Udara', 6, 1670, '2 x 1 Bulan'],
            [33, 'NSR-PMG-BB-001', 'Jl.Senggigi Pemenang-Pemenang Tanjung', 'PEMENANG', 'Backbone', 'Udara', 96, 9300, '4 x 1 Bulan'],
            [34, 'NSR-PMG-DIST-001', 'Jl.Bangsal', 'PEMENANG', 'Distribusi', 'Udara', 24, 1200, '2 x 1 Bulan'],
            [35, 'NSR-PMG-DIST-002', 'Jl.Pantai Sira', 'PEMENANG', 'Distribusi', 'Udara', 24, 4000, '2 x 1 Bulan'],
            [36, 'NSR-PMG-DIST-003', 'Jl.Pantai Medana', 'PEMENANG', 'Distribusi', 'Udara', 12, 1600, '2 x 1 Bulan'],
            [37, 'NSR-PMG-DIST-004', 'Jl.Pantai Sorong Jukung', 'PEMENANG', 'Distribusi', 'Udara', 24, 1200, '2 x 1 Bulan'],
            [38, 'NSR-PMG-DIST-005', 'Jl.Raya Tanjung', 'PEMENANG', 'Distribusi', 'Udara', 12, 500, '2 x 1 Bulan'],
            [39, 'NSR-PMG-DIST-006', 'Jl.H Mansur', 'PEMENANG', 'Distribusi', 'Udara', 4, 500, '2 x 1 Bulan'],
            [40, 'NSR-TRW-DIST-001', 'Jl.Ikan Peri-Sunset Point', 'TRAWANGAN', 'Distribusi', 'Udara', 24, 1500, '2 x 1 Bulan'],
            [41, 'NSR-TRW-DIST-002', 'Jl.Manta-Mahi mahi-Villa Kelapa', 'TRAWANGAN', 'Distribusi', 'Udara', 48, 2000, '2 x 1 Bulan'],
            [42, 'NSR-TRW-DIST-003', 'Jl.Gurita-Jl.Ikan Hiu', 'TRAWANGAN', 'Distribusi', 'Udara', 48, 1200, '2 x 1 Bulan'],
            [43, 'NSR-TRW-DIST-004', 'Jl. Ikan Kima', 'TRAWANGAN', 'Distribusi', 'Udara', 6, 800, '2 x 1 Bulan'],
            [44, 'NSR-TRW-DIST-005', 'Jl. Ikan Hiu - Sunset Point', 'TRAWANGAN', 'Distribusi', 'Udara', 48, 1350, '2 x 1 Bulan'],
            [45, 'NSR-SBW-DIST-001', 'Jl. Garuda', 'SUMBAWA', 'Distribusi', 'Udara', 12, 1200, '2 x 1 Bulan'],
            [46, 'NSR-SBW-DIST-002', 'Jl. Garuda 1', 'SUMBAWA', 'Distribusi', 'Udara', 24, 2500, '2 x 1 Bulan'],
            [47, 'NSR-SKT-DIST-001', 'Jl. Raya Sekotong', 'Lombok Barat', 'Distribusi', 'Udara', 24, 2000, '2 x 1 Bulan'],
            [48, 'NSR-BMA-DIST-001', 'Jl. Soekarno Hatta-Pendidikan-Garuda', 'Bima', 'Distribusi', 'Udara', 24, 1000, '2 x 1 Bulan'],
            [49, 'NSR-BMA-DIST-002', 'Jl. Soekarno - Hatta', 'Bima', 'Distribusi', 'Udara', 24, 2500, '2X1 Bulan'],
            [50, 'NSR-MKS-DIST-001', 'Jl.Pajonga Dg Ngalle-Jl Opu Daeng Risadju - Jl Botolempangan', 'MAKASSAR', 'Backbone', 'Udara', 48, 3000, '2 x 1 Bulan'],
            [51, 'NSR-MKS-DIST-002', 'Jl. Botolempangan - Jl. RA Kartini - Bosowa Tower', 'MAKASSAR', 'Backbone', 'Udara', 48, 1600, '2 x 1 Bulan'],
            [52, 'NSR-MLK-DIST-001', 'Jl. Raya Pasir Putih', 'MALUK', 'Distribusi', 'Udara', 96, 865, '2 x 1 Bulan'],
            [53, 'NSR-MLK-DIST-002', 'Jl. Raya Pasir Putih-Jl.Raya Maluk-Jl.Mangga', 'MALUK', 'Distribusi', 'Udara', 96, 770, '2 x 1 Bulan'],
        ];

        foreach ($rows as [$no, $segmenId, $namaSegmen, $areaKota, $klasifikasi, $letakKabel, $jumlahCore, $panjangKabel, $targetMonth]) {
            FiberOpticSegment::query()->updateOrCreate(
                ['segmen_id' => $segmenId],
                [
                    'no' => $no,
                    'nama_segmen' => trim($namaSegmen),
                    'area_kota' => trim($areaKota),
                    'klasifikasi' => $klasifikasi,
                    'letak_kabel' => $letakKabel,
                    'jumlah_core' => $jumlahCore,
                    'panjang_kabel' => $panjangKabel,
                    'target_month' => trim($targetMonth),
                ],
            );
        }
    }
}
