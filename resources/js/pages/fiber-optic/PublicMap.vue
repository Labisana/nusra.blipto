<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    Cable,
    CheckCircle2,
    Crosshair,
    Eye,
    Layers,
    LocateFixed,
    MapPin,
    Navigation,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    RadioTower,
    RotateCcw,
    Search,
    UserPlus,
    X,
} from '@lucide/vue';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { parseCoordinates } from '@/lib/parseCoordinates';

type CoordPoint = [number, number];
type MapNodeType = 'Tiang' | 'Slack' | 'ODC' | 'JB' | 'ODP';

type MapNode = {
    type: MapNodeType;
    name: string;
    lat: number;
    lng: number;
};

type FiberOpticSegmentRow = {
    id: number;
    no: number | null;
    segmen_id: string;
    nama_segmen: string;
    area_kota: string | null;
    klasifikasi: 'Backbone' | 'Distribusi';
    letak_kabel: 'Udara' | 'Darat';
    jumlah_core: number;
    panjang_kabel: number;
    jumlah_tiang: number;
    jumlah_slack: number;
    odc: string | null;
    jb: string | null;
    odp: string | null;
    coordinates: CoordPoint[] | null;
    map_nodes: MapNode[] | null;
    color: string | null;
};

type CustomerProspectRow = {
    id: number;
    nama_calon_pelanggan: string;
    kontak: string | null;
    alamat: string;
    tipe_layanan: string;
    kebutuhan_bandwidth: string | null;
    latitude: number;
    longitude: number;
    nearest_odp_name: string | null;
    nearest_segment_name: string | null;
    distance_to_odp_meters: number | null;
    routing_method?: 'road' | 'straight' | string;
    route_geometry?: CoordPoint[] | null;
    coverage_status: 'COVERABLE' | 'CONDITIONAL' | 'SURVEY' | 'OUT_OF_RANGE';
    pic_sales: string | null;
    catatan: string | null;
    status: string;
    created_at: string;
};

type Stats = {
    total_segments: number;
    backbone_count: number;
    distribusi_count: number;
    total_length_meters: number;
    total_odp: number;
    total_slack?: number;
    total_prospects: number;
    coverable_prospects: number;
};

const props = defineProps<{
    segments: FiberOpticSegmentRow[];
    stats: Stats;
    odpCustomerCounts?: Record<string, number>;
    prospects: CustomerProspectRow[];
}>();

function escapeHtml(value: string | null | undefined): string {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function formatLength(meters: number | null | undefined): string {
    if (!meters || meters <= 0) return '0 m';
    if (meters >= 1000) {
        return `${(meters / 1000).toFixed(2)} km`;
    }
    return `${Math.round(meters).toLocaleString('id-ID')} m`;
}

function formatMeters(meters: number | null | undefined): string {
    if (meters == null || !Number.isFinite(meters) || meters <= 0) return '0 m';
    return `${Math.round(meters).toLocaleString('id-ID')} m`;
}

function haversineMeters(lat1: number, lon1: number, lat2: number, lon2: number): number {
    const R = 6371000;
    const toRad = (deg: number) => (deg * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return R * c;
}

function segmentColor(seg: FiberOpticSegmentRow): string {
    if (seg.color) return seg.color;
    return seg.klasifikasi === 'Backbone' ? '#fb4f00' : '#0ea5e9';
}

function coverageBadge(status: string): { label: string; class: string; color: string } {
    switch (status) {
        case 'COVERABLE':
            return {
                label: 'Tercover (≤ 300 m)',
                class: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
                color: '#10b981',
            };
        case 'CONDITIONAL':
        case 'SURVEY':
            return {
                label: 'Kondisional (Perlu Survey)',
                class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30',
                color: '#f59e0b',
            };
        default:
            return {
                label: 'Di Luar Jangkauan (> 300 m)',
                class: 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30',
                color: '#ef4444',
            };
    }
}

const NODE_STYLE: Record<MapNodeType, { short: string; bg: string }> = {
    Tiang: { short: 'T', bg: '#475569' },
    Slack: { short: 'S', bg: '#7c3aed' },
    ODC: { short: 'ODC', bg: '#059669' },
    JB: { short: 'JB', bg: '#d97706' },
    ODP: { short: 'ODP', bg: '#0284c7' },
};

function createNodeDivIcon(type: MapNodeType): L.DivIcon {
    const st = NODE_STYLE[type] ?? NODE_STYLE.Tiang;
    const isWide = st.short.length > 1;
    return L.divIcon({
        className: 'fo-public-node-marker',
        html: `<div style="display:inline-flex;align-items:center;justify-content:center;height:21px;min-width:${isWide ? '30px' : '21px'};padding:0 5px;border-radius:999px;background:${st.bg};border:2px solid #ffffff;box-shadow:0 2px 5px rgba(0,0,0,0.35);color:#ffffff;font-size:10px;font-weight:800;font-family:sans-serif;line-height:1;">${st.short}</div>`,
        iconSize: [isWide ? 32 : 21, 21],
        iconAnchor: [isWide ? 16 : 10, 10],
    });
}

function createProspectDivIcon(coverageStatus: string, isPreview = false): L.DivIcon {
    const bg = isPreview ? '#fb4f00' : coverageBadge(coverageStatus).color;
    const ring = isPreview ? '0 0 0 6px rgba(251,79,0,0.28)' : '0 2px 6px rgba(0,0,0,0.4)';
    return L.divIcon({
        className: 'fo-prospect-marker',
        html: `<div style="display:flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:999px;background:${bg};border:2.5px solid #ffffff;box-shadow:${ring};color:#ffffff;font-size:11px;font-weight:800;font-family:sans-serif;">${isPreview ? '+' : 'CP'}</div>`,
        iconSize: [28, 28],
        iconAnchor: [14, 14],
    });
}

// UI State
const search = ref('');
const debouncedSearch = ref('');
let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;
const filterKlasifikasi = ref('');
const filterLetakKabel = ref('');
const mapStyle = ref<'osm' | 'street' | 'satellite'>('osm');
const showInfraNodes = ref(true);
const showProspectsLayer = ref(true);
const showLeftPanel = ref(true);
const leftPanelTab = ref<'prospects' | 'segments'>('prospects');
const selectedSegmentId = ref<number | null>(null);
const selectedProspectId = ref<number | null>(null);

watch(search, (val) => {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        debouncedSearch.value = val;
    }, 180);
});

// Mapping Calon Pelanggan State
const isMappingMode = ref(false);
const coordPasteInput = ref('');
const gpsLoading = ref(false);
const gpsError = ref('');
const successBanner = ref('');
const roadRouteLoading = ref(false);
const roadRouteData = ref<{
    method: 'road' | 'straight';
    distance_meters: number;
    straight_distance_meters: number;
    geometry: CoordPoint[];
} | null>(null);
let routeAbortController: AbortController | null = null;

const prospectForm = useForm({
    nama_calon_pelanggan: '',
    kontak: '',
    alamat: '',
    tipe_layanan: 'Broadband',
    source_type: 'ODP' as 'ODP' | 'Slack',
    kebutuhan_bandwidth: '',
    latitude: '' as string | number,
    longitude: '' as string | number,
    pic_sales: '',
    catatan: '',
});

const filteredSegments = computed(() => {
    const term = debouncedSearch.value.trim().toLowerCase();
    return props.segments.filter((seg) => {
        if (filterKlasifikasi.value && seg.klasifikasi !== filterKlasifikasi.value) return false;
        if (filterLetakKabel.value && seg.letak_kabel !== filterLetakKabel.value) return false;
        if (!term) return true;
        return [seg.segmen_id, seg.nama_segmen, seg.area_kota, seg.odp, seg.odc]
            .filter(Boolean)
            .some((v) => String(v).toLowerCase().includes(term));
    });
});

const filteredProspects = computed(() => {
    const term = debouncedSearch.value.trim().toLowerCase();
    if (!term) return props.prospects;
    return props.prospects.filter((p) =>
        [p.nama_calon_pelanggan, p.alamat, p.kontak, p.pic_sales, p.nearest_odp_name, p.tipe_layanan]
            .filter(Boolean)
            .some((v) => String(v).toLowerCase().includes(term)),
    );
});

// All ODP & Slack nodes for nearest-source live calculation
const allOdpPoints = computed(() => {
    const pts: { name: string; segName: string; lat: number; lng: number }[] = [];
    for (const seg of props.segments) {
        const segName = seg.nama_segmen || seg.segmen_id;
        for (const node of seg.map_nodes ?? []) {
            if (node.type === 'ODP' && typeof node.lat === 'number' && typeof node.lng === 'number') {
                pts.push({
                    name: node.name || 'ODP',
                    segName,
                    lat: node.lat,
                    lng: node.lng,
                });
            }
        }
    }
    return pts;
});

const allSlackPoints = computed(() => {
    const pts: { name: string; segName: string; lat: number; lng: number }[] = [];
    for (const seg of props.segments) {
        const segName = seg.nama_segmen || seg.segmen_id;
        for (const node of seg.map_nodes ?? []) {
            if (node.type === 'Slack' && typeof node.lat === 'number' && typeof node.lng === 'number') {
                const rawName = (node.name || '').trim();
                pts.push({
                    name: rawName ? (rawName.toLowerCase().includes('slack') ? rawName : `Slack ${rawName}`) : 'Slack',
                    segName,
                    lat: node.lat,
                    lng: node.lng,
                });
            }
        }
    }
    return pts;
});

function findNearestSourcePoint(lat: number, lng: number, sourceType: 'ODP' | 'Slack') {
    const pool = sourceType === 'Slack' ? allSlackPoints.value : allOdpPoints.value;
    let bestDist = Infinity;
    let bestName: string | null = null;
    let bestSeg: string | null = null;
    let bestPt: CoordPoint | null = null;
    let usedFallback = false;

    for (const item of pool) {
        const d = haversineMeters(lat, lng, item.lat, item.lng);
        if (d < bestDist) {
            bestDist = d;
            bestName = item.name;
            bestSeg = item.segName;
            bestPt = [item.lat, item.lng];
        }
    }

    if (bestPt === null) {
        usedFallback = true;
        for (const seg of props.segments) {
            for (const pt of seg.coordinates ?? []) {
                const d = haversineMeters(lat, lng, pt[0], pt[1]);
                if (d < bestDist) {
                    bestDist = d;
                    bestName = null;
                    bestSeg = seg.nama_segmen || seg.segmen_id;
                    bestPt = pt;
                }
            }
        }
    }

    return { bestDist, bestName, bestSeg, bestPt, usedFallback };
}

const nearestAnalysis = computed(() => {
    const lat = Number(prospectForm.latitude);
    const lng = Number(prospectForm.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || prospectForm.latitude === '' || prospectForm.longitude === '') {
        return null;
    }

    const { bestDist, bestName, bestSeg, bestPt, usedFallback } = findNearestSourcePoint(
        lat,
        lng,
        prospectForm.source_type,
    );

    if (bestPt === null || !Number.isFinite(bestDist)) return null;

    const effectiveDist =
        roadRouteData.value && Number.isFinite(roadRouteData.value.distance_meters)
            ? Math.round(roadRouteData.value.distance_meters)
            : Math.round(bestDist);
    const status =
        prospectForm.tipe_layanan === 'Broadband'
            ? effectiveDist <= 300
                ? 'COVERABLE'
                : 'OUT_OF_RANGE'
            : 'CONDITIONAL';
    return {
        sourceType: prospectForm.source_type,
        usedFallback,
        odpName: bestName,
        segmentName: bestSeg,
        distance: effectiveDist,
        straightDistance: Math.round(bestDist),
        recommendedCableWithSlack: Math.round(effectiveDist * 1.1),
        method: roadRouteData.value?.method ?? 'straight',
        geometry: roadRouteData.value?.geometry ?? null,
        targetPoint: bestPt,
        status,
        badge: coverageBadge(status),
    };
});

async function fetchRoadRouteEstimate() {
    if (!isMappingMode.value) {
        roadRouteData.value = null;
        roadRouteLoading.value = false;
        return;
    }

    const lat = Number(prospectForm.latitude);
    const lng = Number(prospectForm.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || prospectForm.latitude === '' || prospectForm.longitude === '') {
        roadRouteData.value = null;
        roadRouteLoading.value = false;
        return;
    }

    const { bestDist, bestPt } = findNearestSourcePoint(lat, lng, prospectForm.source_type);
    if (!bestPt) {
        roadRouteData.value = null;
        return;
    }

    if (routeAbortController) {
        routeAbortController.abort();
    }
    routeAbortController = new AbortController();
    roadRouteLoading.value = true;
    roadRouteData.value = null;
    renderPreviewMarker();

    try {
        const params = new URLSearchParams({
            from_lat: String(bestPt[0]),
            from_lng: String(bestPt[1]),
            to_lat: String(lat),
            to_lng: String(lng),
        });
        const res = await fetch(`/fo-map/route-estimate?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: routeAbortController.signal,
        });
        if (!res.ok) throw new Error('Route request failed');
        const json = await res.json();
        if (json && typeof json.distance_meters === 'number' && Array.isArray(json.geometry)) {
            roadRouteData.value = {
                method: json.method === 'road' ? 'road' : 'straight',
                distance_meters: json.distance_meters,
                straight_distance_meters: json.straight_distance_meters ?? Math.round(bestDist),
                geometry: json.geometry,
            };
        }
    } catch (err: any) {
        if (err?.name === 'AbortError') return;
        roadRouteData.value = null;
    } finally {
        roadRouteLoading.value = false;
        renderPreviewMarker();
    }
}

// Leaflet Map
const mapWrapper = ref<HTMLElement | null>(null);
const mapContainer = ref<HTMLElement | null>(null);
let mapResizeObserver: ResizeObserver | null = null;
let mainMap: L.Map | null = null;
let streetLayer: L.TileLayer | null = null;
let osmLayer: L.TileLayer | null = null;
let satLayer: L.TileLayer | null = null;
let segmentsLayerGroup: L.LayerGroup | null = null;
let nodesLayerGroup: L.LayerGroup | null = null;
let prospectsLayerGroup: L.LayerGroup | null = null;
let selectedProspectRouteLayer: L.LayerGroup | null = null;
let previewLayerGroup: L.LayerGroup | null = null;
const polylineMap = new Map<number, { layer: L.Polyline | L.CircleMarker; seg: FiberOpticSegmentRow }>();
const prospectMarkerMap = new Map<number, L.Marker>();

function initMap() {
    if (!mapContainer.value || mainMap) return;

    mainMap = L.map(mapContainer.value, {
        center: [-8.5833, 116.1167],
        zoom: 12,
        preferCanvas: true,
    });

    osmLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
        updateWhenIdle: true,
        updateWhenZooming: false,
        keepBuffer: 2,
    });

    streetLayer = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}',
        {
            attribution: 'Tiles &copy; Esri',
            maxZoom: 19,
            updateWhenIdle: true,
            updateWhenZooming: false,
            keepBuffer: 2,
        },
    );

    satLayer = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        {
            attribution: 'Tiles &copy; Esri',
            maxZoom: 19,
            updateWhenIdle: true,
            updateWhenZooming: false,
            keepBuffer: 2,
        },
    );

    osmLayer.addTo(mainMap);

    segmentsLayerGroup = L.layerGroup().addTo(mainMap);
    nodesLayerGroup = L.layerGroup().addTo(mainMap);
    prospectsLayerGroup = L.layerGroup().addTo(mainMap);
    selectedProspectRouteLayer = L.layerGroup().addTo(mainMap);
    previewLayerGroup = L.layerGroup().addTo(mainMap);

    mainMap.on('click', (e: L.LeafletMouseEvent) => {
        if (!isMappingMode.value) return;
        setProspectCoords(e.latlng.lat, e.latlng.lng);
    });

    renderAllLayers(true);
}

function setProspectCoords(lat: number, lng: number, updatePasteInput = true) {
    prospectForm.latitude = Number(lat.toFixed(7));
    prospectForm.longitude = Number(lng.toFixed(7));
    if (updatePasteInput) {
        coordPasteInput.value = `${prospectForm.latitude}, ${prospectForm.longitude}`;
    }
    renderPreviewMarker();
}

function parsePastedCoords(updatePasteInput = false) {
    const raw = coordPasteInput.value.trim();
    if (!raw) return;
    const parsed = parseCoordinates(raw);
    if (!parsed) return;
    setProspectCoords(parsed.lat, parsed.lng, updatePasteInput);
    mainMap?.flyTo([parsed.lat, parsed.lng], Math.max(mainMap.getZoom(), 16), { duration: 0.6 });
}

function useMyGps() {
    gpsError.value = '';
    if (!navigator.geolocation) {
        gpsError.value = 'Browser tidak mendukung GPS.';
        return;
    }
    gpsLoading.value = true;
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            gpsLoading.value = false;
            setProspectCoords(pos.coords.latitude, pos.coords.longitude);
            mainMap?.flyTo([pos.coords.latitude, pos.coords.longitude], 17, { duration: 0.7 });
        },
        () => {
            gpsLoading.value = false;
            gpsError.value = 'Gagal mengambil lokasi GPS. Pastikan izin lokasi aktif atau klik titik langsung di peta.';
        },
        { enableHighAccuracy: true, timeout: 10000 },
    );
}

function renderPreviewMarker() {
    if (!previewLayerGroup) return;
    previewLayerGroup.clearLayers();

    if (!isMappingMode.value) return;
    const lat = Number(prospectForm.latitude);
    const lng = Number(prospectForm.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || prospectForm.latitude === '' || prospectForm.longitude === '') {
        return;
    }

    const marker = L.marker([lat, lng], {
        icon: createProspectDivIcon('COVERABLE', true),
        draggable: true,
    });
    marker.on('dragend', () => {
        const pos = marker.getLatLng();
        setProspectCoords(pos.lat, pos.lng);
    });
    marker.bindTooltip('Titik Calon Pelanggan (geser untuk sesuaikan)', { direction: 'top', offset: [0, -14] });
    marker.addTo(previewLayerGroup);

    const analysis = nearestAnalysis.value;
    if (analysis?.targetPoint) {
        const isRoad = analysis.method === 'road' && Array.isArray(analysis.geometry) && analysis.geometry.length >= 2;
        const routePts: CoordPoint[] = isRoad ? analysis.geometry! : [analysis.targetPoint, [lat, lng]];

        // Outer white halo agar garis tarikan kabel jalan raya terlihat sangat jelas di atas peta
        if (isRoad) {
            L.polyline(routePts, {
                color: '#ffffff',
                weight: 7,
                opacity: 0.85,
            }).addTo(previewLayerGroup);
        }

        const line = L.polyline(routePts, {
            color: analysis.badge.color,
            weight: isRoad ? 4 : 3,
            dashArray: isRoad ? undefined : '6, 6',
            opacity: 0.95,
        });
        const labelText = roadRouteLoading.value
            ? `Menghitung jalur terdekat... (±${analysis.straightDistance.toLocaleString('id-ID')} m lurus)`
            : `±${analysis.distance.toLocaleString('id-ID')} m (${isRoad ? 'jalur terdekat' : 'garis lurus'}) ke ${analysis.odpName ?? analysis.segmentName ?? 'Jalur FO'}`;
        line.bindTooltip(labelText, { permanent: true, direction: 'center', className: 'text-xs font-bold' });
        line.addTo(previewLayerGroup);
    }
}

function renderSelectedProspectRoute(p: CustomerProspectRow | null) {
    if (!selectedProspectRouteLayer) return;
    selectedProspectRouteLayer.clearLayers();
    if (!p || !Array.isArray(p.route_geometry) || p.route_geometry.length < 2) return;

    const cov = coverageBadge(p.coverage_status);
    const isRoad = p.routing_method === 'road';

    L.polyline(p.route_geometry, {
        color: '#ffffff',
        weight: 6,
        opacity: 0.8,
    }).addTo(selectedProspectRouteLayer);

    const line = L.polyline(p.route_geometry, {
        color: cov.color,
        weight: 3.5,
        dashArray: isRoad ? undefined : '6, 6',
        opacity: 0.95,
    });
    const distLabel = p.distance_to_odp_meters != null ? formatMeters(p.distance_to_odp_meters) : '-';
    line.bindTooltip(
        `Tarikan kabel: ${distLabel} (${isRoad ? 'jalur terdekat' : 'garis lurus'}) ke ${p.nearest_odp_name ?? 'Jalur FO'}`,
        { direction: 'center' },
    );
    line.addTo(selectedProspectRouteLayer);
}

function buildSegmentPopupHtml(seg: FiberOpticSegmentRow): string {
    const badgeBg = seg.klasifikasi === 'Backbone' ? '#fb4f00' : '#0ea5e9';
    return `
        <div style="min-width:210px;font-family:sans-serif;font-size:12px;line-height:1.45;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:5px;">
                <strong style="font-size:13px;">${escapeHtml(seg.segmen_id)}</strong>
                <span style="background:${badgeBg};color:#fff;padding:2px 7px;border-radius:999px;font-size:10px;font-weight:700;">${escapeHtml(seg.klasifikasi)}</span>
            </div>
            <div style="font-weight:600;margin-bottom:6px;">${escapeHtml(seg.nama_segmen)}</div>
            <table style="width:100%;border-collapse:collapse;font-size:11px;">
                <tr><td style="color:#64748b;padding:2px 0;">Area / Kota</td><td style="text-align:right;font-weight:600;">${escapeHtml(seg.area_kota ?? '-')}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">Letak Kabel</td><td style="text-align:right;font-weight:600;">${escapeHtml(seg.letak_kabel)}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">Kapasitas Core</td><td style="text-align:right;font-weight:600;">${seg.jumlah_core} Core</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">Panjang Kabel</td><td style="text-align:right;font-weight:600;">${formatLength(seg.panjang_kabel)}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">ODC / JB / ODP</td><td style="text-align:right;font-weight:600;">${escapeHtml(seg.odc ?? '-')} / ${escapeHtml(seg.jb ?? '-')} / ${escapeHtml(seg.odp ?? '-')}</td></tr>
            </table>
        </div>
    `;
}

function buildProspectPopupHtml(p: CustomerProspectRow): string {
    const cov = coverageBadge(p.coverage_status);
    const gmapsUrl = `https://www.google.com/maps?q=${p.latitude},${p.longitude}`;
    return `
        <div style="min-width:230px;font-family:sans-serif;font-size:12px;line-height:1.45;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:4px;">
                <strong style="font-size:13px;color:#0f172a;">${escapeHtml(p.nama_calon_pelanggan)}</strong>
                <span style="background:${cov.color};color:#fff;padding:2px 7px;border-radius:999px;font-size:10px;font-weight:700;">${escapeHtml(p.tipe_layanan)}</span>
            </div>
            <div style="font-size:11px;color:#475569;margin-bottom:6px;">${escapeHtml(p.alamat)}</div>
            <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:6px;">
                <tr><td style="color:#64748b;padding:2px 0;">Estimasi Coverage</td><td style="text-align:right;font-weight:700;color:${cov.color};">${cov.label}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">ODP Terdekat</td><td style="text-align:right;font-weight:600;">${escapeHtml(p.nearest_odp_name ?? '-')}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">Tarikan Kabel</td><td style="text-align:right;font-weight:700;">${p.distance_to_odp_meters != null ? `${formatMeters(p.distance_to_odp_meters)} ${p.routing_method === 'road' ? '(jalur terdekat)' : '(lurus)'}` : '-'}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">Bandwidth</td><td style="text-align:right;font-weight:600;">${escapeHtml(p.kebutuhan_bandwidth ?? '-')}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">Kontak</td><td style="text-align:right;font-weight:600;">${escapeHtml(p.kontak ?? '-')}</td></tr>
                <tr><td style="color:#64748b;padding:2px 0;">Sales / Penginput</td><td style="text-align:right;font-weight:600;">${escapeHtml(p.pic_sales ?? '-')}</td></tr>
            </table>
            ${p.catatan ? `<div style="font-size:11px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:5px 7px;margin-bottom:6px;color:#334155;">${escapeHtml(p.catatan)}</div>` : ''}
            <a href="${gmapsUrl}" target="_blank" rel="noopener" style="display:inline-block;font-size:11px;font-weight:700;color:#fb4f00;text-decoration:none;">Buka di Google Maps &rarr;</a>
        </div>
    `;
}

function renderAllLayers(fitBounds = false) {
    if (!mainMap || !segmentsLayerGroup || !nodesLayerGroup || !prospectsLayerGroup) return;

    segmentsLayerGroup.clearLayers();
    nodesLayerGroup.clearLayers();
    prospectsLayerGroup.clearLayers();
    polylineMap.clear();
    prospectMarkerMap.clear();

    const bounds = L.latLngBounds([]);

    for (const seg of filteredSegments.value) {
        const coords = seg.coordinates ?? [];
        const color = segmentColor(seg);
        const isSelected = selectedSegmentId.value === seg.id;
        const isDarat = seg.letak_kabel === 'Darat';

        if (coords.length >= 2) {
            const line = L.polyline(coords, {
                color,
                weight: isSelected ? 6 : seg.klasifikasi === 'Backbone' ? 4 : 3,
                opacity: isSelected ? 1 : 0.88,
                dashArray: isDarat ? '8, 6' : undefined,
            });
            line.bindPopup(() => buildSegmentPopupHtml(seg));
            line.on('click', () => {
                if (!isMappingMode.value) selectedSegmentId.value = seg.id;
            });
            line.addTo(segmentsLayerGroup);
            polylineMap.set(seg.id, { layer: line, seg });
            coords.forEach((pt) => bounds.extend(pt));
        } else if (coords.length === 1) {
            const dot = L.circleMarker(coords[0], {
                radius: isSelected ? 9 : 6,
                color,
                fillColor: color,
                fillOpacity: 0.9,
            });
            dot.bindPopup(() => buildSegmentPopupHtml(seg));
            dot.addTo(segmentsLayerGroup);
            polylineMap.set(seg.id, { layer: dot, seg });
            bounds.extend(coords[0]);
        }

        if (showInfraNodes.value) {
            for (const node of seg.map_nodes ?? []) {
                if (typeof node.lat !== 'number' || typeof node.lng !== 'number') continue;
                const marker = L.marker([node.lat, node.lng], {
                    icon: createNodeDivIcon(node.type),
                });
                marker.bindPopup(() => {
                    const odpKey = String(node.name ?? '').trim().toUpperCase();
                    const custCount = node.type === 'ODP' ? (props.odpCustomerCounts?.[odpKey] ?? 0) : null;
                    return `
                        <div style="min-width:185px;font-family:sans-serif;font-size:12px;line-height:1.45;">
                            <div style="font-weight:800;font-size:13px;color:#0f172a;">${escapeHtml(node.name || node.type)}</div>
                            <div style="font-size:11px;color:#475569;margin-top:2px;">Tipe: <strong>${escapeHtml(node.type)}</strong></div>
                            <div style="font-size:11px;color:#475569;">Segmen: <strong>${escapeHtml(seg.nama_segmen)}</strong></div>
                            ${custCount !== null ? `<div style="margin-top:5px;padding-top:5px;border-top:1px solid #e2e8f0;font-size:11px;color:#0284c7;font-weight:700;">Pelanggan aktif terhubung: ${custCount}</div>` : ''}
                            <div style="font-size:10px;color:#94a3b8;margin-top:4px;">${node.lat.toFixed(6)}, ${node.lng.toFixed(6)}</div>
                        </div>
                    `;
                });
                marker.addTo(nodesLayerGroup);
                bounds.extend([node.lat, node.lng]);
            }
        }
    }

    if (showProspectsLayer.value) {
        for (const p of filteredProspects.value) {
            const marker = L.marker([p.latitude, p.longitude], {
                icon: createProspectDivIcon(p.coverage_status, false),
            });
            marker.bindPopup(() => buildProspectPopupHtml(p));
            marker.on('click', () => {
                selectedProspectId.value = p.id;
                renderSelectedProspectRoute(p);
            });
            marker.addTo(prospectsLayerGroup);
            prospectMarkerMap.set(p.id, marker);
            bounds.extend([p.latitude, p.longitude]);
        }
    }

    if (fitBounds && bounds.isValid()) {
        mainMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 16 });
    }
}

function focusSegment(seg: FiberOpticSegmentRow) {
    selectedSegmentId.value = seg.id;
    const entry = polylineMap.get(seg.id);
    if (entry && mainMap) {
        const { layer } = entry;
        if ('getBounds' in layer) {
            mainMap.fitBounds(layer.getBounds(), { padding: [50, 50], maxZoom: 16 });
        } else {
            mainMap.flyTo(layer.getLatLng(), 16, { duration: 0.5 });
        }
        layer.openPopup();
    }
}

function focusProspect(p: CustomerProspectRow) {
    selectedProspectId.value = p.id;
    renderSelectedProspectRoute(p);
    const marker = prospectMarkerMap.get(p.id);
    if (marker && mainMap) {
        if (Array.isArray(p.route_geometry) && p.route_geometry.length >= 2) {
            mainMap.fitBounds(L.latLngBounds(p.route_geometry), { padding: [60, 60], maxZoom: 17 });
        } else {
            mainMap.flyTo([p.latitude, p.longitude], 17, { duration: 0.6 });
        }
        marker.openPopup();
    }
}

function toggleMappingMode() {
    isMappingMode.value = !isMappingMode.value;
    successBanner.value = '';
    gpsError.value = '';
    renderPreviewMarker();
}

function submitProspect() {
    successBanner.value = '';
    prospectForm.post('/fo-map/prospects', {
        preserveScroll: true,
        onSuccess: () => {
            const savedLat = Number(prospectForm.latitude);
            const savedLng = Number(prospectForm.longitude);
            prospectForm.reset();
            coordPasteInput.value = '';
            isMappingMode.value = false;
            leftPanelTab.value = 'prospects';
            successBanner.value = 'Calon pelanggan baru berhasil dimapping ke peta Infrastruktur FO.';
            renderPreviewMarker();
            renderAllLayers(false);
            if (Number.isFinite(savedLat) && Number.isFinite(savedLng)) {
                mainMap?.flyTo([savedLat, savedLng], 17, { duration: 0.6 });
            }
        },
    });
}

watch(mapStyle, (val) => {
    if (!mainMap || !streetLayer || !osmLayer || !satLayer) return;
    [osmLayer, streetLayer, satLayer].forEach((lyr) => {
        if (mainMap!.hasLayer(lyr)) mainMap!.removeLayer(lyr);
    });
    if (val === 'satellite') {
        satLayer.addTo(mainMap);
    } else if (val === 'street') {
        streetLayer.addTo(mainMap);
    } else {
        osmLayer.addTo(mainMap);
    }
});

watch(selectedSegmentId, (newId, oldId) => {
    if (oldId != null) {
        const prev = polylineMap.get(oldId);
        if (prev) {
            if ('setStyle' in prev.layer) {
                prev.layer.setStyle({
                    weight: prev.seg.klasifikasi === 'Backbone' ? 4 : 3,
                    opacity: 0.88,
                });
            }
        }
    }
    if (newId != null) {
        const curr = polylineMap.get(newId);
        if (curr && 'setStyle' in curr.layer) {
            curr.layer.setStyle({ weight: 6, opacity: 1 });
        }
    }
});

watch(
    [filteredSegments, filteredProspects, showInfraNodes, showProspectsLayer],
    () => renderAllLayers(false),
);

watch(
    () => prospectForm.tipe_layanan,
    () => renderPreviewMarker(),
);

watch(
    () => [prospectForm.latitude, prospectForm.longitude, prospectForm.source_type, isMappingMode.value],
    () => {
        renderPreviewMarker();
        void fetchRoadRouteEstimate();
    },
);

watch(showLeftPanel, async () => {
    await nextTick();
    mainMap?.invalidateSize({ animate: false });
    setTimeout(() => mainMap?.invalidateSize({ animate: false }), 150);
});

watch(isMappingMode, async () => {
    await nextTick();
    mainMap?.invalidateSize({ animate: false });
    setTimeout(() => mainMap?.invalidateSize({ animate: false }), 150);
});

onMounted(() => {
    initMap();
    if (mapWrapper.value && typeof ResizeObserver !== 'undefined') {
        mapResizeObserver = new ResizeObserver(() => {
            mainMap?.invalidateSize({ animate: false });
        });
        mapResizeObserver.observe(mapWrapper.value);
    }
});

onBeforeUnmount(() => {
    mapResizeObserver?.disconnect();
    mapResizeObserver = null;
    mainMap?.remove();
    mainMap = null;
});
</script>

<template>
    <Head title="Peta Infrastruktur Fiber Optik & Mapping Calon Pelanggan" />

    <div class="flex h-screen w-screen flex-col overflow-hidden bg-background text-foreground">
        <!-- Top Header Bar -->
        <header class="z-20 flex flex-wrap items-center justify-between gap-3 border-b border-border bg-card px-4 py-2.5 shadow-2xs">
            <div class="flex items-center gap-3">
                <div class="flex size-9 items-center justify-center rounded-xl bg-[#fb4f00] text-white shadow-xs">
                    <Cable class="size-5" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-sm font-extrabold tracking-tight text-foreground sm:text-base">
                            Infrastruktur Fiber Optik
                        </h1>
                        <span class="inline-flex items-center gap-1 rounded-full border border-sky-500/30 bg-sky-500/10 px-2 py-0.5 text-[10px] font-bold text-sky-700 dark:text-sky-300">
                            <Eye class="size-3" /> View Only
                        </span>
                    </div>
                    <p class="text-[11px] text-muted-foreground">
                        Peta jaringan FO & mapping titik calon pelanggan baru
                    </p>
                </div>
            </div>

            <!-- Compact Stats Pills -->
            <div class="hidden items-center gap-2 xl:flex">
                <div class="rounded-lg border border-border bg-muted/40 px-2.5 py-1 text-xs">
                    <span class="text-muted-foreground">Segmen:</span>
                    <strong class="ml-1 text-foreground">{{ stats.total_segments }}</strong>
                </div>
                <div class="rounded-lg border border-border bg-muted/40 px-2.5 py-1 text-xs">
                    <span class="text-muted-foreground">Panjang FO:</span>
                    <strong class="ml-1 text-foreground">{{ formatLength(stats.total_length_meters) }}</strong>
                </div>
                <div class="rounded-lg border border-border bg-muted/40 px-2.5 py-1 text-xs">
                    <span class="text-muted-foreground">Titik ODP:</span>
                    <strong class="ml-1 text-sky-600 dark:text-sky-400">{{ stats.total_odp }}</strong>
                </div>
                <div class="rounded-lg border border-border bg-muted/40 px-2.5 py-1 text-xs">
                    <span class="text-muted-foreground">Calon Pelanggan:</span>
                    <strong class="ml-1 text-[#fb4f00]">{{ stats.total_prospects }}</strong>
                    <span class="ml-1 text-[10px] text-emerald-600">({{ stats.coverable_prospects }} tercover)</span>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-bold shadow-xs transition-all active:scale-95"
                    :class="
                        isMappingMode
                            ? 'bg-slate-800 text-white hover:bg-slate-900 dark:bg-slate-200 dark:text-slate-900'
                            : 'bg-[#fb4f00] text-white hover:bg-[#e54800]'
                    "
                    @click="toggleMappingMode"
                >
                    <component :is="isMappingMode ? X : UserPlus" class="size-4" />
                    <span>{{ isMappingMode ? 'Tutup Form Mapping' : 'Mapping Calon Pelanggan' }}</span>
                </button>
            </div>
        </header>

        <!-- Filter & Layer Toolbar -->
        <div class="z-10 flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-2 text-xs">
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 font-semibold text-foreground hover:bg-muted"
                    @click="showLeftPanel = !showLeftPanel"
                >
                    <component :is="showLeftPanel ? PanelLeftClose : PanelLeftOpen" class="size-3.5" />
                    <span class="hidden sm:inline">Daftar</span>
                </button>

                <div class="relative">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari segmen, ODP, atau calon pelanggan..."
                        class="w-56 rounded-lg border border-border bg-background py-1.5 pr-3 pl-8 text-xs focus:border-[#fb4f00] focus:outline-none sm:w-64"
                    />
                </div>

                <select
                    v-model="filterKlasifikasi"
                    class="rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                >
                    <option value="">Semua Klasifikasi</option>
                    <option value="Backbone">Backbone</option>
                    <option value="Distribusi">Distribusi</option>
                </select>

                <select
                    v-model="filterLetakKabel"
                    class="rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                >
                    <option value="">Semua Letak Kabel</option>
                    <option value="Udara">Udara</option>
                    <option value="Darat">Darat</option>
                </select>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-border bg-background px-2.5 py-1.5 font-medium">
                    <input v-model="showInfraNodes" type="checkbox" class="accent-[#fb4f00]" />
                    <span>Node FO (ODP/ODC)</span>
                </label>

                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-border bg-background px-2.5 py-1.5 font-medium">
                    <input v-model="showProspectsLayer" type="checkbox" class="accent-[#fb4f00]" />
                    <span>Calon Pelanggan</span>
                </label>

                <div class="inline-flex items-center rounded-lg border border-border bg-background p-0.5">
                    <button
                        type="button"
                        class="rounded-md px-2.5 py-1 font-semibold transition-colors"
                        :class="mapStyle === 'osm' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground'"
                        @click="mapStyle = 'osm'"
                    >
                        Peta
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-2.5 py-1 font-semibold transition-colors"
                        :class="mapStyle === 'street' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground'"
                        @click="mapStyle = 'street'"
                    >
                        Street
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-2.5 py-1 font-semibold transition-colors"
                        :class="mapStyle === 'satellite' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground'"
                        @click="mapStyle = 'satellite'"
                    >
                        Satelit
                    </button>
                </div>

                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 font-semibold hover:bg-muted"
                    title="Reset tampilan peta ke seluruh jalur"
                    @click="renderAllLayers(true)"
                >
                    <RotateCcw class="size-3.5" />
                    <span class="hidden sm:inline">Fit Peta</span>
                </button>
            </div>
        </div>

        <!-- Success Banner -->
        <div
            v-if="successBanner"
            class="flex items-center justify-between border-b border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-xs font-semibold text-emerald-700 dark:text-emerald-300"
        >
            <div class="flex items-center gap-2">
                <CheckCircle2 class="size-4 shrink-0" />
                <span>{{ successBanner }}</span>
            </div>
            <button type="button" class="hover:opacity-70" @click="successBanner = ''">
                <X class="size-4" />
            </button>
        </div>

        <!-- Main Workspace: Left Sidebar + Map + Right Prospect Drawer -->
        <div class="relative flex min-h-0 flex-1 overflow-hidden">
            <!-- Left List Sidebar -->
            <aside
                v-if="showLeftPanel"
                class="flex w-72 shrink-0 flex-col border-r border-border bg-card sm:w-80"
            >
                <div class="grid grid-cols-2 border-b border-border bg-muted/30 p-1 text-xs font-bold">
                    <button
                        type="button"
                        class="rounded-lg py-1.5 transition-colors"
                        :class="leftPanelTab === 'prospects' ? 'bg-background text-[#fb4f00] shadow-2xs' : 'text-muted-foreground hover:text-foreground'"
                        @click="leftPanelTab = 'prospects'"
                    >
                        Calon Pelanggan ({{ filteredProspects.length }})
                    </button>
                    <button
                        type="button"
                        class="rounded-lg py-1.5 transition-colors"
                        :class="leftPanelTab === 'segments' ? 'bg-background text-[#fb4f00] shadow-2xs' : 'text-muted-foreground hover:text-foreground'"
                        @click="leftPanelTab = 'segments'"
                    >
                        Segmen FO ({{ filteredSegments.length }})
                    </button>
                </div>

                <!-- Tab 1: Prospects List -->
                <div v-if="leftPanelTab === 'prospects'" class="flex-1 divide-y divide-border/60 overflow-y-auto">
                    <div
                        v-for="p in filteredProspects"
                        :key="p.id"
                        class="cursor-pointer p-3 transition-colors hover:bg-muted/40"
                        :class="selectedProspectId === p.id ? 'bg-[#fb4f00]/5 ring-1 ring-inset ring-[#fb4f00]/30' : ''"
                        @click="focusProspect(p)"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="font-bold text-xs text-foreground">{{ p.nama_calon_pelanggan }}</div>
                            <span class="shrink-0 rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-foreground">
                                {{ p.tipe_layanan }}
                            </span>
                        </div>
                        <p class="mt-0.5 line-clamp-2 text-[11px] text-muted-foreground">{{ p.alamat }}</p>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-1.5">
                            <span
                                class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-bold"
                                :class="coverageBadge(p.coverage_status).class"
                            >
                                {{ coverageBadge(p.coverage_status).label }}
                            </span>
                            <span v-if="p.distance_to_odp_meters != null" class="text-[10px] font-semibold text-muted-foreground">
                                {{ p.nearest_odp_name ? `${p.nearest_odp_name} · ` : '' }}{{ formatMeters(p.distance_to_odp_meters) }}
                            </span>
                        </div>
                        <div v-if="p.pic_sales" class="mt-1 text-[10px] text-muted-foreground">
                            Sales: <strong class="text-foreground">{{ p.pic_sales }}</strong>
                        </div>
                    </div>

                    <div v-if="filteredProspects.length === 0" class="p-8 text-center text-xs text-muted-foreground">
                        <MapPin class="mx-auto mb-2 size-7 opacity-35" />
                        <p class="font-semibold text-foreground">Belum ada data calon pelanggan.</p>
                        <p class="mt-1 text-[11px]">Klik tombol <strong>Mapping Calon Pelanggan</strong> di kanan atas untuk menandai titik lokasi baru.</p>
                    </div>
                </div>

                <!-- Tab 2: FO Segments List (View Only) -->
                <div v-else class="flex-1 divide-y divide-border/60 overflow-y-auto">
                    <div
                        v-for="seg in filteredSegments"
                        :key="seg.id"
                        class="cursor-pointer p-3 transition-colors hover:bg-muted/40"
                        :class="selectedSegmentId === seg.id ? 'bg-[#fb4f00]/5 ring-1 ring-inset ring-[#fb4f00]/30' : ''"
                        @click="focusSegment(seg)"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                <span
                                    class="size-2.5 shrink-0 rounded-full"
                                    :style="{ backgroundColor: segmentColor(seg) }"
                                ></span>
                                <span class="text-xs font-bold text-foreground">{{ seg.segmen_id }}</span>
                            </div>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="seg.klasifikasi === 'Backbone' ? 'bg-[#fb4f00]/15 text-[#fb4f00]' : 'bg-sky-500/15 text-sky-600'"
                            >
                                {{ seg.klasifikasi }}
                            </span>
                        </div>
                        <div class="mt-0.5 text-xs font-semibold text-foreground">{{ seg.nama_segmen }}</div>
                        <div class="mt-1 flex items-center justify-between text-[11px] text-muted-foreground">
                            <span>{{ seg.area_kota || '-' }} · {{ seg.letak_kabel }}</span>
                            <span class="font-semibold text-foreground">{{ formatLength(seg.panjang_kabel) }}</span>
                        </div>
                    </div>

                    <div v-if="filteredSegments.length === 0" class="p-8 text-center text-xs text-muted-foreground">
                        <Layers class="mx-auto mb-2 size-7 opacity-35" />
                        <p>Tidak ada segmen FO yang cocok dengan filter.</p>
                    </div>
                </div>

                <!-- Legend Footer -->
                <div class="border-t border-border bg-muted/20 px-3 py-2 text-[10px] text-muted-foreground">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="inline-flex items-center gap-1"><span class="h-0.5 w-3 bg-[#fb4f00]"></span> Backbone</span>
                        <span class="inline-flex items-center gap-1"><span class="h-0.5 w-3 bg-[#0ea5e9]"></span> Distribusi</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-[#0284c7]"></span> ODP</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-[#10b981]"></span> Tercover (≤300m)</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-[#f59e0b]"></span> Kondisional</span>
                        <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-[#ef4444]"></span> >300m</span>
                    </div>
                </div>
            </aside>

            <!-- Center Interactive Map -->
            <main
                ref="mapWrapper"
                class="relative flex-1 overflow-hidden"
                :class="isMappingMode ? '[&_.leaflet-container]:!cursor-crosshair' : ''"
            >
                <div ref="mapContainer" class="h-full w-full"></div>

                <!-- Floating Hint When Mapping Mode is Active -->
                <div
                    v-if="isMappingMode"
                    class="pointer-events-none absolute top-3 left-1/2 z-[1000] -translate-x-1/2 rounded-full border border-[#fb4f00]/40 bg-background/95 px-4 py-1.5 text-xs font-bold text-foreground shadow-lg backdrop-blur"
                >
                    <span class="inline-flex items-center gap-1.5">
                        <Crosshair class="size-3.5 text-[#fb4f00]" />
                        Klik langsung titik lokasi calon pelanggan di peta (pin dapat digeser)
                    </span>
                </div>
            </main>

            <!-- Right Drawer: Form Mapping Calon Pelanggan Baru -->
            <aside
                v-if="isMappingMode"
                class="z-20 flex w-full max-w-sm shrink-0 flex-col border-l border-border bg-card shadow-xl sm:w-96"
            >
                <div class="flex items-center justify-between border-b border-border px-4 py-3">
                    <div class="flex items-center gap-2">
                        <div class="flex size-8 items-center justify-center rounded-lg bg-[#fb4f00]/15 text-[#fb4f00]">
                            <UserPlus class="size-4" />
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-foreground">Mapping Calon Pelanggan</h2>
                            <p class="text-[11px] text-muted-foreground">Tandai titik di peta & lengkapi data</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="toggleMappingMode"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <form class="flex flex-1 flex-col gap-3 overflow-y-auto p-4 text-xs" @submit.prevent="submitProspect">
                    <!-- Coordinate Picker & GPS -->
                    <div class="rounded-xl border border-border bg-muted/30 p-3 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-foreground">Koordinat Lokasi *</span>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg bg-sky-600 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-sky-700 disabled:opacity-50"
                                :disabled="gpsLoading"
                                @click="useMyGps"
                            >
                                <LocateFixed class="size-3" />
                                <span>{{ gpsLoading ? 'Mencari...' : 'Gunakan GPS' }}</span>
                            </button>
                        </div>

                        <input
                            v-model="coordPasteInput"
                            type="text"
                            placeholder="Tempel koordinat: -8.5833, 116.1167 atau 8°37'51.31&quot;S 116° 9'0.10&quot;E"
                            class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                            @input="parsePastedCoords(false)"
                            @change="parsePastedCoords(false)"
                            @blur="parsePastedCoords(false)"
                        />

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="text-[10px] font-semibold text-muted-foreground">Latitude</label>
                                <input
                                    v-model="prospectForm.latitude"
                                    type="number"
                                    step="any"
                                    required
                                    placeholder="-8.583300"
                                    class="mt-0.5 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs focus:border-[#fb4f00] focus:outline-none"
                                />
                            </div>
                            <div>
                                <label class="text-[10px] font-semibold text-muted-foreground">Longitude</label>
                                <input
                                    v-model="prospectForm.longitude"
                                    type="number"
                                    step="any"
                                    required
                                    placeholder="116.116700"
                                    class="mt-0.5 w-full rounded-lg border border-border bg-background px-2 py-1 text-xs focus:border-[#fb4f00] focus:outline-none"
                                />
                            </div>
                        </div>

                        <p v-if="gpsError" class="text-[11px] text-rose-600">{{ gpsError }}</p>
                        <p v-if="prospectForm.errors.latitude || prospectForm.errors.longitude" class="text-[11px] text-rose-600">
                            {{ prospectForm.errors.latitude || prospectForm.errors.longitude }}
                        </p>
                    </div>

                    <!-- Pilihan Sumber Tarikan Kabel: Opsi Utama ODP, Opsi Kedua Slack -->
                    <div class="rounded-xl border border-border bg-muted/25 p-2.5 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-foreground">Titik Asal Tarikan Kabel</span>
                            <span class="text-[10px] text-muted-foreground">
                                ODP: {{ allOdpPoints.length }} · Slack: {{ allSlackPoints.length }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-1.5">
                            <button
                                type="button"
                                class="flex items-center justify-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-bold transition-all"
                                :class="
                                    prospectForm.source_type === 'ODP'
                                        ? 'border-sky-600 bg-sky-600 text-white shadow-2xs'
                                        : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                "
                                @click="prospectForm.source_type = 'ODP'"
                            >
                                <span>1. ODP</span>
                                <span
                                    class="rounded px-1 py-0.2 text-[9px]"
                                    :class="prospectForm.source_type === 'ODP' ? 'bg-white/20 text-white' : 'bg-muted text-muted-foreground'"
                                >
                                    Utama
                                </span>
                            </button>
                            <button
                                type="button"
                                class="flex items-center justify-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-bold transition-all"
                                :class="
                                    prospectForm.source_type === 'Slack'
                                        ? 'border-violet-600 bg-violet-600 text-white shadow-2xs'
                                        : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                "
                                @click="prospectForm.source_type = 'Slack'"
                            >
                                <span>2. Slack</span>
                                <span
                                    class="rounded px-1 py-0.2 text-[9px]"
                                    :class="prospectForm.source_type === 'Slack' ? 'bg-white/20 text-white' : 'bg-muted text-muted-foreground'"
                                >
                                    Opsi 2
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Live Nearest ODP/Slack Road Cable Pull & Coverage Analysis -->
                    <div
                        v-if="nearestAnalysis"
                        class="rounded-xl border p-3 space-y-1.5"
                        :class="nearestAnalysis.badge.class"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1 font-bold">
                                <RadioTower class="size-3.5" />
                                Tarikan Kabel & Coverage
                            </span>
                            <span class="font-extrabold">{{ nearestAnalysis.badge.label }}</span>
                        </div>
                        <div class="text-[11px] space-y-0.5 opacity-95">
                            <div>
                                {{ nearestAnalysis.sourceType === 'Slack' ? 'Slack' : 'ODP' }} terdekat:
                                <strong>{{ nearestAnalysis.odpName ?? 'Jalur FO' }}</strong>
                                <span v-if="nearestAnalysis.segmentName"> ({{ nearestAnalysis.segmentName }})</span>
                            </div>
                            <div
                                v-if="nearestAnalysis.sourceType === 'Slack' && nearestAnalysis.usedFallback"
                                class="text-[10px] font-semibold italic"
                            >
                                * Belum ada titik node Slack pada peta, otomatis memakai titik jalur FO terdekat.
                            </div>
                            <div v-if="roadRouteLoading" class="font-semibold italic">
                                Menghitung rute tarikan kabel jalur terdekat...
                            </div>
                            <template v-else>
                                <div>
                                    Estimasi tarikan kabel
                                    <span class="font-semibold">({{ nearestAnalysis.method === 'road' ? 'jalur terdekat' : 'garis lurus' }})</span>:
                                    <strong class="text-xs">±{{ formatMeters(nearestAnalysis.distance) }}</strong>
                                </div>
                                <div class="text-[10px] opacity-85">
                                    Rekomendasi +10% slack: <strong>±{{ formatMeters(nearestAnalysis.recommendedCableWithSlack) }}</strong>
                                    <span v-if="nearestAnalysis.method === 'road'"> · Garis lurus: ±{{ formatMeters(nearestAnalysis.straightDistance) }}</span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">Nama Calon Pelanggan / Usaha *</label>
                        <input
                            v-model="prospectForm.nama_calon_pelanggan"
                            type="text"
                            required
                            placeholder="Contoh: Hotel Lombok Indah / Bpk. Ahmad"
                            class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        />
                        <p v-if="prospectForm.errors.nama_calon_pelanggan" class="mt-0.5 text-[11px] text-rose-600">
                            {{ prospectForm.errors.nama_calon_pelanggan }}
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="font-semibold text-foreground">Tipe Layanan *</label>
                            <select
                                v-model="prospectForm.tipe_layanan"
                                required
                                class="mt-1 w-full rounded-lg border border-border bg-background px-2.5 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                            >
                                <option value="Broadband">Broadband</option>
                                <option value="Busol">Busol</option>
                                <option value="Metro">Metro</option>
                                <option value="Dark Fiber">Dark Fiber</option>
                                <option value="Collocation">Collocation</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold text-foreground">Kebutuhan Bandwidth</label>
                            <input
                                v-model="prospectForm.kebutuhan_bandwidth"
                                type="text"
                                placeholder="Mis: 50 Mbps"
                                class="mt-1 w-full rounded-lg border border-border bg-background px-2.5 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="font-semibold text-foreground">No. HP / WhatsApp</label>
                            <input
                                v-model="prospectForm.kontak"
                                type="text"
                                placeholder="08xxxxxxxxxx"
                                class="mt-1 w-full rounded-lg border border-border bg-background px-2.5 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="font-semibold text-foreground">Sales / Penginput</label>
                            <input
                                v-model="prospectForm.pic_sales"
                                type="text"
                                placeholder="Nama sales / tim"
                                class="mt-1 w-full rounded-lg border border-border bg-background px-2.5 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">Alamat Lengkap *</label>
                        <textarea
                            v-model="prospectForm.alamat"
                            rows="2"
                            required
                            placeholder="Jalan, RT/RW, Kelurahan, Kecamatan, Kota..."
                            class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        ></textarea>
                        <p v-if="prospectForm.errors.alamat" class="mt-0.5 text-[11px] text-rose-600">
                            {{ prospectForm.errors.alamat }}
                        </p>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">Catatan Tambahan</label>
                        <textarea
                            v-model="prospectForm.catatan"
                            rows="2"
                            placeholder="Patokan lokasi, rencana aktivasi, atau catatan survey..."
                            class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        ></textarea>
                    </div>

                    <div class="mt-auto flex items-center justify-end gap-2 border-t border-border pt-3">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-3.5 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted"
                            @click="toggleMappingMode"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#e54800] disabled:opacity-50"
                            :disabled="prospectForm.processing"
                        >
                            <Navigation class="size-3.5" />
                            <span>{{ prospectForm.processing ? 'Menyimpan...' : 'Simpan Mapping' }}</span>
                        </button>
                    </div>
                </form>
            </aside>
        </div>
    </div>
</template>
