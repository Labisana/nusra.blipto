<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\CustomerProspect;
use App\Models\FiberOpticSegment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FiberOpticPublicMapController extends Controller
{
    public function index(Request $request): Response
    {
        $infra = Cache::remember('public_fo_map_infra_v1', 120, function (): array {
            $segments = FiberOpticSegment::query()
                ->orderByRaw('CASE WHEN no IS NULL THEN 1 ELSE 0 END, no ASC')
                ->orderBy('id')
                ->get([
                    'id',
                    'no',
                    'segmen_id',
                    'nama_segmen',
                    'area_kota',
                    'klasifikasi',
                    'letak_kabel',
                    'jumlah_core',
                    'panjang_kabel',
                    'odc',
                    'jb',
                    'odp',
                    'coordinates',
                    'map_nodes',
                    'color',
                ]);

            $totalOdp = 0;
            foreach ($segments as $seg) {
                foreach (($seg->map_nodes ?? []) as $node) {
                    if (($node['type'] ?? '') === 'ODP') {
                        $totalOdp++;
                    }
                }
            }

            // Aggregate SQL count per ODP (cepat, tanpa load seluruh model Customer)
            $odpRows = Customer::query()
                ->selectRaw('UPPER(TRIM(odp)) as odp_key, COUNT(*) as total')
                ->where('status', '!=', CustomerStatus::NonAktif)
                ->whereNotNull('odp')
                ->where('odp', '!=', '')
                ->groupBy(DB::raw('UPPER(TRIM(odp))'))
                ->get();

            $odpCustomerCounts = [];
            foreach ($odpRows as $row) {
                if (! empty($row->odp_key)) {
                    $odpCustomerCounts[(string) $row->odp_key] = (int) $row->total;
                }
            }

            return [
                'segments' => $segments->toArray(),
                'odpCustomerCounts' => $odpCustomerCounts,
                'total_segments' => $segments->count(),
                'backbone_count' => $segments->where('klasifikasi', 'Backbone')->count(),
                'distribusi_count' => $segments->where('klasifikasi', 'Distribusi')->count(),
                'total_length_meters' => round((float) $segments->sum('panjang_kabel'), 2),
                'total_odp' => $totalOdp,
            ];
        });

        $prospects = CustomerProspect::query()
            ->latest('id')
            ->get();

        $stats = [
            'total_segments' => $infra['total_segments'],
            'backbone_count' => $infra['backbone_count'],
            'distribusi_count' => $infra['distribusi_count'],
            'total_length_meters' => $infra['total_length_meters'],
            'total_odp' => $infra['total_odp'],
            'total_prospects' => $prospects->count(),
            'coverable_prospects' => $prospects->where('coverage_status', CustomerProspect::COVERAGE_COVERABLE)->count(),
        ];

        return Inertia::render('fiber-optic/PublicMap', [
            'segments' => $infra['segments'],
            'stats' => $stats,
            'odpCustomerCounts' => $infra['odpCustomerCounts'],
            'prospects' => $prospects,
        ]);
    }

    public function storeProspect(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nama_calon_pelanggan' => ['required', 'string', 'max:150'],
            'kontak' => ['nullable', 'string', 'max:60'],
            'alamat' => ['required', 'string', 'max:500'],
            'tipe_layanan' => ['required', 'string', Rule::in(['Broadband', 'Busol', 'Metro', 'Dark Fiber', 'Collocation', 'Other'])],
            'kebutuhan_bandwidth' => ['nullable', 'string', 'max:80'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'pic_sales' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];

        $nearest = $this->findNearestInfrastructure($lat, $lng);

        $distance = $nearest['distance'];
        $coverageStatus = CustomerProspect::COVERAGE_OUT_OF_RANGE;
        if ($distance !== null) {
            if ($distance <= 250) {
                $coverageStatus = CustomerProspect::COVERAGE_COVERABLE;
            } elseif ($distance <= 500) {
                $coverageStatus = CustomerProspect::COVERAGE_SURVEY;
            }
        }

        CustomerProspect::query()->create([
            'nama_calon_pelanggan' => trim($validated['nama_calon_pelanggan']),
            'kontak' => isset($validated['kontak']) ? trim($validated['kontak']) : null,
            'alamat' => trim($validated['alamat']),
            'tipe_layanan' => $validated['tipe_layanan'],
            'kebutuhan_bandwidth' => isset($validated['kebutuhan_bandwidth']) ? trim($validated['kebutuhan_bandwidth']) : null,
            'latitude' => $lat,
            'longitude' => $lng,
            'nearest_odp_name' => $nearest['odp_name'],
            'nearest_segment_name' => $nearest['segment_name'],
            'distance_to_odp_meters' => $distance !== null ? round($distance, 2) : null,
            'coverage_status' => $coverageStatus,
            'pic_sales' => isset($validated['pic_sales']) ? trim($validated['pic_sales']) : null,
            'catatan' => isset($validated['catatan']) ? trim($validated['catatan']) : null,
            'status' => 'NEW',
        ]);

        return back()->with('success', 'Data mapping calon pelanggan baru berhasil disimpan ke peta.');
    }

    /**
     * Cari ODP terdekat (prioritas) atau titik jalur FO terdekat menggunakan rumus Haversine.
     *
     * @return array{odp_name: string|null, segment_name: string|null, distance: float|null}
     */
    private function findNearestInfrastructure(float $lat, float $lng): array
    {
        $segments = FiberOpticSegment::query()->get(['nama_segmen', 'segmen_id', 'map_nodes', 'coordinates']);

        $bestOdpDist = null;
        $bestOdpName = null;
        $bestOdpSeg = null;

        $bestLineDist = null;
        $bestLineSeg = null;

        foreach ($segments as $seg) {
            $segLabel = $seg->nama_segmen ?: $seg->segmen_id;

            foreach (($seg->map_nodes ?? []) as $node) {
                if (($node['type'] ?? '') !== 'ODP') {
                    continue;
                }
                if (! isset($node['lat'], $node['lng'])) {
                    continue;
                }
                $dist = $this->haversineMeters($lat, $lng, (float) $node['lat'], (float) $node['lng']);
                if ($bestOdpDist === null || $dist < $bestOdpDist) {
                    $bestOdpDist = $dist;
                    $bestOdpName = (string) ($node['name'] ?: 'ODP');
                    $bestOdpSeg = $segLabel;
                }
            }

            foreach (($seg->coordinates ?? []) as $pt) {
                if (! is_array($pt) || count($pt) < 2) {
                    continue;
                }
                $dist = $this->haversineMeters($lat, $lng, (float) $pt[0], (float) $pt[1]);
                if ($bestLineDist === null || $dist < $bestLineDist) {
                    $bestLineDist = $dist;
                    $bestLineSeg = $segLabel;
                }
            }
        }

        if ($bestOdpDist !== null) {
            return [
                'odp_name' => $bestOdpName,
                'segment_name' => $bestOdpSeg,
                'distance' => $bestOdpDist,
            ];
        }

        return [
            'odp_name' => null,
            'segment_name' => $bestLineSeg,
            'distance' => $bestLineDist,
        ];
    }

    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
