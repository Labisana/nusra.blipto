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
    target_month: string | null;
    jumlah_tiang: number;
    jumlah_slack: number;
    odc: string | null;
    jb: string | null;
    odp: string | null;
    coordinates: CoordPoint[] | null;
    map_nodes: MapNode[] | null;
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
    total_tiang: number;
    total_slack: number;
};

type OdpCustomer = {
    id: number;
    nama_pelanggan: string;
    cid: string | null;
    status: string;
    odp: string;
};

const props = defineProps<{
    segments: FiberOpticSegmentRow[];
    stats: Stats;
    odpCustomers?: Record<string, OdpCustomer[]>;
    customerOdpOptions?: string[];
    filters: {
        q?: string;
        klasifikasi?: string;
        letak_kabel?: string;
    };
}>();

function escapeHtml(value: string | null | undefined): string {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getCustomersForOdp(odpName: string | null | undefined): OdpCustomer[] {
    const key = String(odpName ?? '').trim().toUpperCase();
    if (!key || !props.odpCustomers) return [];
    return props.odpCustomers[key] ?? [];
}

const { canManage } = useRole();

const search = ref(props.filters?.q ?? '');
const filterKlasifikasi = ref(props.filters?.klasifikasi ?? '');
const filterLetakKabel = ref(props.filters?.letak_kabel ?? '');
const mapStyle = ref<'osm' | 'satellite'>('osm');
const showInfraNodes = ref(true);
const selectedSegmentId = ref<number | null>(null);

const NODE_STYLE: Record<MapNodeType, { short: string; bg: string; border: string }> = {
    Tiang: { short: 'T', bg: '#475569', border: '#1e293b' },
    Slack: { short: 'S', bg: '#7c3aed', border: '#5b21b6' },
    ODC: { short: 'ODC', bg: '#059669', border: '#065f46' },
    JB: { short: 'JB', bg: '#d97706', border: '#92400e' },
    ODP: { short: 'ODP', bg: '#0284c7', border: '#075985' },
};

function createNodeDivIcon(type: MapNodeType): L.DivIcon {
    const st = NODE_STYLE[type] ?? NODE_STYLE.Tiang;
    const isWide = st.short.length > 1;
    return L.divIcon({
        className: 'fo-node-marker',
        html: `<div style="display:inline-flex;align-items:center;justify-content:center;height:22px;min-width:${isWide ? '30px' : '22px'};padding:0 5px;border-radius:999px;background:${st.bg};border:2px solid #ffffff;box-shadow:0 2px 5px rgba(0,0,0,0.35);color:#ffffff;font-size:10px;font-weight:800;font-family:sans-serif;line-height:1;">${st.short}</div>`,
        iconSize: [isWide ? 32 : 22, 22],
        iconAnchor: [isWide ? 16 : 11, 11],
    });
}

function createStackedNodeDivIcon(items: { type: MapNodeType }[]): L.DivIcon {
    const first = items[0]?.type ?? 'ODP';
    const st = NODE_STYLE[first] ?? NODE_STYLE.Tiang;
    return L.divIcon({
        className: 'fo-node-cluster-marker',
        html: `<div style="display:inline-flex;align-items:center;justify-content:center;height:22px;min-width:30px;padding:0 5px;border-radius:999px;background:${st.bg};border:2px solid #ffffff;box-shadow:0 2px 5px rgba(0,0,0,0.35);color:#ffffff;font-size:10px;font-weight:800;font-family:sans-serif;line-height:1;white-space:nowrap;">${escapeHtml(st.short)}·${items.length}</div>`,
        iconSize: [32, 22],
        iconAnchor: [16, 11],
    });
}

function groupCoLocatedNodes<T extends { lat: number; lng: number }>(items: T[], threshold = 0.00008): T[][] {
    const groups: T[][] = [];
    for (const item of items) {
        const match = groups.find((g) => {
            const refPt = g[0];
            return Math.abs(refPt.lat - item.lat) <= threshold && Math.abs(refPt.lng - item.lng) <= threshold;
        });
        if (match) {
            match.push(item);
        } else {
            groups.push([item]);
        }
    }
    return groups;
}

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

const mapInfraSummary = computed(() => {
    let tiang = 0;
    let slack = 0;
    let odc = 0;
    let jb = 0;
    let odp = 0;

    for (const seg of filteredSegments.value) {
        const nodes = seg.map_nodes ?? [];
        const nTiang = nodes.filter((n) => n.type === 'Tiang').length;
        const nSlack = nodes.filter((n) => n.type === 'Slack').length;
        const nOdc = nodes.filter((n) => n.type === 'ODC').length;
        const nJb = nodes.filter((n) => n.type === 'JB').length;
        const nOdp = nodes.filter((n) => n.type === 'ODP').length;

        tiang += Math.max(seg.jumlah_tiang || 0, nTiang);
        slack += Math.max(seg.jumlah_slack || 0, nSlack);
        odc += nOdc > 0 ? nOdc : seg.odc ? 1 : 0;
        jb += nJb > 0 ? nJb : seg.jb ? 1 : 0;
        odp += nOdp > 0 ? nOdp : seg.odp ? 1 : 0;
    }

    return { tiang, slack, odc, jb, odp };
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
let nodesLayerGroup: L.LayerGroup | null = null;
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
    nodesLayerGroup = L.layerGroup().addTo(mainMap);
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
                <tr><td style="color:#666;padding:2px 0;">Jumlah Tiang</td><td style="text-align:right;font-weight:600;">${seg.jumlah_tiang ?? 0}</td></tr>
                <tr><td style="color:#666;padding:2px 0;">Jumlah Slack</td><td style="text-align:right;font-weight:600;">${seg.jumlah_slack ?? 0}</td></tr>
                <tr><td style="color:#666;padding:2px 0;">ODC / JB / ODP</td><td style="text-align:right;font-weight:600;">${seg.odc ?? '-'} / ${seg.jb ?? '-'} / ${seg.odp ?? '-'}</td></tr>
            </table>
        </div>
    `;
}

function renderSegmentsOnMap(fitBounds = false) {
    if (!mainMap || !segmentsLayerGroup) return;

    segmentsLayerGroup.clearLayers();
    nodesLayerGroup?.clearLayers();
    polylineMap.clear();

    const bounds = L.latLngBounds([]);

    const allNodeEntries: { node: MapNode; seg: FiberOpticSegmentRow; lat: number; lng: number }[] = [];

    for (const seg of filteredSegments.value) {
        const coords = seg.coordinates ?? [];
        const nodes = seg.map_nodes ?? [];

        if (coords.length > 0) {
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

        if (showInfraNodes.value) {
            for (const node of nodes) {
                allNodeEntries.push({ node, seg, lat: node.lat, lng: node.lng });
            }
        }
    }

    // Render titik peletakan Tiang, Slack, ODC, JB, ODP (kelompokkan jika di titik yang sama)
    if (showInfraNodes.value && nodesLayerGroup) {
        const buildMainNodeDetailEl = (
            entry: { node: MapNode; seg: FiberOpticSegmentRow },
            onBack?: () => void,
        ): HTMLElement => {
            const { node, seg } = entry;
            const st = NODE_STYLE[node.type] ?? NODE_STYLE.Tiang;
            const displayName = node.name || node.type;

            let customerHtml = '';
            if (node.type === 'ODP') {
                const linkedCustomers = getCustomersForOdp(node.name);
                if (linkedCustomers.length > 0) {
                    const listItems = linkedCustomers
                        .map(
                            (c) => `
                                <li style="margin:3px 0;padding:3px 6px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;display:flex;justify-content:space-between;align-items:center;gap:6px;">
                                    <a href="/pelanggan?q=${encodeURIComponent(c.nama_pelanggan)}" style="color:#0284c7;font-weight:700;text-decoration:none;">${escapeHtml(c.nama_pelanggan)}</a>
                                    <span style="font-size:10px;color:#64748b;">${escapeHtml(c.cid || c.status)}</span>
                                </li>
                            `,
                        )
                        .join('');
                    customerHtml = `
                        <div style="margin-top:8px;padding-top:6px;border-top:1px solid #e2e8f0;">
                            <div style="font-size:11px;font-weight:700;color:#0f172a;margin-bottom:4px;">Pelanggan Terhubung (${linkedCustomers.length}):</div>
                            <ul style="list-style:none;padding:0;margin:0;max-height:130px;overflow-y:auto;">${listItems}</ul>
                        </div>
                    `;
                } else {
                    customerHtml = `
                        <div style="margin-top:8px;padding-top:6px;border-top:1px solid #e2e8f0;font-size:11px;color:#64748b;">
                            Belum ada pelanggan terhubung dengan nama ODP <strong>${escapeHtml(displayName)}</strong>.
                        </div>
                    `;
                }
            }

            const wrapper = document.createElement('div');
            wrapper.style.cssText = 'min-width:215px;font-family:sans-serif;font-size:12px;line-height:1.45;';

            if (onBack) {
                const backBtn = document.createElement('button');
                backBtn.type = 'button';
                backBtn.textContent = '← Kembali ke Daftar Titik';
                backBtn.style.cssText = 'display:inline-flex;align-items:center;gap:4px;margin-bottom:6px;padding:2px 7px;border-radius:6px;border:1px solid #cbd5e1;background:#f1f5f9;color:#0f172a;font-size:10px;font-weight:700;cursor:pointer;';
                backBtn.onclick = onBack;
                wrapper.appendChild(backBtn);
            }

            const body = document.createElement('div');
            body.innerHTML = `
                <div style="display:flex;align-items:center;gap:6px;margin-bottom:4px;">
                    <span style="background:${st.bg};color:#fff;padding:1px 7px;border-radius:999px;font-size:10px;font-weight:700;">${escapeHtml(node.type)}</span>
                    <strong>${escapeHtml(displayName)}</strong>
                </div>
                <div style="font-size:11px;color:#555;">Segmen: <strong>${escapeHtml(seg.segmen_id)}</strong></div>
                <div style="font-size:11px;color:#555;">${escapeHtml(seg.nama_segmen)}</div>
                <div style="font-size:10px;color:#888;margin-top:4px;font-family:monospace;">${node.lat.toFixed(6)}, ${node.lng.toFixed(6)}</div>
                ${customerHtml}
            `;
            wrapper.appendChild(body);
            return wrapper;
        };

        const groups = groupCoLocatedNodes(allNodeEntries);
        for (const group of groups) {
            const anchor = group[0];
            if (group.length === 1) {
                const marker = L.marker([anchor.lat, anchor.lng], {
                    icon: createNodeDivIcon(anchor.node.type),
                });
                const displayName = anchor.node.name || anchor.node.type;
                marker.bindTooltip(`${anchor.node.type}: ${displayName}`, {
                    direction: 'top',
                    offset: [0, -10],
                });
                marker.bindPopup(() => buildMainNodeDetailEl(anchor));
                marker.addTo(nodesLayerGroup);
                bounds.extend([anchor.lat, anchor.lng]);
            } else {
                const marker = L.marker([anchor.lat, anchor.lng], {
                    icon: createStackedNodeDivIcon(group.map((g) => g.node)),
                });
                marker.bindTooltip(`${group.length} Item di titik ini (Klik untuk pilih)`, {
                    direction: 'top',
                    offset: [0, -10],
                });

                const renderPicker = () => {
                    const container = document.createElement('div');
                    container.style.cssText = 'min-width:225px;font-family:sans-serif;font-size:12px;';

                    const header = document.createElement('div');
                    header.style.cssText = 'font-weight:700;font-size:11px;color:#0f172a;margin-bottom:6px;padding-bottom:4px;border-bottom:1px solid #e2e8f0;';
                    header.textContent = `Pilih Item di Titik Ini (${group.length})`;
                    container.appendChild(header);

                    const list = document.createElement('div');
                    list.style.cssText = 'display:flex;flex-direction:column;gap:4px;max-height:190px;overflow-y:auto;';

                    group.forEach((entry) => {
                        const st = NODE_STYLE[entry.node.type] ?? NODE_STYLE.Tiang;
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;text-align:left;padding:5px 7px;border-radius:8px;border:1px solid #e2e8f0;background:#f8fafc;cursor:pointer;';
                        btn.innerHTML = `
                            <span style="display:flex;align-items:center;gap:6px;min-width:0;">
                                <span style="background:${st.bg};color:#fff;padding:1px 6px;border-radius:999px;font-size:10px;font-weight:700;flex-shrink:0;">${escapeHtml(entry.node.type)}</span>
                                <span style="font-weight:600;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(entry.node.name || entry.node.type)}</span>
                            </span>
                            <span style="font-size:10px;color:#64748b;flex-shrink:0;">&rarr;</span>
                        `;
                        btn.onclick = (ev) => {
                            ev.stopPropagation();
                            marker.setPopupContent(buildMainNodeDetailEl(entry, () => {
                                marker.setPopupContent(renderPicker());
                            }));
                        };
                        list.appendChild(btn);
                    });

                    container.appendChild(list);
                    return container;
                };

                marker.bindPopup(() => renderPicker());
                marker.on('popupclose', () => {
                    marker.setPopupContent(renderPicker());
                });
                marker.addTo(nodesLayerGroup);
                bounds.extend([anchor.lat, anchor.lng]);
            }
        }
    }

    if (fitBounds && bounds.isValid()) {
        mainMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 15 });
    }
}

const mapCardRef = ref<HTMLElement | null>(null);
const unmappedNotice = ref<string | null>(null);

function focusSegmentOnMap(seg: FiberOpticSegmentRow) {
    selectedSegmentId.value = seg.id;
    unmappedNotice.value = null;
    renderSegmentsOnMap(false);

    mapCardRef.value?.scrollIntoView({ behavior: 'smooth', block: 'center' });

    if (!mainMap) return;
    const layer = polylineMap.get(seg.id);
    if (layer) {
        if (layer instanceof L.Polyline) {
            mainMap.fitBounds(layer.getBounds(), { padding: [48, 48], maxZoom: 16 });
            layer.openPopup();
        } else if (layer instanceof L.CircleMarker) {
            mainMap.setView(layer.getLatLng(), 16);
            layer.openPopup();
        }
        return;
    }

    const nodes = seg.map_nodes ?? [];
    if (nodes.length > 0) {
        const bounds = L.latLngBounds(nodes.map((n) => [n.lat, n.lng] as CoordPoint));
        mainMap.fitBounds(bounds, { padding: [48, 48], maxZoom: 16 });
        return;
    }

    unmappedNotice.value = `Segmen ${seg.segmen_id} (${seg.nama_segmen}) belum memiliki titik koordinat di peta.`;
}

watch([filteredSegments, showInfraNodes], () => {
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
    jumlah_tiang: 0,
    jumlah_slack: 0,
    odc: '',
    jb: '',
    odp: '',
    coordinates: [] as CoordPoint[],
    map_nodes: [] as MapNode[],
    keterangan: '',
});

const drawMode = ref<'route' | 'move' | MapNodeType>('route');
const nodeLabelInput = ref('');

function createRouteVertexIcon(idx: number, total: number): L.DivIcon {
    const isEnd = idx === 0 || idx === total - 1;
    const size = isEnd ? 14 : 10;
    const bg = idx === 0 ? '#10b981' : '#fb4f00';
    return L.divIcon({
        className: 'fo-route-vertex',
        html: `<div style="width:${size}px;height:${size}px;border-radius:999px;background:${bg};border:2px solid #ffffff;box-shadow:0 1px 4px rgba(0,0,0,0.45);cursor:grab;"></div>`,
        iconSize: [size, size],
        iconAnchor: [size / 2, size / 2],
    });
}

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
            const vm = L.marker(pt, {
                draggable: true,
                icon: createRouteVertexIcon(idx, pts.length),
            });
            vm.bindTooltip(`Titik Kabel #${idx + 1} (Seret untuk pindah)`);

            vm.on('drag', () => {
                const ll = vm.getLatLng();
                form.coordinates[idx] = [ll.lat, ll.lng];
                drawPolyline?.setLatLngs(form.coordinates);
            });

            vm.on('dragend', () => {
                const ll = vm.getLatLng();
                form.coordinates[idx] = [
                    Math.round(ll.lat * 1000000) / 1000000,
                    Math.round(ll.lng * 1000000) / 1000000,
                ];
                form.panjang_kabel = calculateHaversineMeters(form.coordinates);
                drawPolyline?.setLatLngs(form.coordinates);
            });

            const vPopup = document.createElement('div');
            vPopup.style.cssText = 'font-family:sans-serif;font-size:12px;min-width:140px;';
            vPopup.innerHTML = `<div style="font-weight:700;margin-bottom:6px;">Titik Kabel #${idx + 1}</div>`;
            const vDelBtn = document.createElement('button');
            vDelBtn.type = 'button';
            vDelBtn.textContent = 'Hapus Titik Ini';
            vDelBtn.style.cssText = 'background:#ef4444;color:#fff;border:none;border-radius:6px;padding:4px 8px;font-size:11px;font-weight:700;cursor:pointer;width:100%;';
            vDelBtn.onclick = () => {
                form.coordinates.splice(idx, 1);
                form.panjang_kabel = calculateHaversineMeters(form.coordinates);
                syncDrawMap();
            };
            vPopup.appendChild(vDelBtn);
            vm.bindPopup(vPopup);
            vm.addTo(drawMarkersGroup!);
        });
    }

    const indexedNodes = form.map_nodes.map((node, nIdx) => ({
        node,
        nIdx,
        lat: node.lat,
        lng: node.lng,
    }));

    const buildDrawSinglePopup = (node: MapNode, nIdx: number, onBack?: () => void) => {
        const popupEl = document.createElement('div');
        popupEl.style.cssText = 'font-family:sans-serif;font-size:12px;min-width:165px;';

        if (onBack) {
            const backBtn = document.createElement('button');
            backBtn.type = 'button';
            backBtn.textContent = '← Kembali ke Daftar';
            backBtn.style.cssText = 'margin-bottom:6px;padding:2px 7px;border-radius:6px;border:1px solid #cbd5e1;background:#f1f5f9;color:#0f172a;font-size:10px;font-weight:700;cursor:pointer;';
            backBtn.onclick = onBack;
            popupEl.appendChild(backBtn);
        }

        const info = document.createElement('div');
        info.innerHTML = `
            <div style="font-weight:700;margin-bottom:4px;">${escapeHtml(node.type)}: ${escapeHtml(node.name || node.type)}</div>
            <div style="font-size:10px;color:#64748b;margin-bottom:6px;font-family:monospace;">${node.lat.toFixed(6)}, ${node.lng.toFixed(6)}</div>
        `;
        popupEl.appendChild(info);

        if (onBack) {
            const splitBtn = document.createElement('button');
            splitBtn.type = 'button';
            splitBtn.textContent = 'Pisahkan agar Bisa Digeser';
            splitBtn.style.cssText = 'background:#0284c7;color:#fff;border:none;border-radius:6px;padding:4px 8px;font-size:11px;font-weight:700;cursor:pointer;width:100%;margin-bottom:4px;';
            splitBtn.onclick = () => {
                form.map_nodes[nIdx].lat = Math.round((node.lat + 0.00012) * 1000000) / 1000000;
                form.map_nodes[nIdx].lng = Math.round((node.lng + 0.00012) * 1000000) / 1000000;
                syncDrawMap();
            };
            popupEl.appendChild(splitBtn);
        }

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.textContent = 'Hapus Titik Ini';
        delBtn.style.cssText = 'background:#ef4444;color:#fff;border:none;border-radius:6px;padding:4px 8px;font-size:11px;font-weight:700;cursor:pointer;width:100%;';
        delBtn.onclick = () => {
            removeNodeAt(nIdx);
        };
        popupEl.appendChild(delBtn);
        return popupEl;
    };

    const drawGroups = groupCoLocatedNodes(indexedNodes);
    for (const group of drawGroups) {
        const anchor = group[0];
        if (group.length === 1) {
            const { node, nIdx } = anchor;
            const m = L.marker([node.lat, node.lng], {
                draggable: true,
                icon: createNodeDivIcon(node.type),
            });
            m.bindTooltip(`${node.type}: ${node.name || node.type} (Seret untuk pindah)`);
            m.bindPopup(() => buildDrawSinglePopup(form.map_nodes[nIdx] ?? node, nIdx));

            m.on('dragend', () => {
                const ll = m.getLatLng();
                const newLat = Math.round(ll.lat * 1000000) / 1000000;
                const newLng = Math.round(ll.lng * 1000000) / 1000000;
                form.map_nodes[nIdx].lat = newLat;
                form.map_nodes[nIdx].lng = newLng;
            });

            m.addTo(drawMarkersGroup!);
        } else {
            const m = L.marker([anchor.lat, anchor.lng], {
                draggable: true,
                icon: createStackedNodeDivIcon(group.map((g) => g.node)),
            });
            m.bindTooltip(`${group.length} Item di titik ini (Klik untuk pilih / Seret semua)`);

            const renderDrawPicker = () => {
                const container = document.createElement('div');
                container.style.cssText = 'min-width:210px;font-family:sans-serif;font-size:12px;';
                const header = document.createElement('div');
                header.style.cssText = 'font-weight:700;font-size:11px;color:#0f172a;margin-bottom:6px;padding-bottom:4px;border-bottom:1px solid #e2e8f0;';
                header.textContent = `Pilih Item di Titik Ini (${group.length})`;
                container.appendChild(header);

                const list = document.createElement('div');
                list.style.cssText = 'display:flex;flex-direction:column;gap:4px;max-height:175px;overflow-y:auto;';

                group.forEach(({ node, nIdx }) => {
                    const st = NODE_STYLE[node.type] ?? NODE_STYLE.Tiang;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;text-align:left;padding:5px 7px;border-radius:8px;border:1px solid #e2e8f0;background:#f8fafc;cursor:pointer;';
                    btn.innerHTML = `
                        <span style="display:flex;align-items:center;gap:6px;min-width:0;">
                            <span style="background:${st.bg};color:#fff;padding:1px 6px;border-radius:999px;font-size:10px;font-weight:700;flex-shrink:0;">${escapeHtml(node.type)}</span>
                            <span style="font-weight:600;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHtml(node.name || node.type)}</span>
                        </span>
                        <span style="font-size:10px;color:#64748b;flex-shrink:0;">&rarr;</span>
                    `;
                    btn.onclick = (ev) => {
                        ev.stopPropagation();
                        m.setPopupContent(buildDrawSinglePopup(node, nIdx, () => {
                            m.setPopupContent(renderDrawPicker());
                        }));
                    };
                    list.appendChild(btn);
                });

                container.appendChild(list);
                return container;
            };

            m.bindPopup(() => renderDrawPicker());
            m.on('popupclose', () => {
                m.setPopupContent(renderDrawPicker());
            });

            m.on('dragend', () => {
                const ll = m.getLatLng();
                const newLat = Math.round(ll.lat * 1000000) / 1000000;
                const newLng = Math.round(ll.lng * 1000000) / 1000000;
                group.forEach(({ nIdx }) => {
                    form.map_nodes[nIdx].lat = newLat;
                    form.map_nodes[nIdx].lng = newLng;
                });
            });

            m.addTo(drawMarkersGroup!);
        }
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
        form.coordinates.length > 0
            ? form.coordinates[0]
            : form.map_nodes.length > 0
              ? [form.map_nodes[0].lat, form.map_nodes[0].lng]
              : [-8.5833, 116.1167];

    drawMap = L.map(drawMapContainer.value, {
        center: initialCenter,
        zoom: form.coordinates.length > 0 || form.map_nodes.length > 0 ? 14 : 12,
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap',
        maxZoom: 19,
    }).addTo(drawMap);

    drawMarkersGroup = L.layerGroup().addTo(drawMap);

    drawMap.on('click', (e: L.LeafletMouseEvent) => {
        if (drawMode.value === 'move') {
            return;
        }

        const lat = Math.round(e.latlng.lat * 1000000) / 1000000;
        const lng = Math.round(e.latlng.lng * 1000000) / 1000000;

        if (drawMode.value === 'route') {
            form.coordinates.push([lat, lng]);
            form.panjang_kabel = calculateHaversineMeters(form.coordinates);
        } else {
            const type = drawMode.value;
            const sameTypeCount = form.map_nodes.filter((n) => n.type === type).length + 1;
            const label = nodeLabelInput.value.trim() || `${type}-${String(sameTypeCount).padStart(2, '0')}`;
            form.map_nodes.push({ type, name: label, lat, lng });
            syncFormFieldsFromNodes();
            nodeLabelInput.value = '';
        }

        syncDrawMap();
    });

    syncDrawMap();
    if (form.coordinates.length >= 2 && drawPolyline) {
        drawMap.fitBounds(drawPolyline.getBounds(), { padding: [24, 24], maxZoom: 15 });
    }
}

const formNodeCounts = computed(() => {
    const nodes = form.map_nodes;
    const countTextOrNodes = (type: MapNodeType, textVal: string) => {
        const mapCount = nodes.filter((n) => n.type === type).length;
        if (mapCount > 0) return mapCount;
        return textVal.split(',').map((s) => s.trim()).filter(Boolean).length;
    };

    return {
        tiang: nodes.filter((n) => n.type === 'Tiang').length || form.jumlah_tiang || 0,
        slack: nodes.filter((n) => n.type === 'Slack').length || form.jumlah_slack || 0,
        odc: countTextOrNodes('ODC', form.odc),
        jb: countTextOrNodes('JB', form.jb),
        odp: countTextOrNodes('ODP', form.odp),
    };
});

function segNodeCount(seg: FiberOpticSegmentRow, type: MapNodeType, textVal: string | null): number {
    const mapCount = (seg.map_nodes ?? []).filter((n) => n.type === type).length;
    if (mapCount > 0) return mapCount;
    if (!textVal) return 0;
    return textVal.split(',').map((s) => s.trim()).filter(Boolean).length;
}

function syncFormFieldsFromNodes() {
    const nodes = form.map_nodes;
    form.jumlah_tiang = nodes.filter((n) => n.type === 'Tiang').length;
    form.jumlah_slack = nodes.filter((n) => n.type === 'Slack').length;
    form.odc = nodes.filter((n) => n.type === 'ODC').map((n) => n.name.trim()).filter(Boolean).join(', ');
    form.jb = nodes.filter((n) => n.type === 'JB').map((n) => n.name.trim()).filter(Boolean).join(', ');
    form.odp = nodes.filter((n) => n.type === 'ODP').map((n) => n.name.trim()).filter(Boolean).join(', ');
}

function removeNodeAt(index: number) {
    form.map_nodes.splice(index, 1);
    syncFormFieldsFromNodes();
    syncDrawMap();
}

function clearAllNodes() {
    if (form.map_nodes.length === 0) return;
    form.map_nodes = [];
    syncFormFieldsFromNodes();
    syncDrawMap();
}

function onNodeEdited() {
    syncFormFieldsFromNodes();
    syncDrawMap();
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
    form.jumlah_tiang = 0;
    form.jumlah_slack = 0;
    form.odc = '';
    form.jb = '';
    form.odp = '';
    form.coordinates = [];
    form.map_nodes = [];
    drawMode.value = 'route';
    nodeLabelInput.value = '';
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
    form.jumlah_tiang = seg.jumlah_tiang ?? 0;
    form.jumlah_slack = seg.jumlah_slack ?? 0;
    form.odc = seg.odc ?? '';
    form.jb = seg.jb ?? '';
    form.odp = seg.odp ?? '';
    form.coordinates = seg.coordinates ? seg.coordinates.map((pt) => [...pt] as CoordPoint) : [];
    form.map_nodes = seg.map_nodes ? seg.map_nodes.map((n) => ({ ...n })) : [];
    form.keterangan = seg.keterangan ?? '';
    drawMode.value = 'route';
    nodeLabelInput.value = '';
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

// -------------------------------------------------------------
// Input Item Infrastruktur dengan Koordinat (Dalam Form & Standalone)
// -------------------------------------------------------------
function parseLatLngString(raw: string): { lat: number; lng: number } | null {
    const cleaned = raw.trim().replace(/[()]/g, '');
    if (!cleaned) return null;
    const parts = cleaned.split(/[\s,;]+/).filter(Boolean);
    if (parts.length < 2) return null;
    const lat = Number(parts[0]);
    const lng = Number(parts[1]);
    if (Number.isNaN(lat) || Number.isNaN(lng)) return null;
    if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return null;
    return {
        lat: Math.round(lat * 1000000) / 1000000,
        lng: Math.round(lng * 1000000) / 1000000,
    };
}

// A. Input koordinat di dalam modal Tambah / Edit Segmen
const manualNodeType = ref<MapNodeType>('ODP');
const manualNodeName = ref('');
const manualNodeCoord = ref('');
const manualNodeError = ref<string | null>(null);

function addManualNodeByCoord() {
    manualNodeError.value = null;
    const parsed = parseLatLngString(manualNodeCoord.value);
    if (!parsed) {
        manualNodeError.value = 'Format koordinat tidak valid. Gunakan format: -8.583300, 116.116700';
        return;
    }

    const type = manualNodeType.value;
    const sameTypeCount = form.map_nodes.filter((n) => n.type === type).length + 1;
    const label = manualNodeName.value.trim() || `${type}-${String(sameTypeCount).padStart(2, '0')}`;

    form.map_nodes.push({
        type,
        name: label,
        lat: parsed.lat,
        lng: parsed.lng,
    });
    syncFormFieldsFromNodes();
    syncDrawMap();
    drawMap?.setView([parsed.lat, parsed.lng], 16);

    manualNodeName.value = '';
    manualNodeCoord.value = '';
}

// B. Modal Standalone: Input Item Infrastruktur dengan Koordinat
const showCoordNodeModal = ref(false);
const coordStringInput = ref('');
const coordParseError = ref<string | null>(null);
const coordNodeForm = useForm({
    segment_id: '' as number | '',
    type: 'ODP' as MapNodeType,
    name: '',
    lat: '' as number | '',
    lng: '' as number | '',
});

function openCoordNodeModal() {
    if (!canManage.value) return;
    coordNodeForm.reset();
    coordNodeForm.clearErrors();
    coordNodeForm.segment_id = props.segments[0]?.id ?? '';
    coordNodeForm.type = 'ODP';
    coordStringInput.value = '';
    coordParseError.value = null;
    showCoordNodeModal.value = true;
}

function onCoordStringInput() {
    coordParseError.value = null;
    const parsed = parseLatLngString(coordStringInput.value);
    if (parsed) {
        coordNodeForm.lat = parsed.lat;
        coordNodeForm.lng = parsed.lng;
    }
}

function submitCoordNode() {
    coordParseError.value = null;
    if (!coordNodeForm.segment_id) return;

    if (coordStringInput.value.trim() && (coordNodeForm.lat === '' || coordNodeForm.lng === '')) {
        const parsed = parseLatLngString(coordStringInput.value);
        if (!parsed) {
            coordParseError.value = 'Format koordinat tidak valid. Contoh: -8.583300, 116.116700';
            return;
        }
        coordNodeForm.lat = parsed.lat;
        coordNodeForm.lng = parsed.lng;
    }

    const latNum = Number(coordNodeForm.lat);
    const lngNum = Number(coordNodeForm.lng);
    if (
        coordNodeForm.lat === '' ||
        coordNodeForm.lng === '' ||
        Number.isNaN(latNum) ||
        Number.isNaN(lngNum) ||
        latNum < -90 ||
        latNum > 90 ||
        lngNum < -180 ||
        lngNum > 180
    ) {
        coordParseError.value = 'Latitude (-90 s/d 90) dan Longitude (-180 s/d 180) wajib diisi dengan benar.';
        return;
    }

    coordNodeForm.post(`/infrastruktur-fo/${coordNodeForm.segment_id}/nodes`, {
        preserveScroll: true,
        onSuccess: () => {
            showCoordNodeModal.value = false;
            nextTick(() => {
                renderSegmentsOnMap(false);
                mainMap?.setView([latNum, lngNum], 16);
                mapCardRef.value?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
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
                    class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3.5 py-2 text-xs font-semibold text-emerald-700 shadow-2xs transition-all hover:bg-emerald-500/20 active:scale-95 dark:text-emerald-300"
                    @click="openCoordNodeModal"
                >
                    <MapPin class="size-3.5" />
                    <span>Input Item (Koordinat)</span>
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
        <div ref="mapCardRef" class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <RouteIcon class="size-4 text-[#fb4f00]" />
                    <span class="text-xs font-bold text-foreground">Peta Jalur Infrastruktur Fiber Optik</span>
                    <span class="text-[11px] text-muted-foreground">({{ filteredSegments.length }} segmen)</span>
                    <div class="flex flex-wrap items-center gap-1.5 ml-1">
                        <span class="rounded-full bg-slate-500/15 px-2 py-0.5 text-[10px] font-bold text-slate-700 dark:text-slate-300">Tiang: {{ mapInfraSummary.tiang }}</span>
                        <span class="rounded-full bg-violet-500/15 px-2 py-0.5 text-[10px] font-bold text-violet-700 dark:text-violet-300">Slack: {{ mapInfraSummary.slack }}</span>
                        <span class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300">ODC: {{ mapInfraSummary.odc }}</span>
                        <span class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300">JB: {{ mapInfraSummary.jb }}</span>
                        <span class="rounded-full bg-sky-500/15 px-2 py-0.5 text-[10px] font-bold text-sky-700 dark:text-sky-300">ODP: {{ mapInfraSummary.odp }}</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-all"
                        :class="showInfraNodes ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'border-border bg-background text-muted-foreground'"
                        @click="showInfraNodes = !showInfraNodes"
                    >
                        <MapPin class="size-3" /> Titik Infra ({{ showInfraNodes ? 'Tampil' : 'Sembunyi' }})
                    </button>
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
                <div ref="mapContainer" class="h-[520px] md:h-[600px] w-full z-0"></div>
                <div
                    v-if="unmappedNotice"
                    class="absolute top-3 left-1/2 -translate-x-1/2 z-[400] flex items-center gap-2 rounded-xl border border-amber-500/40 bg-amber-500/95 px-3.5 py-2 text-xs font-semibold text-white shadow-lg backdrop-blur-xs"
                >
                    <span>{{ unmappedNotice }}</span>
                    <button type="button" class="rounded p-0.5 hover:bg-white/20" @click="unmappedNotice = null">
                        <X class="size-3.5" />
                    </button>
                </div>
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
                    <span class="inline-flex items-center gap-1 text-slate-600 dark:text-slate-300">
                        <span class="inline-flex size-4 items-center justify-center rounded-full bg-[#475569] text-[8px] font-bold text-white">T</span> Tiang
                    </span>
                    <span class="inline-flex items-center gap-1 text-violet-600 dark:text-violet-300">
                        <span class="inline-flex size-4 items-center justify-center rounded-full bg-[#7c3aed] text-[8px] font-bold text-white">S</span> Slack
                    </span>
                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300">
                        <span class="inline-flex h-4 px-1 items-center justify-center rounded-full bg-[#059669] text-[8px] font-bold text-white">ODC</span>
                    </span>
                    <span class="inline-flex items-center gap-1 text-amber-700 dark:text-amber-300">
                        <span class="inline-flex h-4 px-1 items-center justify-center rounded-full bg-[#d97706] text-[8px] font-bold text-white">JB</span>
                    </span>
                    <span class="inline-flex items-center gap-1 text-sky-700 dark:text-sky-300">
                        <span class="inline-flex h-4 px-1 items-center justify-center rounded-full bg-[#0284c7] text-[8px] font-bold text-white">ODP</span>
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
                            <th class="px-3 py-3 text-right">Tiang</th>
                            <th class="px-3 py-3 text-right">Slack</th>
                            <th class="px-3 py-3">ODC</th>
                            <th class="px-3 py-3">JB</th>
                            <th class="px-3 py-3">ODP</th>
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
                            <td class="px-3 py-2.5 font-mono font-bold text-foreground">
                                <button
                                    type="button"
                                    class="text-left hover:text-[#fb4f00] hover:underline cursor-pointer"
                                    title="Arahkan ke peta"
                                    @click="focusSegmentOnMap(seg)"
                                >
                                    {{ seg.segmen_id }}
                                </button>
                            </td>
                            <td class="px-3 py-2.5 font-semibold text-foreground">
                                <button
                                    type="button"
                                    class="text-left hover:text-[#fb4f00] hover:underline cursor-pointer"
                                    title="Arahkan ke peta"
                                    @click="focusSegmentOnMap(seg)"
                                >
                                    {{ seg.nama_segmen }}
                                </button>
                            </td>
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
                            <td class="px-3 py-2.5 text-right font-mono">{{ seg.jumlah_tiang ?? 0 }}</td>
                            <td class="px-3 py-2.5 text-right font-mono">{{ seg.jumlah_slack ?? 0 }}</td>
                            <td class="px-3 py-2.5 font-mono text-[11px]">
                                <span v-if="segNodeCount(seg, 'ODC', seg.odc) > 0" class="mr-1 inline-flex rounded bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300">{{ segNodeCount(seg, 'ODC', seg.odc) }}</span>
                                <span>{{ seg.odc || '-' }}</span>
                            </td>
                            <td class="px-3 py-2.5 font-mono text-[11px]">
                                <span v-if="segNodeCount(seg, 'JB', seg.jb) > 0" class="mr-1 inline-flex rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300">{{ segNodeCount(seg, 'JB', seg.jb) }}</span>
                                <span>{{ seg.jb || '-' }}</span>
                            </td>
                            <td class="px-3 py-2.5 font-mono text-[11px]">
                                <span v-if="segNodeCount(seg, 'ODP', seg.odp) > 0" class="mr-1 inline-flex rounded bg-sky-500/15 px-1.5 py-0.5 text-[10px] font-bold text-sky-700 dark:text-sky-300">{{ segNodeCount(seg, 'ODP', seg.odp) }}</span>
                                <span>{{ seg.odp || '-' }}</span>
                            </td>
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
                            <td colspan="15" class="px-4 py-8 text-center text-xs text-muted-foreground">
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
                        <div>
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold text-foreground">Jumlah Tiang</label>
                                <span class="rounded-full bg-slate-500/15 px-2 py-0.5 text-[10px] font-bold text-slate-700 dark:text-slate-300">{{ formNodeCounts.tiang }} Tiang</span>
                            </div>
                            <input
                                v-model.number="form.jumlah_tiang"
                                type="number"
                                min="0"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p class="mt-0.5 text-[10px] text-muted-foreground">Otomatis terisi dari titik Tiang di peta.</p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold text-foreground">Jumlah Slack</label>
                                <span class="rounded-full bg-violet-500/15 px-2 py-0.5 text-[10px] font-bold text-violet-700 dark:text-violet-300">{{ formNodeCounts.slack }} Slack</span>
                            </div>
                            <input
                                v-model.number="form.jumlah_slack"
                                type="number"
                                min="0"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p class="mt-0.5 text-[10px] text-muted-foreground">Otomatis terisi dari titik Slack di peta.</p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold text-foreground">ODC</label>
                                <span class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300">Jumlah: {{ formNodeCounts.odc }}</span>
                            </div>
                            <input
                                v-model="form.odc"
                                type="text"
                                placeholder="Contoh: ODC-MTR-01, ODC-MTR-02"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p class="mt-0.5 text-[10px] text-muted-foreground">Otomatis terisi dari titik ODC di peta.</p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold text-foreground">JB (Joint Box)</label>
                                <span class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300">Jumlah: {{ formNodeCounts.jb }}</span>
                            </div>
                            <input
                                v-model="form.jb"
                                type="text"
                                placeholder="Contoh: JB-01, JB-02"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p class="mt-0.5 text-[10px] text-muted-foreground">Otomatis terisi dari titik JB di peta.</p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold text-foreground">ODP</label>
                                <span class="rounded-full bg-sky-500/15 px-2 py-0.5 text-[10px] font-bold text-sky-700 dark:text-sky-300">Jumlah: {{ formNodeCounts.odp }}</span>
                            </div>
                            <input
                                v-model="form.odp"
                                type="text"
                                list="customer-odp-list"
                                placeholder="Contoh: ODP-MTR-01 (sesuai Data Pelanggan)"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p class="mt-0.5 text-[10px] text-muted-foreground">Otomatis terisi dari titik ODP di peta.</p>
                            <datalist id="customer-odp-list">
                                <option v-for="odpOpt in (customerOdpOptions ?? [])" :key="odpOpt" :value="odpOpt" />
                            </datalist>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Keterangan</label>
                            <input
                                v-model="form.keterangan"
                                type="text"
                                placeholder="Catatan tambahan segmen (opsional)"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                    </div>

                    <!-- Mini Map Route & Infra Node Plotter -->
                    <div class="rounded-xl border border-border/80 bg-muted/20 p-3 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-bold text-foreground">Peta Jalur ({{ form.coordinates.length }} Titik) &amp; Peletakan Infrastruktur ({{ form.map_nodes.length }} Titik)</p>
                                <p class="text-[11px] text-muted-foreground">Pilih mode klik, atau seret (drag) titik kabel &amp; ikon Tiang, Slack, ODC, JB, ODP langsung di peta untuk memindahkannya.</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-[11px] font-semibold hover:bg-muted disabled:opacity-40"
                                    :disabled="form.coordinates.length === 0"
                                    @click="undoLastPoint"
                                >
                                    <RotateCcw class="size-3" /> Undo Jalur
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

                        <!-- Mode Klik Peta Selector -->
                        <div class="flex flex-wrap items-center gap-1.5 rounded-xl border border-border/70 bg-background/80 p-2">
                            <span class="text-[11px] font-bold text-muted-foreground mr-1">Mode Klik:</span>
                            <button
                                type="button"
                                class="rounded-lg px-2.5 py-1 text-[11px] font-bold transition-all"
                                :class="drawMode === 'route' ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                                @click="drawMode = 'route'"
                            >
                                Jalur Kabel
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-2.5 py-1 text-[11px] font-bold transition-all"
                                :class="drawMode === 'move' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                                @click="drawMode = 'move'"
                            >
                                Geser / Pindah
                            </button>
                            <button
                                v-for="mType in (['Tiang', 'Slack', 'ODC', 'JB', 'ODP'] as MapNodeType[])"
                                :key="mType"
                                type="button"
                                class="rounded-lg px-2.5 py-1 text-[11px] font-bold transition-all"
                                :class="drawMode === mType ? 'bg-sky-600 text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                                @click="drawMode = mType"
                            >
                                + {{ mType }}
                            </button>
                            <input
                                v-if="drawMode !== 'route' && drawMode !== 'move'"
                                v-model="nodeLabelInput"
                                type="text"
                                :list="drawMode === 'ODP' ? 'customer-odp-list' : undefined"
                                :placeholder="drawMode === 'ODP' ? 'Nama ODP (sesuai Pelanggan)...' : `Label ${drawMode} (opsional)...`"
                                class="ml-auto h-7 w-48 rounded-lg border border-border bg-background px-2 text-[11px] focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>

                        <!-- Input Item Langsung dengan Koordinat (Lat, Lng) -->
                        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-border/70 bg-background/80 p-2">
                            <span class="text-[11px] font-bold text-foreground">Input via Koordinat:</span>
                            <select
                                v-model="manualNodeType"
                                class="h-7 rounded-lg border border-border bg-background px-2 text-[11px] font-semibold focus:border-[#fb4f00] focus:outline-none"
                            >
                                <option value="Tiang">Tiang</option>
                                <option value="Slack">Slack</option>
                                <option value="ODC">ODC</option>
                                <option value="JB">JB</option>
                                <option value="ODP">ODP</option>
                            </select>
                            <input
                                v-model="manualNodeName"
                                type="text"
                                :list="manualNodeType === 'ODP' ? 'customer-odp-list' : undefined"
                                placeholder="Nama / Label item..."
                                class="h-7 w-36 rounded-lg border border-border bg-background px-2 text-[11px] focus:border-[#fb4f00] focus:outline-none"
                            />
                            <input
                                v-model="manualNodeCoord"
                                type="text"
                                placeholder="Lat, Lng (contoh: -8.5833, 116.1167)"
                                class="h-7 flex-1 min-w-[190px] rounded-lg border border-border bg-background px-2 font-mono text-[11px] focus:border-[#fb4f00] focus:outline-none"
                            />
                            <button
                                type="button"
                                class="inline-flex h-7 items-center gap-1 rounded-lg bg-emerald-600 px-2.5 text-[11px] font-bold text-white hover:bg-emerald-500"
                                @click="addManualNodeByCoord"
                            >
                                <Plus class="size-3" /> Tambah ke Peta
                            </button>
                            <p v-if="manualNodeError" class="w-full text-[11px] text-destructive">{{ manualNodeError }}</p>
                        </div>

                        <div ref="drawMapContainer" class="relative z-0 h-[320px] w-full rounded-xl border border-border overflow-hidden"></div>

                        <!-- CRUD Daftar Item Infrastruktur (Tiang, Slack, ODC, JB, ODP) -->
                        <div v-if="form.map_nodes.length > 0" class="rounded-xl border border-border/70 bg-background/90 p-2.5 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold text-foreground">
                                    Daftar Item Infrastruktur Terpasang ({{ form.map_nodes.length }})
                                </span>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-destructive/30 bg-destructive/10 px-2 py-0.5 text-[10px] font-bold text-destructive hover:bg-destructive/20"
                                    @click="clearAllNodes"
                                >
                                    <Trash2 class="size-3" /> Hapus Semua Item
                                </button>
                            </div>
                            <div class="max-h-44 overflow-y-auto overflow-x-auto">
                                <table class="w-full text-left text-[11px]">
                                    <thead class="border-b bg-muted/40 text-[10px] font-bold text-muted-foreground uppercase">
                                        <tr>
                                            <th class="px-2 py-1.5">Jenis</th>
                                            <th class="px-2 py-1.5">Nama / Label</th>
                                            <th class="px-2 py-1.5">Koordinat</th>
                                            <th class="px-2 py-1.5 text-right">Hapus</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/50">
                                        <tr v-for="(node, nIdx) in form.map_nodes" :key="nIdx">
                                            <td class="px-2 py-1.5">
                                                <select
                                                    v-model="node.type"
                                                    class="h-7 rounded-lg border border-border bg-background px-1.5 text-[11px] font-semibold focus:border-[#fb4f00] focus:outline-none"
                                                    @change="onNodeEdited"
                                                >
                                                    <option value="Tiang">Tiang</option>
                                                    <option value="Slack">Slack</option>
                                                    <option value="ODC">ODC</option>
                                                    <option value="JB">JB</option>
                                                    <option value="ODP">ODP</option>
                                                </select>
                                            </td>
                                            <td class="px-2 py-1.5">
                                                <input
                                                    v-model="node.name"
                                                    type="text"
                                                    :list="node.type === 'ODP' ? 'customer-odp-list' : undefined"
                                                    placeholder="Nama item..."
                                                    class="h-7 w-full min-w-[130px] rounded-lg border border-border bg-background px-2 text-[11px] focus:border-[#fb4f00] focus:outline-none"
                                                    @input="onNodeEdited"
                                                />
                                            </td>
                                            <td class="px-2 py-1.5">
                                                <div class="flex items-center gap-1">
                                                    <input
                                                        v-model.number="node.lat"
                                                        type="number"
                                                        step="any"
                                                        class="h-7 w-24 rounded-lg border border-border bg-background px-1.5 font-mono text-[10px] focus:border-[#fb4f00] focus:outline-none"
                                                        @change="onNodeEdited"
                                                    />
                                                    <input
                                                        v-model.number="node.lng"
                                                        type="number"
                                                        step="any"
                                                        class="h-7 w-24 rounded-lg border border-border bg-background px-1.5 font-mono text-[10px] focus:border-[#fb4f00] focus:outline-none"
                                                        @change="onNodeEdited"
                                                    />
                                                </div>
                                            </td>
                                            <td class="px-2 py-1.5 text-right">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center justify-center rounded-lg p-1 text-rose-500 hover:bg-destructive/10"
                                                    title="Hapus Item Ini"
                                                    @click="removeNodeAt(nIdx)"
                                                >
                                                    <Trash2 class="size-3.5" />
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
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

    <!-- Modal Input Item Infrastruktur dengan Koordinat -->
    <Teleport to="body">
        <div v-if="showCoordNodeModal" class="fixed inset-0 z-[9999] flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/60 backdrop-blur-xs" @click="showCoordNodeModal = false"></div>
            <div class="relative z-10 w-full max-w-md rounded-2xl border bg-card p-5 shadow-2xl">
                <div class="flex items-center justify-between border-b pb-3">
                    <div class="flex items-center gap-2">
                        <MapPin class="size-4 text-emerald-600" />
                        <h3 class="text-sm font-bold text-foreground">Input Item dengan Koordinat</h3>
                    </div>
                    <button type="button" class="rounded-lg p-1 hover:bg-muted" @click="showCoordNodeModal = false">
                        <X class="size-4" />
                    </button>
                </div>

                <form class="mt-4 space-y-3" @submit.prevent="submitCoordNode">
                    <div>
                        <label class="text-xs font-semibold text-foreground">Pilih Segmen *</label>
                        <select
                            v-model="coordNodeForm.segment_id"
                            required
                            class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                        >
                            <option value="" disabled>Pilih Segmen...</option>
                            <option v-for="s in segments" :key="s.id" :value="s.id">
                                {{ s.segmen_id }} - {{ s.nama_segmen }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-xs font-semibold text-foreground">Jenis Item *</label>
                            <select
                                v-model="coordNodeForm.type"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs font-semibold focus:border-[#fb4f00] focus:outline-none"
                            >
                                <option value="Tiang">Tiang</option>
                                <option value="Slack">Slack</option>
                                <option value="ODC">ODC</option>
                                <option value="JB">JB</option>
                                <option value="ODP">ODP</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Nama / Label</label>
                            <input
                                v-model="coordNodeForm.name"
                                type="text"
                                :list="coordNodeForm.type === 'ODP' ? 'customer-odp-list' : undefined"
                                :placeholder="coordNodeForm.type === 'ODP' ? 'Contoh: ODP-MTR-01' : 'Opsional...'"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="text-xs font-semibold text-foreground">Tempel Koordinat (Lat, Lng)</label>
                        <input
                            v-model="coordStringInput"
                            type="text"
                            placeholder="Contoh: -8.583300, 116.116700"
                            class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 font-mono text-xs focus:border-[#fb4f00] focus:outline-none"
                            @input="onCoordStringInput"
                        />
                        <p class="mt-0.5 text-[10px] text-muted-foreground">Tempel dari Google Maps untuk mengisi Latitude &amp; Longitude otomatis.</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-xs font-semibold text-foreground">Latitude *</label>
                            <input
                                v-model.number="coordNodeForm.lat"
                                type="number"
                                step="any"
                                required
                                placeholder="-8.583300"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 font-mono text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-foreground">Longitude *</label>
                            <input
                                v-model.number="coordNodeForm.lng"
                                type="number"
                                step="any"
                                required
                                placeholder="116.116700"
                                class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 font-mono text-xs focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>
                    </div>

                    <p v-if="coordParseError" class="text-xs text-destructive">{{ coordParseError }}</p>

                    <div class="flex items-center justify-end gap-2 border-t pt-3">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-xs font-semibold hover:bg-muted"
                            @click="showCoordNodeModal = false"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="coordNodeForm.processing"
                            class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-500 disabled:opacity-50"
                        >
                            {{ coordNodeForm.processing ? 'Menyimpan...' : 'Simpan ke Peta' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
