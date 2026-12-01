<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Cable,
    Download,
    Layers,
    MapPin,
    Pencil,
    Plus,
    RotateCcw,
    Route as RouteIcon,
    Search,
    Trash2,
    Upload,
    X,
} from '@lucide/vue';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRole } from '@/composables/useRole';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Infrastruktur FO', href: '/infrastruktur-fo' },
        ],
    },
});

type CoordPoint = [number, number];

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
    target_month: string | null;
    coordinates: CoordPoint[] | null;
    color: string | null;
    keterangan: string | null;
};

type Stats = {
    total_segments: number;
    backbone_count: number;
    distribusi_count: number;
    udara_count: number;
    darat_count: number;
    total_length_meters: number;
};

const props = defineProps<{
    segments: FiberOpticSegmentRow[];
    stats: Stats;
    filters: {
        q?: string;
        klasifikasi?: string;
        letak_kabel?: string;
    };
}>();

const { canManage } = useRole();

const search = ref(props.filters?.q ?? '');
const filterKlasifikasi = ref(props.filters?.klasifikasi ?? '');
const filterLetakKabel = ref(props.filters?.letak_kabel ?? '');
const mapStyle = ref<'osm' | 'satellite'>('osm');
const selectedSegmentId = ref<number | null>(null);

const filteredSegments = computed(() => {
    const term = search.value.trim().toLowerCase();
    return props.segments.filter((seg) => {
        if (filterKlasifikasi.value && seg.klasifikasi !== filterKlasifikasi.value) {
            return false;
        }
        if (filterLetakKabel.value && seg.letak_kabel !== filterLetakKabel.value) {
            return false;
        }
        if (!term) return true;
        return [
            seg.segmen_id,
            seg.nama_segmen,
            seg.area_kota,
            seg.klasifikasi,
            seg.letak_kabel,
            seg.target_month,
        ]
            .filter(Boolean)
            .some((v) => String(v).toLowerCase().includes(term));
    });
});

const exportKmzUrl = computed(() => {
    const params = new URLSearchParams();
    if (search.value.trim()) params.set('q', search.value.trim());
    if (filterKlasifikasi.value) params.set('klasifikasi', filterKlasifikasi.value);
    if (filterLetakKabel.value) params.set('letak_kabel', filterLetakKabel.value);
    const qs = params.toString();
    return qs ? `/infrastruktur-fo/export-kmz?${qs}` : '/infrastruktur-fo/export-kmz';
});

function formatLength(meters: number): string {
    if (!meters || meters <= 0) return '0 m';
    if (meters >= 1000) {
        return `${(meters / 1000).toFixed(2)} km (${Math.round(meters).toLocaleString('id-ID')} m)`;
    }
    return `${Math.round(meters).toLocaleString('id-ID')} m`;
}

function segmentColor(seg: FiberOpticSegmentRow): string {
    if (seg.color) return seg.color;
    return seg.klasifikasi === 'Backbone' ? '#fb4f00' : '#0ea5e9';
}

// -------------------------------------------------------------
// Main Interactive Map (Leaflet)
// -------------------------------------------------------------
const mapContainer = ref<HTMLElement | null>(null);
let mainMap: L.Map | null = null;
let osmLayer: L.TileLayer | null = null;
let satLayer: L.TileLayer | null = null;
let segmentsLayerGroup: L.LayerGroup | null = null;
const polylineMap = new Map<number, L.Polyline | L.CircleMarker>();

function initMainMap() {
    if (!mapContainer.value || mainMap) return;

    // Default center: Mataram / Lombok, NTB
    mainMap = L.map(mapContainer.value, {
        center: [-8.5833, 116.1167],
        zoom: 12,
    });

    osmLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
    });

    satLayer = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        {
            attribution: 'Tiles &copy; Esri',
            maxZoom: 19,
        },
    );

    if (mapStyle.value === 'satellite') {
        satLayer.addTo(mainMap);
    } else {
        osmLayer.addTo(mainMap);
    }

    segmentsLayerGroup = L.layerGroup().addTo(mainMap);
    renderSegmentsOnMap(true);
}

watch(mapStyle, (val) => {
    if (!mainMap || !osmLayer || !satLayer) return;
    if (val === 'satellite') {
        if (mainMap.hasLayer(osmLayer)) mainMap.removeLayer(osmLayer);
        satLayer.addTo(mainMap);
    } else {
        if (mainMap.hasLayer(satLayer)) mainMap.removeLayer(satLayer);
        osmLayer.addTo(mainMap);
    }
});

function buildPopupHtml(seg: FiberOpticSegmentRow): string {
    const badgeBg = seg.klasifikasi === 'Backbone' ? '#fb4f00' : '#0ea5e9';
    return `
        <div style="min-width:220px;font-family:sans-serif;font-size:12px;line-height:1.45;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
                <strong style="font-size:13px;">${seg.segmen_id}</strong>
                <span style="background:${badgeBg};color:#fff;padding:2px 7px;border-radius:999px;font-size:10px;font-weight:700;">${seg.klasifikasi}</span>
            </div>
            <div style="font-weight:600;margin-bottom:6px;">${seg.nama_segmen}</div>
            <table style="width:100%;border-collapse:collapse;font-size:11px;">
                <tr><td style="color:#666;padding:2px 0;">No</td><td style="text-align:right;font-weight:600;">${seg.no ?? '-'}</td></tr>
                <tr><td style="color:#666;padding:2px 0;">Area / Kota</td><td style="text-align:right;font-weight:600;">${seg.area_kota ?? '-'}</td></tr>
                <tr><td style="color:#666;padding:2px 0;">Letak Kabel</td><td style="text-align:right;font-weight:600;">${seg.letak_kabel}</td></tr>
                <tr><td style="color:#666;padding:2px 0;">Jumlah Core</td><td style="text-align:right;font-weight:600;">${seg.jumlah_core} Core</td></tr>
                <tr><td style="color:#666;padding:2px 0;">Panjang Kabel</td><td style="text-align:right;font-weight:600;">${formatLength(seg.panjang_kabel)}</td></tr>
                <tr><td style="color:#666;padding:2px 0;">Target Month (Visit)</td><td style="text-align:right;font-weight:600;">${seg.target_month ?? '-'}</td></tr>
            </table>
        </div>
    `;
}

function renderSegmentsOnMap(fitBounds = false) {
    if (!mainMap || !segmentsLayerGroup) return;

    segmentsLayerGroup.clearLayers();
    polylineMap.clear();

    const bounds = L.latLngBounds([]);

    for (const seg of filteredSegments.value) {
        const coords = seg.coordinates ?? [];
        if (coords.length === 0) continue;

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
            line.bindPopup(buildPopupHtml(seg));
            line.on('click', () => {
                selectedSegmentId.value = seg.id;
            });
            line.addTo(segmentsLayerGroup);
            polylineMap.set(seg.id, line);

            coords.forEach((pt) => bounds.extend(pt));
        } else {
            const marker = L.circleMarker(coords[0], {
                radius: isSelected ? 9 : 6,
                color,
                fillColor: color,
                fillOpacity: 0.9,
            });
            marker.bindPopup(buildPopupHtml(seg));
            marker.on('click', () => {
                selectedSegmentId.value = seg.id;
            });
            marker.addTo(segmentsLayerGroup);
            polylineMap.set(seg.id, marker);
            bounds.extend(coords[0]);
        }
    }

    if (fitBounds && bounds.isValid()) {
        mainMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 15 });
    }
}

function focusSegmentOnMap(seg: FiberOpticSegmentRow) {
    selectedSegmentId.value = seg.id;
    renderSegmentsOnMap(false);

    if (!mainMap) return;
    const layer = polylineMap.get(seg.id);
    if (!layer) return;

    if (layer instanceof L.Polyline) {
        mainMap.fitBounds(layer.getBounds(), { padding: [48, 48], maxZoom: 16 });
        layer.openPopup();
    } else if (layer instanceof L.CircleMarker) {
        mainMap.setView(layer.getLatLng(), 16);
        layer.openPopup();
    }
}

watch(filteredSegments, () => {
    renderSegmentsOnMap(false);
});

onMounted(() => {
    initMainMap();
});

onBeforeUnmount(() => {
    if (mainMap) {
        mainMap.remove();
        mainMap = null;
    }
    if (drawMap) {
        drawMap.remove();
        drawMap = null;
    }
});

// -------------------------------------------------------------
// Form Modal: Tambah / Edit Segmen + Draw Route on Mini Map
// -------------------------------------------------------------
const showFormModal = ref(false);
const editingId = ref<number | null>(null);

const form = useForm({
    no: '' as number | '',
    segmen_id: '',
    nama_segmen: '',
    area_kota: '',
    klasifikasi: 'Backbone' as 'Backbone' | 'Distribusi',
    letak_kabel: 'Udara' as 'Udara' | 'Darat',
    jumlah_core: 24,
    panjang_kabel: 0,
    target_month: '',
    coordinates: [] as CoordPoint[],
    keterangan: '',
});

const drawMapContainer = ref<HTMLElement | null>(null);
let drawMap: L.Map | null = null;
let drawPolyline: L.Polyline | null = null;
let drawMarkersGroup: L.LayerGroup | null = null;

function calculateHaversineMeters(coords: CoordPoint[]): number {
    if (coords.length < 2) return 0;
    const R = 6371000;
    let total = 0;
    for (let i = 0; i < coords.length - 1; i++) {
        const [lat1Deg, lon1Deg] = coords[i];
        const [lat2Deg, lon2Deg] = coords[i + 1];
        const lat1 = (lat1Deg * Math.PI) / 180;
        const lat2 = (lat2Deg * Math.PI) / 180;
        const dLat = ((lat2Deg - lat1Deg) * Math.PI) / 180;
        const dLon = ((lon2Deg - lon1Deg) * Math.PI) / 180;
        const a =
            Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        total += R * c;
    }
    return Math.round(total * 100) / 100;
}

function syncDrawMap() {
    if (!drawMap || !drawMarkersGroup) return;
    drawMarkersGroup.clearLayers();
    if (drawPolyline) {
        drawMap.removeLayer(drawPolyline);
        drawPolyline = null;
    }

    const pts = form.coordinates;
    if (pts.length > 0) {
        drawPolyline = L.polyline(pts, {
            color: form.klasifikasi === 'Backbone' ? '#fb4f00' : '#0ea5e9',
            weight: 4,
            dashArray: form.letak_kabel === 'Darat' ? '8, 6' : undefined,
        }).addTo(drawMap);

        pts.forEach((pt, idx) => {
            L.circleMarker(pt, {
                radius: idx === 0 || idx === pts.length - 1 ? 6 : 4,
                color: '#fff',
                weight: 2,
                fillColor: idx === 0 ? '#10b981' : '#fb4f00',
                fillOpacity: 1,
            }).addTo(drawMarkersGroup!);
        });
    }
}

async function initDrawMap() {
    await nextTick();
    if (!drawMapContainer.value) return;

    if (drawMap) {
        drawMap.remove();
        drawMap = null;
    }

    const initialCenter: CoordPoint =
        form.coordinates.length > 0 ? form.coordinates[0] : [-8.5833, 116.1167];

    drawMap = L.map(drawMapContainer.value, {
        center: initialCenter,
        zoom: form.coordinates.length > 0 ? 14 : 12,
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap',
        maxZoom: 19,
    }).addTo(drawMap);

    drawMarkersGroup = L.layerGroup().addTo(drawMap);

    drawMap.on('click', (e: L.LeafletMouseEvent) => {
        const pt: CoordPoint = [
            Math.round(e.latlng.lat * 1000000) / 1000000,
            Math.round(e.latlng.lng * 1000000) / 1000000,
        ];
        form.coordinates.push(pt);
        form.panjang_kabel = calculateHaversineMeters(form.coordinates);
        syncDrawMap();
    });

    syncDrawMap();
    if (form.coordinates.length >= 2 && drawPolyline) {
        drawMap.fitBounds(drawPolyline.getBounds(), { padding: [24, 24], maxZoom: 15 });
    }
}

function undoLastPoint() {
    if (form.coordinates.length === 0) return;
    form.coordinates.pop();
    form.panjang_kabel = calculateHaversineMeters(form.coordinates);
    syncDrawMap();
}

function clearRoutePoints() {
    form.coordinates = [];
    form.panjang_kabel = 0;
    syncDrawMap();
}

watch([() => form.klasifikasi, () => form.letak_kabel], () => {
    syncDrawMap();
});

function openCreateModal() {
    if (!canManage.value) return;
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.no = props.segments.length + 1;
    form.klasifikasi = 'Backbone';
    form.letak_kabel = 'Udara';
    form.jumlah_core = 24;
    form.panjang_kabel = 0;
    form.coordinates = [];
    showFormModal.value = true;
    initDrawMap();
}

function openEditModal(seg: FiberOpticSegmentRow) {
    if (!canManage.value) return;
    editingId.value = seg.id;
    form.clearErrors();
    form.no = seg.no ?? '';
    form.segmen_id = seg.segmen_id;
    form.nama_segmen = seg.nama_segmen;
    form.area_kota = seg.area_kota ?? '';
    form.klasifikasi = seg.klasifikasi;
    form.letak_kabel = seg.letak_kabel;
    form.jumlah_core = seg.jumlah_core;
    form.panjang_kabel = seg.panjang_kabel;
    form.target_month = seg.target_month ?? '';
    form.coordinates = seg.coordinates ? seg.coordinates.map((pt) => [...pt] as CoordPoint) : [];
    form.keterangan = seg.keterangan ?? '';
    showFormModal.value = true;
    initDrawMap();
}

function closeFormModal() {
    showFormModal.value = false;
    editingId.value = null;
    if (drawMap) {
        drawMap.remove();
        drawMap = null;
    }
}

function submitSegment() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            closeFormModal();
            nextTick(() => renderSegmentsOnMap(true));
        },
    };

    if (editingId.value) {
        form.put(`/infrastruktur-fo/${editingId.value}`, options);
    } else {
        form.post('/infrastruktur-fo', options);
    }
}

function destroySegment(seg: FiberOpticSegmentRow) {
    if (!canManage.value) return;
    if (confirm(`Hapus segmen fiber optik ${seg.segmen_id} (${seg.nama_segmen})?`)) {
        router.delete(`/infrastruktur-fo/${seg.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                nextTick(() => renderSegmentsOnMap(false));
            },
        });
    }
}

// -------------------------------------------------------------
// Modal Impor KMZ / KML
// -------------------------------------------------------------
const showImportModal = ref(false);
const importForm = useForm({
    file: null as File | null,
});

function openImportModal() {
    if (!canManage.value) return;
    importForm.reset();
    importForm.clearErrors();
    showImportModal.value = true;
}

function submitImport() {
    if (!importForm.file) return;
    importForm.post('/infrastruktur-fo/import-kmz', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showImportModal.value = false;
            importForm.reset();
            nextTick(() => renderSegmentsOnMap(true));
        },
    });
}
</script>

<template>
    <Head title="Infrastruktur Fiber Optik" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-2xl font-bold tracking-tight text-foreground">
                        Infrastruktur Fiber Optik
                    </h1>
                    <span class="rounded-full bg-[#fb4f00]/10 px-2.5 py-0.5 text-xs font-semibold text-[#fb4f00]">
                        {{ stats.total_segments }} Segmen
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Pemetaan jalur kabel Fiber Optik (Backbone &amp; Distribusi) serta dukungan Impor / Export KMZ (Google Earth).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    :href="exportKmzUrl"
                    class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3.5 py-2 text-xs font-semibold text-foreground shadow-2xs transition-all hover:bg-muted active:scale-95"
                >
                    <Download class="size-3.5 text-emerald-600" />
                    <span>Export KMZ</span>
                </a>
                <button
                    v-if="canManage"
                    type="button"
                    class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-sky-500/30 bg-sky-500/10 px-3.5 py-2 text-xs font-semibold text-sky-600 shadow-2xs transition-all hover:bg-sky-500/20 active:scale-95 dark:text-sky-400"
                    @click="openImportModal"
                >
                    <Upload class="size-3.5" />
                    <span>Impor KMZ</span>
                </button>
                <button
                    v-if="canManage"
                    type="button"
                    class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-[#fb4f00]/25 transition-all hover:brightness-105 active:scale-95"
                    @click="openCreateModal"
                >
                    <Plus class="size-4" />
                    <span>Tambah Segmen</span>
                </button>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs">
                <p class="text-[11px] font-semibold text-muted-foreground uppercase">Backbone</p>
                <p class="mt-1 text-xl font-bold text-[#fb4f00]">{{ stats.backbone_count }} <span class="text-xs font-medium text-muted-foreground">Segmen</span></p>
            </div>
            <div class="rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs">
                <p class="text-[11px] font-semibold text-muted-foreground uppercase">Distribusi</p>
                <p class="mt-1 text-xl font-bold text-sky-600 dark:text-sky-400">{{ stats.distribusi_count }} <span class="text-xs font-medium text-muted-foreground">Segmen</span></p>
            </div>
            <div class="rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs">
                <p class="text-[11px] font-semibold text-muted-foreground uppercase">Udara / Darat</p>
                <p class="mt-1 text-xl font-bold text-foreground">{{ stats.udara_count }} <span class="text-xs font-normal text-muted-foreground">/</span> {{ stats.darat_count }}</p>
            </div>
            <div class="rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs">
                <p class="text-[11px] font-semibold text-muted-foreground uppercase">Total Panjang Kabel</p>
                <p class="mt-1 text-lg font-bold text-emerald-600 dark:text-emerald-400">{{ formatLength(stats.total_length_meters) }}</p>
            </div>
        </div>

        <!-- Interactive Map Card -->
        <div class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-2.5">
                <div class="flex items-center gap-2">
                    <RouteIcon class="size-4 text-[#fb4f00]" />
                    <span class="text-xs font-bold text-foreground">Peta Jalur Infrastruktur Fiber Optik</span>
                    <span class="text-[11px] text-muted-foreground">({{ filteredSegments.length }} segmen ditampilkan)</span>
                </div>
                <div class="flex items-center gap-2">
                    <div class="inline-flex rounded-lg border border-border bg-muted/40 p-0.5 text-[11px] font-semibold">
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1 transition-all"
                            :class="mapStyle === 'osm' ? 'bg-background text-foreground shadow-2xs' : 'text-muted-foreground'"
                            @click="mapStyle = 'osm'"
                        >
                            Peta Jalan
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1 transition-all"
                            :class="mapStyle === 'satellite' ? 'bg-background text-foreground shadow-2xs' : 'text-muted-foreground'"
                            @click="mapStyle = 'satellite'"
                        >
                            Satelit
                        </button>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-[11px] font-semibold text-foreground hover:bg-muted"
                        @click="renderSegmentsOnMap(true)"
                    >
                        <Layers class="size-3" /> Fit Peta
                    </button>
                </div>
            </div>

            <div class="relative z-0">
                <div ref="mapContainer" class="h-[420px] w-full z-0"></div>
                <!-- Legend -->
                <div class="pointer-events-none absolute bottom-3 left-3 z-[400] flex flex-wrap gap-2 rounded-xl border border-border/80 bg-card/90 px-3 py-2 text-[10px] font-semibold shadow-md backdrop-blur-xs">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="inline-block h-1 w-4 bg-[#fb4f00]"></span> Backbone (Udara)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="inline-block h-1 w-4 border-b-2 border-dashed border-[#fb4f00]"></span> Backbone (Darat)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="inline-block h-1 w-4 bg-[#0ea5e9]"></span> Distribusi (Udara)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="inline-block h-1 w-4 border-b-2 border-dashed border-[#0ea5e9]"></span> Distribusi (Darat)
                    </span>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="flex flex-col gap-3 rounded-2xl border border-border/80 bg-card p-4 shadow-2xs sm:flex-row sm:items-center">
            <div class="relative flex-1">
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <input
                    v-model="search"
                    type="text"
                    placeholder="Cari Segmen ID, Nama / Segmen, Area / Kota, atau Target Month..."
                    class="h-9 w-full rounded-xl border border-border bg-background pr-3 pl-9 text-xs text-foreground outline-hidden focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                />
            </div>
            <select
                v-model="filterKlasifikasi"
                class="h-9 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
            >
                <option value="">Semua Klasifikasi</option>
                <option value="Backbone">Backbone</option>
                <option value="Distribusi">Distribusi</option>
            </select>
            <select
                v-model="filterLetakKabel"
                class="h-9 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
            >
                <option value="">Semua Letak Kabel</option>
                <option value="Udara">Udara</option>
                <option value="Darat">Darat</option>
            </select>
        </div>

        <!-- Data Table -->
        <div class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b bg-muted/40 text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                        <tr>
                            <th class="px-3 py-3">No</th>
                            <th class="px-3 py-3">Segmen ID</th>
                            <th class="px-3 py-3">Nama / Segmen</th>
                            <th class="px-3 py-3">Area / Kota</th>
                            <th class="px-3 py-3">Klasifikasi</th>
                            <th class="px-3 py-3">Letak Kabel</th>
                            <th class="px-3 py-3 text-right">Jumlah Core</th>
                            <th class="px-3 py-3 text-right">Panjang Kabel</th>
                            <th class="px-3 py-3">Target Month (Visit)</th>
                            <th class="px-3 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr
                            v-for="(seg, index) in filteredSegments"
                            :key="seg.id"
                            class="transition-colors hover:bg-muted/30"
                            :class="selectedSegmentId === seg.id ? 'bg-[#fb4f00]/5' : ''"
                        >
                            <td class="px-3 py-2.5 font-mono text-muted-foreground">{{ seg.no ?? index + 1 }}</td>
                            <td class="px-3 py-2.5 font-mono font-bold text-foreground">{{ seg.segmen_id }}</td>
                            <td class="px-3 py-2.5 font-semibold text-foreground">{{ seg.nama_segmen }}</td>
                            <td class="px-3 py-2.5 text-muted-foreground">{{ seg.area_kota ?? '-' }}</td>
                            <td class="px-3 py-2.5">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="seg.klasifikasi === 'Backbone'
                                        ? 'bg-[#fb4f00]/15 text-[#fb4f00]'
                                        : 'bg-sky-500/15 text-sky-600 dark:text-sky-400'"
                                >
                                    {{ seg.klasifikasi }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5">
                                <span
                                    class="inline-flex rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="seg.letak_kabel === 'Udara'
                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300'"
                                >
                                    {{ seg.letak_kabel }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right font-mono font-semibold">{{ seg.jumlah_core }} Core</td>
                            <td class="px-3 py-2.5 text-right font-mono">{{ formatLength(seg.panjang_kabel) }}</td>
                            <td class="px-3 py-2.5">{{ seg.target_month ?? '-' }}</td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    class="mr-1.5 rounded-lg p-1.5 text-sky-600 hover:bg-sky-500/10"
                                    title="Lihat di Peta"
                                    @click="focusSegmentOnMap(seg)"
                                >
                                    <MapPin class="size-3.5" />
                                </button>
                                <button
                                    v-if="canManage"
                                    type="button"
                                    class="mr-1.5 rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                    title="Edit Segmen"
                                    @click="openEditModal(seg)"
                                >
                                    <Pencil class="size-3.5" />
                                </button>
                                <button
                                    v-if="canManage"
                                    type="button"
                                    class="rounded-lg p-1.5 text-rose-500 hover:bg-destructive/10"
                                    title="Hapus Segmen"
                                    @click="destroySegment(seg)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="filteredSegments.length === 0">
                            <td colspan="10" class="px-4 py-8 text-center text-xs text-muted-foreground">
                                Belum ada data infrastruktur fiber optik. Klik <strong>Tambah Segmen</strong> atau <strong>Impor KMZ</strong> untuk memulai.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Segmen + Gambar Rute Peta -->
    <Teleport to="body">
        <div v-if="showFormModal" class="fixed inset-0 z-[9999] flex items-end justify-center sm:items-center">
            <div class="absolute inset-0 bg-black/60 backdrop-blur-xs" @click="closeFormModal"></div>
            <div class="relative z-10 flex max-h-[94vh] w-full flex-col overflow-hidden rounded-t-2xl border bg-card shadow-2xl sm:max-w-4xl sm:rounded-2xl">
                <div class="flex items-center justify-between border-b px-4 py-3">
                    <div class="flex items-center gap-2">
                        <Cable class="size-4 text-[#fb4f00]" />
                        <h2 class="text-sm font-bold text-foreground">
                            {{ editingId ? 'Edit Segmen Fiber Optik' : 'Tambah Segmen Fiber Optik' }}
                        </h2>
                    </div>
                    <button type="button" class="rounded-lg p-1.5 hover:bg-muted" @click="closeFormModal">
                        <X class="size-4" />
                    </button>
                </div>

                <form class="overflow-y-auto p-4 space-y-4" @submit.prevent="submitSegment">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label class="text-xs font-semibold text-foreground">No</label>
                            <input
                                v-model="form.no"
                                type="number"
                                min="1"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Segmen ID *</label>
                            <input
                                v-model="form.segmen_id"
                                type="text"
                                required
                                placeholder="Contoh: FO-MTR-001"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 font-mono text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p v-if="form.errors.segmen_id" class="mt-1 text-[11px] text-destructive">{{ form.errors.segmen_id }}</p>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Area / Kota</label>
                            <input
                                v-model="form.area_kota"
                                type="text"
                                placeholder="Contoh: Mataram"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="text-xs font-semibold text-foreground">Nama / Segmen *</label>
                            <input
                                v-model="form.nama_segmen"
                                type="text"
                                required
                                placeholder="Contoh: Backbone Mataram - Praya"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Target Month (Visit)</label>
                            <input
                                v-model="form.target_month"
                                type="text"
                                placeholder="Contoh: Desember 2026 / Bulanan"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-foreground">Klasifikasi *</label>
                            <select
                                v-model="form.klasifikasi"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            >
                                <option value="Backbone">Backbone</option>
                                <option value="Distribusi">Distribusi</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Letak Kabel *</label>
                            <select
                                v-model="form.letak_kabel"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            >
                                <option value="Udara">Udara</option>
                                <option value="Darat">Darat</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Jumlah Core *</label>
                            <input
                                v-model.number="form.jumlah_core"
                                type="number"
                                min="1"
                                required
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-foreground">Panjang Kabel (Meter)</label>
                            <input
                                v-model.number="form.panjang_kabel"
                                type="number"
                                step="0.01"
                                min="0"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p class="mt-0.5 text-[10px] text-muted-foreground">Otomatis dihitung saat titik jalur diklik di peta.</p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="text-xs font-semibold text-foreground">Keterangan</label>
                            <input
                                v-model="form.keterangan"
                                type="text"
                                placeholder="Catatan tambahan segmen (opsional)"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                    </div>

                    <!-- Mini Map Route Plotter -->
                    <div class="rounded-xl border border-border/80 bg-muted/20 p-3">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-bold text-foreground">Gambar Jalur di Peta ({{ form.coordinates.length }} Titik)</p>
                                <p class="text-[11px] text-muted-foreground">Klik pada peta di bawah untuk menandai jalur kabel fiber optik.</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-[11px] font-semibold hover:bg-muted disabled:opacity-40"
                                    :disabled="form.coordinates.length === 0"
                                    @click="undoLastPoint"
                                >
                                    <RotateCcw class="size-3" /> Undo Titik
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-destructive/30 bg-destructive/10 px-2.5 py-1 text-[11px] font-semibold text-destructive hover:bg-destructive/20 disabled:opacity-40"
                                    :disabled="form.coordinates.length === 0"
                                    @click="clearRoutePoints"
                                >
                                    <Trash2 class="size-3" /> Hapus Jalur
                                </button>
                            </div>
                        </div>
                        <div ref="drawMapContainer" class="relative z-0 h-[260px] w-full rounded-xl border border-border overflow-hidden"></div>
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-border/70 pt-3">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-xs font-semibold hover:bg-muted"
                            @click="closeFormModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-5 py-2 text-xs font-bold text-white shadow-sm hover:brightness-105 disabled:opacity-50"
                        >
                            {{ form.processing ? 'Menyimpan...' : editingId ? 'Simpan Perubahan' : 'Simpan Segmen' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Modal Impor KMZ / KML -->
    <Teleport to="body">
        <div v-if="showImportModal" class="fixed inset-0 z-[9999] flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/60 backdrop-blur-xs" @click="showImportModal = false"></div>
            <div class="relative z-10 w-full max-w-md rounded-2xl border bg-card p-5 shadow-2xl">
                <div class="flex items-center justify-between border-b pb-3">
                    <div class="flex items-center gap-2">
                        <Upload class="size-4 text-sky-600" />
                        <h3 class="text-sm font-bold text-foreground">Impor File KMZ / KML</h3>
                    </div>
                    <button type="button" class="rounded-lg p-1 hover:bg-muted" @click="showImportModal = false">
                        <X class="size-4" />
                    </button>
                </div>

                <form class="mt-4 space-y-4" @submit.prevent="submitImport">
                    <div>
                        <label class="text-xs font-semibold text-foreground">Pilih File (.kmz atau .kml) *</label>
                        <input
                            type="file"
                            accept=".kmz,.kml"
                            required
                            class="mt-1.5 block w-full rounded-xl border border-border bg-background p-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-[#fb4f00]/10 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-[#fb4f00]"
                            @change="importForm.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <p class="mt-1.5 text-[11px] text-muted-foreground">
                            Jalur LineString dan atribut (Segmen ID, Nama, Area, Klasifikasi, Letak Kabel, Core, Panjang, Target Month) akan otomatis diimpor ke peta.
                        </p>
                        <p v-if="importForm.errors.file" class="mt-1 text-xs text-destructive">{{ importForm.errors.file }}</p>
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t pt-3">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-xs font-semibold hover:bg-muted"
                            @click="showImportModal = false"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="importForm.processing || !importForm.file"
                            class="rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white hover:bg-sky-500 disabled:opacity-50"
                        >
                            {{ importForm.processing ? 'Mengimpor...' : 'Mulai Impor KMZ' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
