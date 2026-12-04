<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowDownToLine,
    ArrowLeft,
    Boxes,
    Building2,
    Calendar,
    CheckCircle2,
    Cpu,
    Download,
    Eye,
    FileSpreadsheet,
    Filter,
    HardDrive,
    Layers,
    MapPin,
    Radio,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldCheck,
    Tag,
    User,
    Wifi,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Pelanggan', href: '/pelanggan' },
            { title: 'Rekap Tahunan Perangkat', href: '/pelanggan/rekap-perangkat' },
        ],
    },
});

type DeviceRow = {
    id: number;
    customer_id: number;
    customer_name: string;
    customer_cid: string;
    customer_cabang: string;
    customer_area: string;
    category: 'aktif' | 'pasif';
    jenis_perangkat: string;
    merk: string | null;
    tipe_model: string | null;
    serial_number: string | null;
    mac_address: string | null;
    spesifikasi: string | null;
    jumlah: number;
    satuan: string;
    tahun_pasang: number;
    tanggal_pasang: string | null;
    kondisi: string;
    status: string;
    lokasi_titik: string | null;
    keterangan: string | null;
};

type RekapTahunanItem = {
    tahun_pasang: number;
    category: string;
    count: number;
    total_qty: number;
};

const props = defineProps<{
    devices: DeviceRow[];
    stats: {
        total_perangkat: number;
        total_aktif: number;
        total_pasif: number;
        total_pelanggan_berperangkat: number;
        tahun_terpilih: string;
        tahun_aktif_count: number;
        tahun_pasif_count: number;
        kondisi_baik: number;
        kondisi_perlu_ganti: number;
    };
    availableYears: number[];
    availableCabangs: string[];
    rekapPerTahun: RekapTahunanItem[];
    filters: {
        year: string;
        category: string;
        status: string;
        kondisi: string;
        cabang: string;
        q: string;
    };
}>();

const selectedYear = ref(props.filters.year || 'semua');
const selectedCategory = ref(props.filters.category || 'semua');
const selectedStatus = ref(props.filters.status || 'semua');
const selectedKondisi = ref(props.filters.kondisi || 'semua');
const selectedCabang = ref(props.filters.cabang || 'semua');
const search = ref(props.filters.q || '');

const selectedDevice = ref<DeviceRow | null>(null);
const showDetailModal = ref(false);

function applyFilters() {
    router.get(
        '/pelanggan/rekap-perangkat',
        {
            year: selectedYear.value,
            category: selectedCategory.value,
            status: selectedStatus.value,
            kondisi: selectedKondisi.value,
            cabang: selectedCabang.value,
            q: search.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function resetFilters() {
    selectedYear.value = 'semua';
    selectedCategory.value = 'semua';
    selectedStatus.value = 'semua';
    selectedKondisi.value = 'semua';
    selectedCabang.value = 'semua';
    search.value = '';
    applyFilters();
}

function openDetail(device: DeviceRow) {
    selectedDevice.value = device;
    showDetailModal.value = true;
}

function closeDetail() {
    showDetailModal.value = false;
    selectedDevice.value = null;
}

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    if (selectedYear.value) params.set('year', selectedYear.value);
    if (selectedCategory.value) params.set('category', selectedCategory.value);
    if (selectedCabang.value) params.set('cabang', selectedCabang.value);
    if (search.value) params.set('q', search.value);
    return `/pelanggan/rekap-perangkat/export?${params.toString()}`;
});

// Ringkasan per tahun untuk widget perbandingan
const annualSummary = computed(() => {
    const map: Record<number, { year: number; aktif: number; pasif: number }> = {};
    for (const item of props.rekapPerTahun) {
        if (!map[item.tahun_pasang]) {
            map[item.tahun_pasang] = { year: item.tahun_pasang, aktif: 0, pasif: 0 };
        }
        if (item.category === 'aktif') {
            map[item.tahun_pasang].aktif += Number(item.count);
        } else {
            map[item.tahun_pasang].pasif += Number(item.count);
        }
    }
    return Object.values(map).sort((a, b) => b.year - a.year);
});

type ModelSummaryItem = {
    key: string;
    label: string;
    merk: string;
    tipe_model: string;
    satuan: string;
    total_qty: number;
    entries: number;
    sites: number;
};

type JenisSummaryGroup = {
    key: string;
    jenis: string;
    category: 'aktif' | 'pasif';
    total_qty: number;
    satuan: string;
    entries: number;
    sites: number;
    models: ModelSummaryItem[];
};

function formatQty(val: number): string {
    return Number.isInteger(val) ? String(val) : val.toFixed(2).replace(/\.?0+$/, '');
}

// Ringkasan jumlah perangkat berdasarkan Jenis & Model (mengikuti filter aktif)
const deviceSummaryByJenis = computed<JenisSummaryGroup[]>(() => {
    const jenisMap = new Map<
        string,
        {
            key: string;
            jenis: string;
            category: 'aktif' | 'pasif';
            total_qty: number;
            satuanSet: Set<string>;
            entries: number;
            siteIds: Set<number>;
            modelMap: Map<
                string,
                {
                    key: string;
                    label: string;
                    merk: string;
                    tipe_model: string;
                    satuan: string;
                    total_qty: number;
                    entries: number;
                    siteIds: Set<number>;
                }
            >;
        }
    >();

    for (const d of props.devices) {
        const jenis = (d.jenis_perangkat || 'Lainnya').trim();
        const cat = d.category === 'pasif' ? 'pasif' : 'aktif';
        const jenisKey = `${cat}::${jenis.toLowerCase()}`;
        const qty = Number(d.jumlah) || 0;
        const satuan = (d.satuan || 'Unit').trim();

        let group = jenisMap.get(jenisKey);
        if (!group) {
            group = {
                key: jenisKey,
                jenis,
                category: cat,
                total_qty: 0,
                satuanSet: new Set<string>(),
                entries: 0,
                siteIds: new Set<number>(),
                modelMap: new Map(),
            };
            jenisMap.set(jenisKey, group);
        }

        group.total_qty += qty;
        group.satuanSet.add(satuan);
        group.entries += 1;
        group.siteIds.add(d.customer_id);

        const merk = (d.merk ?? '').trim();
        const tipe = (d.tipe_model ?? '').trim();
        const modelLabel = [merk, tipe].filter(Boolean).join(' ') || 'Tanpa Model';
        const modelKey = `${modelLabel.toLowerCase()}::${satuan.toLowerCase()}`;

        let m = group.modelMap.get(modelKey);
        if (!m) {
            m = {
                key: modelKey,
                label: modelLabel,
                merk,
                tipe_model: tipe,
                satuan,
                total_qty: 0,
                entries: 0,
                siteIds: new Set<number>(),
            };
            group.modelMap.set(modelKey, m);
        }
        m.total_qty += qty;
        m.entries += 1;
        m.siteIds.add(d.customer_id);
    }

    return Array.from(jenisMap.values())
        .map((g) => ({
            key: g.key,
            jenis: g.jenis,
            category: g.category,
            total_qty: g.total_qty,
            satuan: g.satuanSet.size === 1 ? Array.from(g.satuanSet)[0] : 'Item',
            entries: g.entries,
            sites: g.siteIds.size,
            models: Array.from(g.modelMap.values())
                .map((m) => ({
                    key: m.key,
                    label: m.label,
                    merk: m.merk,
                    tipe_model: m.tipe_model,
                    satuan: m.satuan,
                    total_qty: m.total_qty,
                    entries: m.entries,
                    sites: m.siteIds.size,
                }))
                .sort((a, b) => b.total_qty - a.total_qty || a.label.localeCompare(b.label)),
        }))
        .sort((a, b) => b.total_qty - a.total_qty || a.jenis.localeCompare(b.jenis));
});

const totalDistinctModels = computed(() =>
    deviceSummaryByJenis.value.reduce((acc, g) => acc + g.models.length, 0),
);

function filterByKeyword(keyword: string) {
    search.value = keyword;
    applyFilters();
}
</script>

<template>
    <Head title="Rekap Tahunan Perangkat Pelanggan" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6 pb-20">
        <!-- Top Header Navigation -->
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <Link
                        href="/pelanggan"
                        class="inline-flex size-8 items-center justify-center rounded-xl border border-border bg-background text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    >
                        <ArrowLeft class="size-4" />
                    </Link>
                    <div class="flex size-9 items-center justify-center rounded-xl bg-[#fb4f00]/10 text-[#fb4f00]">
                        <Boxes class="size-5" />
                    </div>
                    <h1 class="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                        Rekap Tahunan Data Perangkat Pelanggan
                    </h1>
                </div>
                <p class="text-xs text-muted-foreground pl-10">
                    Rekapitulasi inventaris data perangkat aktif (ONT, Router, AP) dan perangkat pasif (Drop Core FO, Roset, Patch Cord, UTP) yang berada di site pelanggan.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    :href="exportUrl"
                    class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition-all hover:bg-emerald-700 active:scale-95"
                >
                    <FileSpreadsheet class="size-4" />
                    <span>Ekspor CSV / Excel</span>
                </a>
            </div>
        </div>

        <!-- Metric KPI Cards -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Perangkat Aktif</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                        <Activity class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.total_aktif }} <span class="text-xs font-normal text-muted-foreground">unit</span>
                </p>
                <p class="text-[11px] text-muted-foreground">ONT, Router, Access Point</p>
            </div>

            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Perangkat Pasif</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400">
                        <Layers class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.total_pasif }} <span class="text-xs font-normal text-muted-foreground">item/tarikan</span>
                </p>
                <p class="text-[11px] text-muted-foreground">Drop FO, Roset, Patch Cord, UTP</p>
            </div>

            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Pelanggan Berperangkat</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                        <Building2 class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.total_pelanggan_berperangkat }} <span class="text-xs font-normal text-muted-foreground">site</span>
                </p>
                <p class="text-[11px] text-muted-foreground">Pelanggan aktif terpasang</p>
            </div>

            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Kondisi Normal / Baik</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400">
                        <CheckCircle2 class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.kondisi_baik }} <span class="text-xs font-normal text-muted-foreground">baik</span>
                </p>
                <p class="text-[11px] text-muted-foreground">
                    <span v-if="stats.kondisi_perlu_ganti > 0" class="font-semibold text-rose-500">
                        {{ stats.kondisi_perlu_ganti }} butuh perbaikan
                    </span>
                    <span v-else class="text-emerald-600 dark:text-emerald-400">100% Beroperasi</span>
                </p>
            </div>
        </div>

        <!-- Annual Recap Timeline / Comparison Grid -->
        <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
            <div class="mb-3 flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                    Perbandingan Pemasangan Perangkat per Tahun
                </h3>
                <span class="text-[11px] text-muted-foreground">Data rekap tahunan</span>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div
                    v-for="yearData in annualSummary"
                    :key="yearData.year"
                    class="rounded-xl border p-3.5 transition-all"
                    :class="
                        selectedYear === String(yearData.year)
                            ? 'border-[#fb4f00] bg-[#fb4f00]/5 ring-1 ring-[#fb4f00]'
                            : 'border-border/80 bg-muted/20 hover:border-[#fb4f00]/30'
                    "
                    @click="selectedYear = String(yearData.year); applyFilters()"
                    role="button"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-bold text-foreground">Tahun {{ yearData.year }}</span>
                        <span class="rounded-full bg-background px-2 py-0.5 text-[10px] font-semibold text-muted-foreground border">
                            {{ yearData.aktif + yearData.pasif }} total
                        </span>
                    </div>

                    <div class="mt-3 flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-1.5">
                            <span class="size-2 rounded-full bg-emerald-500"></span>
                            <span class="text-muted-foreground">Aktif:</span>
                            <span class="font-bold text-foreground">{{ yearData.aktif }}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="size-2 rounded-full bg-sky-500"></span>
                            <span class="text-muted-foreground">Pasif:</span>
                            <span class="font-bold text-foreground">{{ yearData.pasif }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
            <form @submit.prevent="applyFilters" class="space-y-3">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <!-- Search Input -->
                    <div class="relative lg:col-span-2">
                        <Search class="absolute top-2.5 left-3 size-3.5 text-muted-foreground" />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Cari pelanggan, SN, model, jenis..."
                            class="w-full rounded-xl border border-border bg-background py-1.5 pr-3 pl-8.5 text-xs text-foreground placeholder:text-muted-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        />
                    </div>

                    <!-- Filter Tahun -->
                    <div>
                        <select
                            v-model="selectedYear"
                            class="w-full rounded-xl border border-border bg-background px-3 py-1.5 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        >
                            <option value="semua">Semua Tahun</option>
                            <option v-for="y in availableYears" :key="y" :value="String(y)">
                                Tahun {{ y }}
                            </option>
                        </select>
                    </div>

                    <!-- Filter Kategori -->
                    <div>
                        <select
                            v-model="selectedCategory"
                            class="w-full rounded-xl border border-border bg-background px-3 py-1.5 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        >
                            <option value="semua">Semua Kategori</option>
                            <option value="aktif">Perangkat Aktif Saja</option>
                            <option value="pasif">Perangkat Pasif Saja</option>
                        </select>
                    </div>

                    <!-- Filter Cabang -->
                    <div>
                        <select
                            v-model="selectedCabang"
                            class="w-full rounded-xl border border-border bg-background px-3 py-1.5 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        >
                            <option value="semua">Semua Cabang</option>
                            <option v-for="cb in availableCabangs" :key="cb" :value="cb">
                                Cabang {{ cb }}
                            </option>
                        </select>
                    </div>

                    <!-- Filter Kondisi -->
                    <div>
                        <select
                            v-model="selectedKondisi"
                            class="w-full rounded-xl border border-border bg-background px-3 py-1.5 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        >
                            <option value="semua">Semua Kondisi</option>
                            <option value="Baik">Kondisi Baik</option>
                            <option value="Rusak">Kondisi Rusak</option>
                            <option value="Perlu Penggantian">Perlu Penggantian</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-border/50 pt-2">
                    <button
                        type="button"
                        class="rounded-xl border border-border px-3 py-1.5 text-xs font-medium text-muted-foreground hover:bg-muted active:scale-95"
                        @click="resetFilters"
                    >
                        Reset Filter
                    </button>
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#fb4f00] px-4 py-1.5 text-xs font-semibold text-white shadow-2xs hover:bg-[#e04600] active:scale-95"
                    >
                        <Filter class="size-3.5" />
                        Terapkan
                    </button>
                </div>
            </form>
        </div>

        <!-- Ringkasan Jumlah Perangkat berdasarkan Jenis & Model -->
        <div
            v-if="deviceSummaryByJenis.length > 0"
            class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs"
        >
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <Cpu class="size-4 text-[#fb4f00]" />
                    <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                        Jumlah Perangkat berdasarkan Jenis &amp; Model
                    </h3>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                    <span class="rounded-full border border-border bg-muted/40 px-2.5 py-0.5 font-semibold text-foreground">
                        {{ deviceSummaryByJenis.length }} Jenis
                    </span>
                    <span class="rounded-full border border-border bg-muted/40 px-2.5 py-0.5 font-semibold text-foreground">
                        {{ totalDistinctModels }} Model
                    </span>
                    <span class="rounded-full bg-[#fb4f00]/10 px-2.5 py-0.5 font-bold text-[#fb4f00]">
                        {{ devices.length }} Entri
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                <div
                    v-for="group in deviceSummaryByJenis"
                    :key="group.key"
                    class="flex flex-col rounded-xl border border-border/80 bg-muted/15 p-3.5"
                >
                    <div class="flex items-start justify-between gap-2 border-b border-border/60 pb-2.5">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    class="truncate text-left text-sm font-bold text-foreground transition-colors hover:text-[#fb4f00]"
                                    :title="`Filter jenis ${group.jenis}`"
                                    @click="filterByKeyword(group.jenis)"
                                >
                                    {{ group.jenis }}
                                </button>
                                <span
                                    v-if="group.category === 'aktif'"
                                    class="inline-flex shrink-0 items-center rounded-md border border-emerald-500/20 bg-emerald-500/10 px-1.5 py-0.5 text-[9px] font-bold text-emerald-600 dark:text-emerald-400"
                                >
                                    AKTIF
                                </span>
                                <span
                                    v-else
                                    class="inline-flex shrink-0 items-center rounded-md border border-sky-500/20 bg-sky-500/10 px-1.5 py-0.5 text-[9px] font-bold text-sky-600 dark:text-sky-400"
                                >
                                    PASIF
                                </span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                {{ group.models.length }} model · {{ group.sites }} site
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <span class="text-base font-extrabold text-[#fb4f00]">
                                {{ formatQty(group.total_qty) }}
                            </span>
                            <span class="ml-1 text-[11px] font-medium text-muted-foreground">
                                {{ group.satuan }}
                            </span>
                        </div>
                    </div>

                    <div class="mt-2.5 space-y-1.5">
                        <button
                            v-for="m in group.models"
                            :key="m.key"
                            type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-lg border border-border/50 bg-background px-2.5 py-1.5 text-left text-xs transition-colors hover:border-[#fb4f00]/40 hover:bg-[#fb4f00]/[0.03]"
                            :title="`Filter model ${m.label}`"
                            @click="filterByKeyword(m.tipe_model || m.merk || group.jenis)"
                        >
                            <div class="min-w-0">
                                <div class="truncate font-semibold text-foreground">
                                    {{ m.label }}
                                </div>
                                <div class="text-[10px] text-muted-foreground">
                                    {{ m.sites }} site
                                </div>
                            </div>
                            <span class="shrink-0 rounded-full bg-muted px-2 py-0.5 font-mono text-[11px] font-bold text-foreground">
                                {{ formatQty(m.total_qty) }} {{ m.satuan }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rekap Data Table -->
        <div class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-border bg-muted/40 font-semibold uppercase tracking-wider text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3">Pelanggan</th>
                            <th class="px-4 py-3">Kategori</th>
                            <th class="px-4 py-3">Jenis & Model</th>
                            <th class="px-4 py-3">Serial Number / MAC</th>
                            <th class="px-4 py-3">Spesifikasi / Qty</th>
                            <th class="px-4 py-3">Tahun Pasang</th>
                            <th class="px-4 py-3">Kondisi / Status</th>
                            <th class="px-4 py-3">Lokasi Titik</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr v-if="devices.length === 0">
                            <td colspan="9" class="px-4 py-12 text-center text-muted-foreground">
                                <Boxes class="mx-auto mb-2 size-8 text-muted-foreground/40" />
                                <p class="font-medium">Tidak ada data perangkat yang cocok dengan kriteria filter.</p>
                                <p class="text-[11px]">Silakan pilih tahun atau ubah kata kunci pencarian.</p>
                            </td>
                        </tr>

                        <tr
                            v-for="d in devices"
                            :key="d.id"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <!-- Pelanggan -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-bold text-foreground">
                                    {{ d.customer_name }}
                                </div>
                                <div class="text-[11px] text-muted-foreground font-mono">
                                    {{ d.customer_cid }} · {{ d.customer_cabang }}
                                </div>
                            </td>

                            <!-- Kategori -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="d.category === 'aktif'"
                                    class="inline-flex items-center gap-1 rounded-md border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400"
                                >
                                    <Activity class="size-2.5" />
                                    AKTIF
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-md border border-sky-500/20 bg-sky-500/10 px-2 py-0.5 text-[10px] font-bold text-sky-600 dark:text-sky-400"
                                >
                                    <Layers class="size-2.5" />
                                    PASIF
                                </span>
                            </td>

                            <!-- Jenis & Model -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-semibold text-foreground">
                                    {{ d.jenis_perangkat }}
                                </div>
                                <div v-if="d.merk || d.tipe_model" class="text-[11px] text-muted-foreground">
                                    {{ d.merk }} {{ d.tipe_model ? `(${d.tipe_model})` : '' }}
                                </div>
                            </td>

                            <!-- Serial Number / MAC -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div v-if="d.serial_number" class="font-mono text-[11px] font-semibold text-foreground bg-muted/60 px-1.5 py-0.5 rounded inline-block">
                                    {{ d.serial_number }}
                                </div>
                                <div v-else class="text-muted-foreground">-</div>

                                <div v-if="d.mac_address" class="text-[10px] text-muted-foreground font-mono mt-0.5">
                                    MAC: {{ d.mac_address }}
                                </div>
                            </td>

                            <!-- Qty & Satuan -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="font-bold text-foreground">
                                    {{ d.jumlah }} {{ d.satuan }}
                                </span>
                                <p v-if="d.spesifikasi" class="text-[11px] text-muted-foreground line-clamp-1 max-w-xs">
                                    {{ d.spesifikasi }}
                                </p>
                            </td>

                            <!-- Tahun Pasang -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="rounded-md border border-purple-500/30 bg-purple-500/10 px-2 py-0.5 font-bold text-purple-700 dark:text-purple-300">
                                    {{ d.tahun_pasang }}
                                </span>
                                <p v-if="d.tanggal_pasang" class="text-[10px] text-muted-foreground mt-0.5">
                                    {{ d.tanggal_pasang }}
                                </p>
                            </td>

                            <!-- Kondisi / Status -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-block rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="
                                        d.kondisi === 'Baik'
                                            ? 'bg-emerald-500/10 text-emerald-600 border-emerald-500/20'
                                            : 'bg-rose-500/10 text-rose-600 border-rose-500/20'
                                    "
                                >
                                    {{ d.kondisi }}
                                </span>
                                <span class="ml-1 text-[10px] text-muted-foreground">
                                    ({{ d.status }})
                                </span>
                            </td>

                            <!-- Lokasi Titik -->
                            <td class="px-4 py-3 text-muted-foreground max-w-xs">
                                <span class="line-clamp-1">{{ d.lokasi_titik ?? '-' }}</span>
                            </td>

                            <!-- Aksi Detail -->
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-xl border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground shadow-2xs hover:bg-muted active:scale-95"
                                    @click="openDetail(d)"
                                >
                                    <Eye class="size-3.5 text-muted-foreground" />
                                    <span>Detail</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Footer Counter -->
            <div class="flex items-center justify-between border-t border-border px-4 py-3 text-xs text-muted-foreground">
                <span>
                    Menampilkan <strong class="text-foreground">{{ devices.length }}</strong> data perangkat pada
                    <strong>{{ stats.tahun_terpilih }}</strong>
                </span>
                <span class="text-[11px]">
                    BLiP Nusra PRO · Rekap Tahunan Aset Lapangan
                </span>
            </div>
        </div>

        <!-- Detail Modal -->
        <Teleport to="body">
            <div
                v-if="showDetailModal && selectedDevice"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
            >
                <div class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity" @click="closeDetail"></div>

                <div class="relative z-10 w-full max-w-lg animate-in rounded-2xl border border-border bg-card p-6 shadow-2xl transition-all zoom-in-95">
                    <div class="flex items-center justify-between border-b border-border pb-3">
                        <div class="flex items-center gap-2">
                            <div class="flex size-8 items-center justify-center rounded-lg bg-[#fb4f00]/10 text-[#fb4f00]">
                                <Boxes class="size-4" />
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-foreground">
                                    {{ selectedDevice.jenis_perangkat }}
                                </h3>
                                <p class="text-[11px] text-muted-foreground">
                                    Pelanggan: {{ selectedDevice.customer_name }} ({{ selectedDevice.customer_cid }})
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="rounded-full bg-muted p-1 text-muted-foreground hover:text-foreground active:scale-95"
                            @click="closeDetail"
                        >
                            <X class="size-4" />
                        </button>
                    </div>

                    <div class="mt-4 space-y-3.5 text-xs">
                        <div class="grid grid-cols-2 gap-3 rounded-xl border border-border bg-muted/30 p-3.5">
                            <div>
                                <span class="text-muted-foreground">Kategori:</span>
                                <div class="mt-0.5">
                                    <span
                                        v-if="selectedDevice.category === 'aktif'"
                                        class="inline-flex items-center gap-1 rounded-md border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-600"
                                    >
                                        PERANGKAT AKTIF
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 rounded-md border border-sky-500/20 bg-sky-500/10 px-2 py-0.5 text-[10px] font-bold text-sky-600"
                                    >
                                        PERANGKAT PASIF
                                    </span>
                                </div>
                            </div>

                            <div>
                                <span class="text-muted-foreground">Tahun Pasang:</span>
                                <p class="font-bold text-foreground mt-0.5">
                                    {{ selectedDevice.tahun_pasang }}
                                    <span v-if="selectedDevice.tanggal_pasang" class="text-[11px] font-normal text-muted-foreground">
                                        ({{ selectedDevice.tanggal_pasang }})
                                    </span>
                                </p>
                            </div>

                            <div>
                                <span class="text-muted-foreground">Merk & Tipe Model:</span>
                                <p class="font-semibold text-foreground mt-0.5">
                                    {{ selectedDevice.merk ?? '-' }} {{ selectedDevice.tipe_model ? `(${selectedDevice.tipe_model})` : '' }}
                                </p>
                            </div>

                            <div>
                                <span class="text-muted-foreground">Jumlah / Kuantitas:</span>
                                <p class="font-bold text-foreground mt-0.5">
                                    {{ selectedDevice.jumlah }} {{ selectedDevice.satuan }}
                                </p>
                            </div>

                            <div v-if="selectedDevice.serial_number" class="col-span-2">
                                <span class="text-muted-foreground">Serial Number (SN):</span>
                                <p class="font-mono font-bold text-foreground mt-0.5 bg-background p-1.5 rounded border">
                                    {{ selectedDevice.serial_number }}
                                </p>
                            </div>

                            <div v-if="selectedDevice.mac_address">
                                <span class="text-muted-foreground">MAC Address:</span>
                                <p class="font-mono text-foreground mt-0.5">{{ selectedDevice.mac_address }}</p>
                            </div>

                            <div>
                                <span class="text-muted-foreground">Kondisi & Status:</span>
                                <p class="font-semibold text-foreground mt-0.5">
                                    {{ selectedDevice.kondisi }} · {{ selectedDevice.status }}
                                </p>
                            </div>
                        </div>

                        <div v-if="selectedDevice.spesifikasi">
                            <span class="font-semibold text-foreground">Spesifikasi Teknis:</span>
                            <p class="mt-1 rounded-lg border border-border bg-background p-2.5 text-muted-foreground">
                                {{ selectedDevice.spesifikasi }}
                            </p>
                        </div>

                        <div v-if="selectedDevice.lokasi_titik">
                            <span class="font-semibold text-foreground">Lokasi Titik Pasang:</span>
                            <p class="mt-1 text-muted-foreground">
                                {{ selectedDevice.lokasi_titik }}
                            </p>
                        </div>

                        <div v-if="selectedDevice.keterangan">
                            <span class="font-semibold text-foreground">Keterangan Tambahan:</span>
                            <p class="mt-1 rounded-lg border border-border bg-background p-2.5 text-muted-foreground">
                                {{ selectedDevice.keterangan }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end border-t border-border pt-3">
                        <button
                            type="button"
                            class="rounded-xl bg-muted px-4 py-2 text-xs font-semibold text-foreground hover:bg-muted/80 active:scale-95"
                            @click="closeDetail"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
