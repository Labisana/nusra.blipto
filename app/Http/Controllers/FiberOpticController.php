<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Models\BtsBsc;
use App\Models\Customer;
use App\Models\FiberOpticSegment;
use App\Services\KmzService;
use App\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class FiberOpticController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->toString();
        $klasifikasi = $request->string('klasifikasi')->toString();
        $letakKabel = $request->string('letak_kabel')->toString();

        $segments = FiberOpticSegment::query()
            ->search($search)
            ->when($klasifikasi !== '', fn ($q) => $q->where('klasifikasi', $klasifikasi))
            ->when($letakKabel !== '', fn ($q) => $q->where('letak_kabel', $letakKabel))
            ->orderByRaw('CASE WHEN no IS NULL THEN 1 ELSE 0 END, no ASC')
            ->orderBy('id')
            ->get();

        $allSegments = FiberOpticSegment::query()->get();
        $stats = [
            'total_segments' => $allSegments->count(),
            'backbone_count' => $allSegments->where('klasifikasi', 'Backbone')->count(),
            'distribusi_count' => $allSegments->where('klasifikasi', 'Distribusi')->count(),
            'udara_count' => $allSegments->where('letak_kabel', 'Udara')->count(),
            'darat_count' => $allSegments->where('letak_kabel', 'Darat')->count(),
            'total_length_meters' => round((float) $allSegments->sum('panjang_kabel'), 2),
            'total_tiang' => (int) $allSegments->sum('jumlah_tiang'),
            'total_slack' => (int) $allSegments->sum('jumlah_slack'),
        ];

        $btsPoints = BtsBsc::query()
            ->orderBy('nama')
            ->get(['id', 'nama', 'alamat', 'status']);

        // Hubungkan nama ODP di peta dengan data pelanggan (berdasarkan kolom odp & perangkat pasif ODP)
        $customersWithOdp = Customer::query()
            ->where('status', '!=', CustomerStatus::NonAktif)
            ->with(['passiveDevices'])
            ->orderBy('nama_pelanggan')
            ->get(['id', 'nama_pelanggan', 'cid', 'status', 'odp']);

        $odpCustomers = [];
        $odpNamesSet = [];

        foreach ($customersWithOdp as $cust) {
            $odpCandidates = [];

            if (! empty(trim((string) $cust->odp))) {
                $odpCandidates[] = trim((string) $cust->odp);
            }

            foreach ($cust->passiveDevices as $dev) {
                $combined = trim(($dev->jenis_perangkat ?? '') . ' ' . ($dev->lokasi_titik ?? ''));
                if (stripos($combined, 'odp') !== false) {
                    $devOdp = trim((string) ($dev->lokasi_titik ?: $dev->jenis_perangkat));
                    if ($devOdp !== '') {
                        $odpCandidates[] = $devOdp;
                    }
                }
            }

            $uniqueKeysForCust = [];
            foreach ($odpCandidates as $rawOdp) {
                $key = strtoupper($rawOdp);
                if (isset($uniqueKeysForCust[$key])) {
                    continue;
                }
                $uniqueKeysForCust[$key] = true;
                $odpNamesSet[$key] = $rawOdp;

                $odpCustomers[$key][] = [
                    'id' => $cust->id,
                    'nama_pelanggan' => $cust->nama_pelanggan,
                    'cid' => $cust->cid,
                    'status' => $cust->status?->value ?? (string) $cust->status,
                    'odp' => $rawOdp,
                ];
            }
        }

        $customerOdpOptions = array_values($odpNamesSet);
        sort($customerOdpOptions);

        return Inertia::render('fiber-optic/Index', [
            'segments' => $segments,
            'stats' => $stats,
            'btsPoints' => $btsPoints,
            'odpCustomers' => $odpCustomers,
            'customerOdpOptions' => $customerOdpOptions,
            'filters' => [
                'q' => $search,
                'klasifikasi' => $klasifikasi,
                'letak_kabel' => $letakKabel,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki akses untuk menambah data infrastruktur fiber optik.');

        $validated = $this->validateSegment($request);

        if (empty($validated['no'])) {
            $validated['no'] = ((int) FiberOpticSegment::query()->max('no')) + 1;
        }

        if ((empty($validated['panjang_kabel']) || (float) $validated['panjang_kabel'] <= 0) && ! empty($validated['coordinates'])) {
            $validated['panjang_kabel'] = FiberOpticSegment::calculateLengthMeters($validated['coordinates']);
        }

        $segment = FiberOpticSegment::query()->create($validated);

        ActivityLogger::log(
            'CREATE',
            'fiber_optic',
            "Menambahkan segmen fiber optik {$segment->segmen_id} ({$segment->nama_segmen})",
            $segment,
            $segment->segmen_id,
            [
                'klasifikasi' => $segment->klasifikasi,
                'letak_kabel' => $segment->letak_kabel,
                'jumlah_core' => $segment->jumlah_core,
                'panjang_kabel' => $segment->panjang_kabel,
            ],
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Segmen Fiber Optik {$segment->segmen_id} berhasil ditambahkan.",
        ]);
    }

    public function update(Request $request, FiberOpticSegment $fiberOptic): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki akses untuk mengubah data infrastruktur fiber optik.');

        $validated = $this->validateSegment($request, $fiberOptic->id);

        if ((empty($validated['panjang_kabel']) || (float) $validated['panjang_kabel'] <= 0) && ! empty($validated['coordinates'])) {
            $validated['panjang_kabel'] = FiberOpticSegment::calculateLengthMeters($validated['coordinates']);
        }

        $fiberOptic->update($validated);

        ActivityLogger::log(
            'UPDATE',
            'fiber_optic',
            "Memperbarui segmen fiber optik {$fiberOptic->segmen_id} ({$fiberOptic->nama_segmen})",
            $fiberOptic,
            $fiberOptic->segmen_id,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Segmen Fiber Optik {$fiberOptic->segmen_id} berhasil diperbarui.",
        ]);
    }

    public function addNode(Request $request, FiberOpticSegment $fiberOptic): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki akses untuk menambah titik infrastruktur fiber optik.');

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['Tiang', 'Slack', 'ODC', 'JB', 'ODP'])],
            'name' => ['nullable', 'string', 'max:100'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $nodes = $fiberOptic->map_nodes ?? [];
        $sameTypeCount = collect($nodes)->where('type', $validated['type'])->count() + 1;
        $label = trim((string) ($validated['name'] ?? '')) ?: "{$validated['type']}-" . str_pad((string) $sameTypeCount, 2, '0', STR_PAD_LEFT);

        $nodes[] = [
            'type' => $validated['type'],
            'name' => $label,
            'lat' => round((float) $validated['lat'], 6),
            'lng' => round((float) $validated['lng'], 6),
        ];

        $collectNames = fn (string $t): string => collect($nodes)
            ->where('type', $t)
            ->pluck('name')
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->implode(', ');

        $fiberOptic->update([
            'map_nodes' => $nodes,
            'jumlah_tiang' => collect($nodes)->where('type', 'Tiang')->count(),
            'jumlah_slack' => collect($nodes)->where('type', 'Slack')->count(),
            'odc' => $collectNames('ODC') ?: $fiberOptic->odc,
            'jb' => $collectNames('JB') ?: $fiberOptic->jb,
            'odp' => $collectNames('ODP') ?: $fiberOptic->odp,
        ]);

        ActivityLogger::log(
            'UPDATE',
            'fiber_optic',
            "Menambahkan titik {$validated['type']} ({$label}) pada segmen {$fiberOptic->segmen_id} via koordinat",
            $fiberOptic,
            $fiberOptic->segmen_id,
            ['type' => $validated['type'], 'name' => $label, 'lat' => $validated['lat'], 'lng' => $validated['lng']],
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Item {$validated['type']} ({$label}) berhasil ditambahkan ke segmen {$fiberOptic->segmen_id}.",
        ]);
    }

    public function destroy(Request $request, FiberOpticSegment $fiberOptic): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki akses untuk menghapus data infrastruktur fiber optik.');

        $code = $fiberOptic->segmen_id;
        $name = $fiberOptic->nama_segmen;
        $fiberOptic->delete();

        ActivityLogger::log(
            'DELETE',
            'fiber_optic',
            "Menghapus segmen fiber optik {$code} ({$name})",
            null,
            $code,
            null,
            $request->user(),
        );

        return back()->with('toast', [
            'type' => 'success',
            'message' => "Segmen Fiber Optik {$code} berhasil dihapus.",
        ]);
    }

    public function exportKmz(Request $request, KmzService $kmzService): BinaryFileResponse
    {
        $search = $request->string('q')->toString();
        $klasifikasi = $request->string('klasifikasi')->toString();
        $letakKabel = $request->string('letak_kabel')->toString();

        $segments = FiberOpticSegment::query()
            ->search($search)
            ->when($klasifikasi !== '', fn ($q) => $q->where('klasifikasi', $klasifikasi))
            ->when($letakKabel !== '', fn ($q) => $q->where('letak_kabel', $letakKabel))
            ->orderByRaw('CASE WHEN no IS NULL THEN 1 ELSE 0 END, no ASC')
            ->orderBy('id')
            ->get();

        $tmpPath = $kmzService->exportToKmz($segments);
        $filename = 'infrastruktur-fiber-optik-' . now()->format('Y-m-d_His') . '.kmz';

        ActivityLogger::log(
            'EXPORT',
            'fiber_optic',
            "Export KMZ data infrastruktur fiber optik ({$segments->count()} segmen)",
            null,
            $filename,
            ['count' => $segments->count()],
            $request->user(),
        );

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.google-earth.kmz',
        ])->deleteFileAfterSend(true);
    }

    public function importKmz(Request $request, KmzService $kmzService): RedirectResponse
    {
        abort_unless($request->user()->canManage(), 403, 'Anda tidak memiliki akses untuk mengimpor file KMZ.');

        $request->validate([
            'file' => ['required', 'file', 'max:20480', function (string $attribute, mixed $value, \Closure $fail): void {
                $ext = strtolower($value->getClientOriginalExtension());
                if (! in_array($ext, ['kmz', 'kml'], true)) {
                    $fail('File harus berformat .kmz atau .kml.');
                }
            }],
        ]);

        try {
            $summary = $kmzService->importFromFile($request->file('file'));

            ActivityLogger::log(
                'IMPORT',
                'fiber_optic',
                "Impor KMZ fiber optik: {$summary['created']} baru, {$summary['updated']} diperbarui, {$summary['skipped']} dilewati",
                null,
                $request->file('file')->getClientOriginalName(),
                $summary,
                $request->user(),
            );

            return back()->with('toast', [
                'type' => 'success',
                'message' => "Impor KMZ berhasil: {$summary['created']} segmen baru, {$summary['updated']} diperbarui"
                    . ($summary['skipped'] > 0 ? ", {$summary['skipped']} dilewati (tanpa koordinat)." : '.'),
            ]);
        } catch (Throwable $e) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'Gagal mengimpor KMZ: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSegment(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'no' => ['nullable', 'integer', 'min:1'],
            'segmen_id' => [
                'required',
                'string',
                'max:100',
                Rule::unique('fiber_optic_segments', 'segmen_id')->ignore($ignoreId),
            ],
            'nama_segmen' => ['required', 'string', 'max:255'],
            'area_kota' => ['nullable', 'string', 'max:150'],
            'klasifikasi' => ['required', 'string', Rule::in(['Backbone', 'Distribusi'])],
            'letak_kabel' => ['required', 'string', Rule::in(['Udara', 'Darat'])],
            'jumlah_core' => ['required', 'integer', 'min:1', 'max:2048'],
            'panjang_kabel' => ['nullable', 'numeric', 'min:0'],
            'target_month' => ['nullable', 'string', 'max:100'],
            'jumlah_tiang' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'jumlah_slack' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'odc' => ['nullable', 'string', 'max:255'],
            'jb' => ['nullable', 'string', 'max:255'],
            'odp' => ['nullable', 'string', 'max:255'],
            'coordinates' => ['nullable', 'array'],
            'coordinates.*' => ['array', 'size:2'],
            'coordinates.*.0' => ['numeric', 'between:-90,90'],
            'coordinates.*.1' => ['numeric', 'between:-180,180'],
            'map_nodes' => ['nullable', 'array'],
            'map_nodes.*.type' => ['required', 'string', Rule::in(['Tiang', 'Slack', 'ODC', 'JB', 'ODP'])],
            'map_nodes.*.name' => ['nullable', 'string', 'max:100'],
            'map_nodes.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'map_nodes.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'color' => ['nullable', 'string', 'max:30'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
