<?php

namespace App\Http\Controllers;

use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\CustomerProspect;
use App\Models\FiberOpticSegment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class FiberOpticPublicMapController extends Controller
{
    public function index(Request $request): HttpResponse
    {
        $segSig = FiberOpticSegment::query()
            ->selectRaw('COUNT(*) as cnt, MAX(updated_at) as max_updated')
            ->first();
        $custSig = Customer::query()
            ->selectRaw('COUNT(*) as cnt, MAX(updated_at) as max_updated')
            ->first();

        $cacheKey = 'public_fo_map_infra_v2_' . md5(
            ($segSig->cnt ?? 0) . '|' . ($segSig->max_updated ?? '') . '|' .
            ($custSig->cnt ?? 0) . '|' . ($custSig->max_updated ?? '')
        );

        $infra = Cache::remember($cacheKey, 300, function (): array {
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
            $totalSlack = 0;
            foreach ($segments as $seg) {
                foreach (($seg->map_nodes ?? []) as $node) {
                    $type = $node['type'] ?? '';
                    if ($type === 'ODP') {
                        $totalOdp++;
                    } elseif ($type === 'Slack') {
                        $totalSlack++;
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
                'total_slack' => $totalSlack,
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
            'total_slack' => $infra['total_slack'] ?? 0,
            'total_prospects' => $prospects->count(),
            'coverable_prospects' => $prospects->where('coverage_status', CustomerProspect::COVERAGE_COVERABLE)->count(),
        ];

        return Inertia::render('fiber-optic/PublicMap', [
            'segments' => $infra['segments'],
            'stats' => $stats,
            'odpCustomerCounts' => $infra['odpCustomerCounts'],
            'prospects' => $prospects,
        ])
            ->toResponse($request)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function routeEstimate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_lat' => ['required', 'numeric', 'between:-90,90'],
            'from_lng' => ['required', 'numeric', 'between:-180,180'],
            'to_lat' => ['required', 'numeric', 'between:-90,90'],
            'to_lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $route = $this->computeRoadRoute(
            (float) $validated['from_lat'],
            (float) $validated['from_lng'],
            (float) $validated['to_lat'],
            (float) $validated['to_lng'],
        );

        return response()->json($route);
    }

    public function storeProspect(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nama_calon_pelanggan' => ['required', 'string', 'max:150'],
            'kontak' => ['nullable', 'string', 'max:60'],
            'alamat' => ['required', 'string', 'max:500'],
            'tipe_layanan' => ['required', 'string', Rule::in(['Broadband', 'Busol', 'Metro', 'Dark Fiber', 'Collocation', 'Other'])],
            'source_type' => ['nullable', 'string', Rule::in(['ODP', 'Slack'])],
            'kebutuhan_bandwidth' => ['nullable', 'string', 'max:80'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'pic_sales' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $sourceType = $validated['source_type'] ?? 'ODP';

        $nearest = $this->findNearestInfrastructure($lat, $lng, $sourceType);

        $distance = $nearest['distance'];
        $routingMethod = 'straight';
        $routeGeometry = null;

        if ($nearest['target_lat'] !== null && $nearest['target_lng'] !== null) {
            $roadRoute = $this->computeRoadRoute(
                $nearest['target_lat'],
                $nearest['target_lng'],
                $lat,
                $lng,
            );
            $distance = $roadRoute['distance_meters'];
            $routingMethod = $roadRoute['method'];
            $routeGeometry = $roadRoute['geometry'];
        }

        if ($validated['tipe_layanan'] === 'Broadband') {
            $coverageStatus = ($distance !== null && $distance <= 300)
                ? CustomerProspect::COVERAGE_COVERABLE
                : CustomerProspect::COVERAGE_OUT_OF_RANGE;
        } else {
            $coverageStatus = CustomerProspect::COVERAGE_CONDITIONAL;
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
            'routing_method' => $routingMethod,
            'route_geometry' => $routeGeometry,
            'coverage_status' => $coverageStatus,
            'pic_sales' => isset($validated['pic_sales']) ? trim($validated['pic_sales']) : null,
            'catatan' => isset($validated['catatan']) ? trim($validated['catatan']) : null,
            'status' => 'NEW',
        ]);

        return back()->with('success', 'Data mapping calon pelanggan baru berhasil disimpan ke peta.');
    }

    /**
     * Hitung estimasi tarikan kabel menggunakan jalur terdekat (jalan & gang,
     * mengabaikan aturan lalu lintas satu arah / one-way kendaraan) via OSRM Foot Profile,
     * dengan fallback otomatis ke garis lurus (Haversine) apabila layanan routing tidak tersedia.
     *
     * @return array{method: string, distance_meters: float, straight_distance_meters: float, geometry: array<int, array{0: float, 1: float}>}
     */
    private function computeRoadRoute(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $straightDistance = round($this->haversineMeters($fromLat, $fromLng, $toLat, $toLng), 2);
        $fallback = [
            'method' => 'straight',
            'distance_meters' => $straightDistance,
            'straight_distance_meters' => $straightDistance,
            'geometry' => [
                [round($fromLat, 6), round($fromLng, 6)],
                [round($toLat, 6), round($toLng, 6)],
            ],
        ];

        $cacheKey = sprintf(
            'osrm_foot_route_v2_%s_%s_%s_%s',
            number_format($fromLat, 5, '.', ''),
            number_format($fromLng, 5, '.', ''),
            number_format($toLat, 5, '.', ''),
            number_format($toLng, 5, '.', ''),
        );

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        // 1. Primary: OSM Foot routing (jalur terpendek mengikuti jalan/gang tanpa aturan satu arah kendaraan)
        $result = $this->fetchOsrmRoute(
            'https://routing.openstreetmap.de/routed-foot/route/v1/foot',
            $fromLat,
            $fromLng,
            $toLat,
            $toLng,
            $straightDistance,
        );

        // 2. Fallback: OSRM demo server (uji 2 arah dan ambil rute terpendek)
        if ($result === null) {
            $forward = $this->fetchOsrmRoute(
                'https://router.project-osrm.org/route/v1/driving',
                $fromLat,
                $fromLng,
                $toLat,
                $toLng,
                $straightDistance,
            );
            $reverse = $this->fetchOsrmRoute(
                'https://router.project-osrm.org/route/v1/driving',
                $toLat,
                $toLng,
                $fromLat,
                $fromLng,
                $straightDistance,
            );
            if ($reverse !== null) {
                $reverse['geometry'] = array_reverse($reverse['geometry']);
            }
            if ($forward !== null && $reverse !== null) {
                $result = $reverse['distance_meters'] < $forward['distance_meters'] ? $reverse : $forward;
            } else {
                $result = $forward ?? $reverse;
            }
        }

        if ($result === null) {
            return $fallback;
        }

        Cache::put($cacheKey, $result, 900);

        return $result;
    }

    /**
     * @return array{method: string, distance_meters: float, straight_distance_meters: float, geometry: array<int, array{0: float, 1: float}>}|null
     */
    private function fetchOsrmRoute(
        string $baseUrl,
        float $fromLat,
        float $fromLng,
        float $toLat,
        float $toLng,
        float $straightDistance,
    ): ?array {
        try {
            $url = sprintf(
                '%s/%F,%F;%F,%F',
                rtrim($baseUrl, '/'),
                $fromLng,
                $fromLat,
                $toLng,
                $toLat,
            );

            $client = Http::timeout(6)
                ->withHeaders(['User-Agent' => 'BLiP-Nusra-FO-Map/1.1']);

            if (PHP_OS_FAMILY === 'Windows') {
                $client = $client->withoutVerifying();
            }

            $response = $client->get($url, [
                'overview' => 'full',
                'geometries' => 'geojson',
            ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            $route = $data['routes'][0] ?? null;
            $rawCoords = $route['geometry']['coordinates'] ?? null;

            if (! is_array($route) || ! is_array($rawCoords) || count($rawCoords) < 2) {
                return null;
            }

            // Konversi GeoJSON [lng, lat] -> Leaflet [lat, lng]
            $geometry = [];
            foreach ($rawCoords as $pt) {
                if (is_array($pt) && count($pt) >= 2) {
                    $geometry[] = [round((float) $pt[1], 6), round((float) $pt[0], 6)];
                }
            }

            if (count($geometry) < 2) {
                return null;
            }

            // Tambahkan jarak drop-in dari titik ODP/Slack aktual ke ruas jalan awal & dari ruas jalan akhir ke titik pelanggan
            $startDrop = $this->haversineMeters($fromLat, $fromLng, $geometry[0][0], $geometry[0][1]);
            $lastPt = $geometry[count($geometry) - 1];
            $endDrop = $this->haversineMeters($lastPt[0], $lastPt[1], $toLat, $toLng);

            if ($startDrop > 2) {
                array_unshift($geometry, [round($fromLat, 6), round($fromLng, 6)]);
            }
            if ($endDrop > 2) {
                $geometry[] = [round($toLat, 6), round($toLng, 6)];
            }

            $roadDistance = (float) ($route['distance'] ?? 0) + $startDrop + $endDrop;
            // Pastikan jarak tidak lebih kecil dari garis lurus akibat pembulatan
            $totalDistance = max($roadDistance, $straightDistance);

            return [
                'method' => 'road',
                'distance_meters' => round($totalDistance, 2),
                'straight_distance_meters' => $straightDistance,
                'geometry' => $geometry,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Cari titik ODP terdekat (opsi utama) atau Slack terdekat (opsi kedua),
     * dengan fallback ke titik jalur FO terdekat menggunakan rumus Haversine.
     *
     * @return array{odp_name: string|null, segment_name: string|null, distance: float|null, target_lat: float|null, target_lng: float|null}
     */
    private function findNearestInfrastructure(float $lat, float $lng, string $preferredType = 'ODP'): array
    {
        $segments = FiberOpticSegment::query()->get(['nama_segmen', 'segmen_id', 'map_nodes', 'coordinates']);

        $bestNodeDist = null;
        $bestNodeName = null;
        $bestNodeSeg = null;
        $bestNodeLat = null;
        $bestNodeLng = null;

        $bestLineDist = null;
        $bestLineSeg = null;
        $bestLineLat = null;
        $bestLineLng = null;

        foreach ($segments as $seg) {
            $segLabel = $seg->nama_segmen ?: $seg->segmen_id;

            foreach (($seg->map_nodes ?? []) as $node) {
                if (($node['type'] ?? '') !== $preferredType) {
                    continue;
                }
                if (! isset($node['lat'], $node['lng'])) {
                    continue;
                }
                $nLat = (float) $node['lat'];
                $nLng = (float) $node['lng'];
                $dist = $this->haversineMeters($lat, $lng, $nLat, $nLng);
                if ($bestNodeDist === null || $dist < $bestNodeDist) {
                    $bestNodeDist = $dist;
                    $rawName = trim((string) ($node['name'] ?? ''));
                    if ($preferredType === 'Slack') {
                        $bestNodeName = $rawName !== ''
                            ? (stripos($rawName, 'slack') !== false ? $rawName : 'Slack '.$rawName)
                            : 'Slack';
                    } else {
                        $bestNodeName = $rawName !== '' ? $rawName : 'ODP';
                    }
                    $bestNodeSeg = $segLabel;
                    $bestNodeLat = $nLat;
                    $bestNodeLng = $nLng;
                }
            }

            foreach (($seg->coordinates ?? []) as $pt) {
                if (! is_array($pt) || count($pt) < 2) {
                    continue;
                }
                $pLat = (float) $pt[0];
                $pLng = (float) $pt[1];
                $dist = $this->haversineMeters($lat, $lng, $pLat, $pLng);
                if ($bestLineDist === null || $dist < $bestLineDist) {
                    $bestLineDist = $dist;
                    $bestLineSeg = $segLabel;
                    $bestLineLat = $pLat;
                    $bestLineLng = $pLng;
                }
            }
        }

        if ($bestNodeDist !== null) {
            return [
                'odp_name' => $bestNodeName,
                'segment_name' => $bestNodeSeg,
                'distance' => $bestNodeDist,
                'target_lat' => $bestNodeLat,
                'target_lng' => $bestNodeLng,
            ];
        }

        return [
            'odp_name' => null,
            'segment_name' => $bestLineSeg,
            'distance' => $bestLineDist,
            'target_lat' => $bestLineLat,
            'target_lng' => $bestLineLng,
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
