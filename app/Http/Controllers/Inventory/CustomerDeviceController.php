<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerDeviceController extends Controller
{
    /**
     * Halaman Rekap Tahunan Perangkat Aktif & Pasif di Pelanggan.
     */
    public function rekap(Request $request): Response
    {
        abort_if($request->user()->isTeknisi(), 403, 'Akses menu rekap perangkat tidak diizinkan untuk teknisi.');

        $year = $request->input('year', date('Y'));
        $category = $request->input('category', 'semua');
        $status = $request->input('status', 'semua');
        $kondisi = $request->input('kondisi', 'semua');
        $cabang = $request->input('cabang', 'semua');
        $q = $request->string('q')->toString();

        $query = CustomerDevice::query()
            ->with(['customer.btsBsc'])
            ->year($year)
            ->category($category)
            ->status($status)
            ->condition($kondisi)
            ->search($q)
            ->when($cabang !== 'semua' && filled($cabang), function ($query) use ($cabang) {
                $query->whereHas('customer', fn ($q) => $q->where('cabang', $cabang));
            })
            ->orderBy('tahun_pasang', 'desc')
            ->orderBy('customer_id')
            ->orderBy('category');

        $devices = $query->get()->map(fn (CustomerDevice $d) => [
            'id' => $d->id,
            'customer_id' => $d->customer_id,
            'customer_name' => $d->customer?->nama_pelanggan ?? '-',
            'customer_cid' => $d->customer?->cid ?? '-',
            'customer_cabang' => $d->customer?->cabang ?? '-',
            'customer_area' => $d->customer?->area ?? '-',
            'category' => $d->category,
            'jenis_perangkat' => $d->jenis_perangkat,
            'merk' => $d->merk,
            'tipe_model' => $d->tipe_model,
            'serial_number' => $d->serial_number,
            'mac_address' => $d->mac_address,
            'spesifikasi' => $d->spesifikasi,
            'jumlah' => (float) $d->jumlah,
            'satuan' => $d->satuan,
            'tahun_pasang' => (int) $d->tahun_pasang,
            'tanggal_pasang' => $d->tanggal_pasang?->format('Y-m-d'),
            'kondisi' => $d->kondisi,
            'status' => $d->status,
            'lokasi_titik' => $d->lokasi_titik,
            'keterangan' => $d->keterangan,
        ]);

        // Ringkasan KPI Statistik
        $allDevicesQuery = CustomerDevice::query();

        $stats = [
            'total_perangkat' => CustomerDevice::query()->count(),
            'total_aktif' => CustomerDevice::query()->where('category', 'aktif')->count(),
            'total_pasif' => CustomerDevice::query()->where('category', 'pasif')->count(),
            'total_pelanggan_berperangkat' => CustomerDevice::query()->distinct('customer_id')->count('customer_id'),
            'tahun_terpilih' => $year === 'semua' ? 'Semua Tahun' : (string) $year,
            'tahun_aktif_count' => CustomerDevice::query()->year($year)->where('category', 'aktif')->count(),
            'tahun_pasif_count' => CustomerDevice::query()->year($year)->where('category', 'pasif')->count(),
            'kondisi_baik' => CustomerDevice::query()->year($year)->where('kondisi', 'Baik')->count(),
            'kondisi_perlu_ganti' => CustomerDevice::query()->year($year)->whereIn('kondisi', ['Rusak', 'Perlu Penggantian'])->count(),
        ];

        // Daftar tahun yang ada di database untuk filter
        $availableYears = CustomerDevice::query()
            ->select('tahun_pasang')
            ->distinct()
            ->orderBy('tahun_pasang', 'desc')
            ->pluck('tahun_pasang')
            ->toArray();

        if (!in_array((int) date('Y'), $availableYears)) {
            array_unshift($availableYears, (int) date('Y'));
        }

        // Daftar cabang
        $availableCabangs = Customer::query()
            ->whereNotNull('cabang')
            ->distinct()
            ->pluck('cabang')
            ->toArray();

        // Breakdown per tahun (untuk tren grafik/rekap tahunan)
        $rekapPerTahun = CustomerDevice::query()
            ->select('tahun_pasang', 'category', DB::raw('count(*) as count'), DB::raw('sum(jumlah) as total_qty'))
            ->groupBy('tahun_pasang', 'category')
            ->orderBy('tahun_pasang', 'desc')
            ->get();

        return Inertia::render('customers/DeviceRecap', [
            'devices' => $devices,
            'stats' => $stats,
            'availableYears' => $availableYears,
            'availableCabangs' => $availableCabangs,
            'rekapPerTahun' => $rekapPerTahun,
            'filters' => [
                'year' => (string) $year,
                'category' => $category,
                'status' => $status,
                'kondisi' => $kondisi,
                'cabang' => $cabang,
                'q' => $q,
            ],
        ]);
    }

    /**
     * Ekspor Rekap Tahunan ke Format CSV / Excel.
     */
    public function export(Request $request): StreamedResponse
    {
        abort_if($request->user()->isTeknisi(), 403, 'Akses menu rekap perangkat tidak diizinkan untuk teknisi.');

        $year = $request->input('year', date('Y'));
        $category = $request->input('category', 'semua');
        $cabang = $request->input('cabang', 'semua');
        $q = $request->string('q')->toString();

        $devices = CustomerDevice::query()
            ->with(['customer'])
            ->year($year)
            ->category($category)
            ->search($q)
            ->when($cabang !== 'semua' && filled($cabang), function ($query) use ($cabang) {
                $query->whereHas('customer', fn ($q) => $q->where('cabang', $cabang));
            })
            ->orderBy('tahun_pasang', 'desc')
            ->orderBy('customer_id')
            ->get();

        $filename = 'Rekap_Perangkat_Pelanggan_' . ($year === 'semua' ? 'Semua_Tahun' : $year) . '_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($devices) {
            $handle = fopen('php://output', 'w');
            // Menulis UTF-8 BOM agar Excel menampilkan aksen dan karakter dengan rapi
            fputs($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'No',
                'ID Pelanggan (CID)',
                'Nama Pelanggan',
                'Cabang',
                'Area',
                'Kategori',
                'Jenis Perangkat',
                'Merk / Brand',
                'Tipe / Model',
                'Serial Number (SN)',
                'MAC Address',
                'Spesifikasi',
                'Jumlah',
                'Satuan',
                'Tahun Pasang',
                'Tanggal Pasang',
                'Kondisi',
                'Status',
                'Lokasi Titik',
                'Keterangan',
            ]);

            foreach ($devices as $index => $device) {
                fputcsv($handle, [
                    $index + 1,
                    $device->customer?->cid ?? '-',
                    $device->customer?->nama_pelanggan ?? '-',
                    $device->customer?->cabang ?? '-',
                    $device->customer?->area ?? '-',
                    strtoupper($device->category),
                    $device->jenis_perangkat,
                    $device->merk ?? '-',
                    $device->tipe_model ?? '-',
                    $device->serial_number ?? '-',
                    $device->mac_address ?? '-',
                    $device->spesifikasi ?? '-',
                    $device->jumlah,
                    $device->satuan,
                    $device->tahun_pasang,
                    $device->tanggal_pasang?->format('d/m/Y') ?? '-',
                    $device->kondisi,
                    $device->status,
                    $device->lokasi_titik ?? '-',
                    $device->keterangan ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Tambah perangkat baru untuk pelanggan.
     */
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki hak akses untuk menambah perangkat.');

        abort_if(
            $customer->status === \App\Enums\CustomerStatus::PendingInstalasi,
            422,
            'Input data perangkat untuk pelanggan baru wajib mengikuti alur penyelesaian Work Order instalasi oleh teknisi lapangan.',
        );

        $validated = $request->validate([
            'category' => ['required', 'in:aktif,pasif'],
            'jenis_perangkat' => ['required', 'string', 'max:100'],
            'merk' => ['nullable', 'string', 'max:100'],
            'tipe_model' => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'mac_address' => ['nullable', 'string', 'max:50'],
            'spesifikasi' => ['nullable', 'string', 'max:255'],
            'jumlah' => ['required', 'numeric', 'min:0.01'],
            'satuan' => ['required', 'string', 'max:30'],
            'tahun_pasang' => ['nullable', 'integer', 'min:2000', 'max:2099'],
            'tanggal_pasang' => ['nullable', 'date'],
            'kondisi' => ['required', 'string', 'max:50'],
            'status' => ['required', 'string', 'max:50'],
            'lokasi_titik' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string'],
        ]);

        if (filled($validated['tanggal_pasang'] ?? null)) {
            $validated['tahun_pasang'] = (int) \Carbon\Carbon::parse($validated['tanggal_pasang'])->format('Y');
        } elseif (empty($validated['tahun_pasang'] ?? null)) {
            $validated['tahun_pasang'] = (int) date('Y');
        }

        $device = $customer->devices()->create($validated);

        ActivityLogger::log(
            'CREATE',
            'pelanggan',
            "Menambahkan perangkat {$device->category} ({$device->jenis_perangkat} " . ($device->serial_number ? "SN: {$device->serial_number}" : "") . ") ke pelanggan {$customer->nama_pelanggan}",
            $device,
            $customer->cid ?? (string) $customer->id,
            $validated,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Perangkat {$device->jenis_perangkat} berhasil ditambahkan.",
        ]);
    }

    /**
     * Perbarui data perangkat pelanggan.
     */
    public function update(Request $request, Customer $customer, CustomerDevice $device): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki hak akses untuk mengubah perangkat.');

        $validated = $request->validate([
            'category' => ['required', 'in:aktif,pasif'],
            'jenis_perangkat' => ['required', 'string', 'max:100'],
            'merk' => ['nullable', 'string', 'max:100'],
            'tipe_model' => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'mac_address' => ['nullable', 'string', 'max:50'],
            'spesifikasi' => ['nullable', 'string', 'max:255'],
            'jumlah' => ['required', 'numeric', 'min:0.01'],
            'satuan' => ['required', 'string', 'max:30'],
            'tahun_pasang' => ['nullable', 'integer', 'min:2000', 'max:2099'],
            'tanggal_pasang' => ['nullable', 'date'],
            'kondisi' => ['required', 'string', 'max:50'],
            'status' => ['required', 'string', 'max:50'],
            'lokasi_titik' => ['nullable', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string'],
        ]);

        if (filled($validated['tanggal_pasang'] ?? null)) {
            $validated['tahun_pasang'] = (int) \Carbon\Carbon::parse($validated['tanggal_pasang'])->format('Y');
        } elseif (empty($validated['tahun_pasang'] ?? null)) {
            $validated['tahun_pasang'] = (int) date('Y');
        }

        $device->update($validated);

        ActivityLogger::log(
            'UPDATE',
            'pelanggan',
            "Memperbarui perangkat ({$device->jenis_perangkat}) milik pelanggan {$customer->nama_pelanggan}",
            $device,
            $customer->cid ?? (string) $customer->id,
            $validated,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Perangkat {$device->jenis_perangkat} berhasil diperbarui.",
        ]);
    }

    /**
     * Hapus perangkat pelanggan.
     */
    public function destroy(Request $request, Customer $customer, CustomerDevice $device): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki hak akses untuk menghapus perangkat.');

        $name = $device->jenis_perangkat;
        $device->delete();

        ActivityLogger::log(
            'DELETE',
            'pelanggan',
            "Menghapus perangkat {$name} dari pelanggan {$customer->nama_pelanggan}",
            null,
            $customer->cid ?? (string) $customer->id,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Perangkat {$name} berhasil dihapus dari pelanggan.",
        ]);
    }
}
