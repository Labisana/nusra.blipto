<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    ArrowLeft,
    Calendar,
    CalendarClock,
    Camera,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    Filter,
    MapPin,
    Package,
    Phone,
    Printer,
    Radio,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldCheck,
    User,
    UserCheck,
    Users,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Work Order', href: '/work-orders' },
            { title: 'Rekap Kegiatan Teknisi', href: '/work-orders/rekap-kegiatan' },
        ],
    },
});

type Customer = {
    id: number;
    nama_pelanggan: string;
    cid: string | null;
    cabang?: string | null;
    lastmile: string;
    alamat: string | null;
    kontak: string | null;
};

type Technician = {
    id: number;
    name: string;
    email: string;
};

type MaterialLine = {
    item_id: number | '';
    item_name: string;
    quantity: number;
    serial_numbers: string[];
};

type NetworkDetails = {
    bts_bsc_id?: number | null;
    jenis_router?: string | null;
    onu_ont?: string | null;
    odp?: string | null;
    pon_port?: string | null;
    radio_station?: string | null;
    ap_sektor?: string | null;
};

type InstallationReport = {
    id: number;
    actual_finished_at: string | null;
    technical_summary: string | null;
    attachments: string[];
    materials: MaterialLine[];
    network_details?: NetworkDetails | null;
    verification_status: 'PENDING' | 'APPROVED' | 'REJECTED';
    verification_notes: string | null;
    verifier?: { name: string } | null;
    verified_at: string | null;
};

type ActivityItem = {
    id: number;
    uid: string;
    activity_type: string;
    activity_type_label: string;
    activity_type_badge: string;
    detail_kegiatan: string;
    wo_number: string;
    status: string;
    status_label: string;
    badge_class: string;
    scheduled_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    duration_minutes: number | null;
    duration_formatted: string;
    notes: string | null;
    docx_url?: string | null;
    customer: Customer | null;
    assigned_technician: Technician | null;
    team_technicians: Technician[];
    latest_installation_report: InstallationReport | null;
};

type TechnicianPerformance = {
    id: number;
    name: string;
    email: string;
    total_tasks: number;
    completed_tasks: number;
    in_progress_tasks: number;
    completion_rate: number;
    avg_duration: string;
};

const props = defineProps<{
    activities: ActivityItem[];
    kpi: {
        total: number;
        completed: number;
        in_progress: number;
        waiting_verification: number;
        scheduled: number;
        avg_duration_formatted: string;
        total_hours: number;
    };
    technicians: Technician[];
    technicianPerformance: TechnicianPerformance[];
    departmentScope?: string | null;
    filters: {
        period: string;
        date_from: string | null;
        date_to: string | null;
        technician_id: number | null;
        status: string;
        activity_type?: string;
        q: string;
    };
}>();

// Filter States
const period = ref(props.filters.period ?? 'this_month');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const selectedTech = ref(props.filters.technician_id ? String(props.filters.technician_id) : '');
const selectedStatus = ref(props.filters.status ?? 'semua');
const selectedActivityType = ref(props.filters.activity_type ?? 'semua');
const searchQuery = ref(props.filters.q ?? '');

function applyFilters() {
    router.get(
        '/work-orders/rekap-kegiatan',
        {
            period: period.value || undefined,
            date_from: period.value === 'custom' ? dateFrom.value || undefined : undefined,
            date_to: period.value === 'custom' ? dateTo.value || undefined : undefined,
            technician_id: selectedTech.value || undefined,
            status: selectedStatus.value !== 'semua' ? selectedStatus.value : undefined,
            activity_type: selectedActivityType.value !== 'semua' ? selectedActivityType.value : undefined,
            q: searchQuery.value || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function selectPeriod(newPeriod: string) {
    period.value = newPeriod;
    applyFilters();
}

function filterByTechnician(techId: number) {
    if (selectedTech.value === String(techId)) {
        selectedTech.value = '';
    } else {
        selectedTech.value = String(techId);
    }
    applyFilters();
}

function resetFilters() {
    period.value = 'this_month';
    dateFrom.value = '';
    dateTo.value = '';
    selectedTech.value = '';
    selectedStatus.value = 'semua';
    selectedActivityType.value = 'semua';
    searchQuery.value = '';
    applyFilters();
}

function exportCsv() {
    const params = new URLSearchParams();
    if (period.value) params.append('period', period.value);
    if (period.value === 'custom' && dateFrom.value) params.append('date_from', dateFrom.value);
    if (period.value === 'custom' && dateTo.value) params.append('date_to', dateTo.value);
    if (selectedTech.value) params.append('technician_id', selectedTech.value);
    if (selectedStatus.value && selectedStatus.value !== 'semua') params.append('status', selectedStatus.value);
    if (selectedActivityType.value && selectedActivityType.value !== 'semua') params.append('activity_type', selectedActivityType.value);
    if (searchQuery.value) params.append('q', searchQuery.value);

    window.location.href = `/work-orders/rekap-kegiatan/export?${params.toString()}`;
}

function printReport() {
    window.print();
}

// Modal Detail Activity
const selectedActivity = ref<ActivityItem | null>(null);
const showDetailModal = ref(false);
const activePhotoPreview = ref<string | null>(null);

function openDetail(act: ActivityItem) {
    selectedActivity.value = act;
    activePhotoPreview.value = null;
    showDetailModal.value = true;
}

function formatDateTime(val: string | null | undefined): string {
    if (!val) return '-';
    const d = new Date(val);
    if (isNaN(d.getTime())) return val;
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(d);
}

const statusOptions = [
    { value: 'semua', label: 'Semua Status' },
    { value: 'PENDING_SCHEDULE', label: 'Butuh Jadwal' },
    { value: 'SCHEDULED', label: 'Terjadwal' },
    { value: 'IN_PROGRESS', label: 'Sedang Dikerjakan' },
    { value: 'WAITING_VERIFICATION', label: 'Menunggu Verifikasi' },
    { value: 'COMPLETED', label: 'Selesai' },
    { value: 'CANCELLED', label: 'Dibatalkan' },
];

const activityTypeOptions = [
    { value: 'semua', label: 'Semua Jenis Kegiatan' },
    { value: 'WORK_ORDER', label: 'Work Order (Instalasi / Dismantle)' },
    { value: 'PREVENTIVE_BTS', label: 'Preventive BTS/BSC' },
    { value: 'REGULER_VISIT', label: 'Reguler Visit Pelanggan' },
    { value: 'PREVENTIVE_INFRA', label: 'Preventive Infra FO' },
    { value: 'MAINTENANCE', label: 'Maintenance' },
];
</script>

<template>
    <Head title="Rekap Kegiatan Teknisi - Supervisor" />

    <div class="space-y-6 p-4 sm:p-6 lg:p-8">
        <!-- Header Banner (Print Hidden Options) -->
        <div class="flex flex-col gap-4 rounded-3xl border border-border/80 bg-card p-6 shadow-xs sm:flex-row sm:items-center sm:justify-between print:border-none print:shadow-none print:p-0">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-black tracking-tight text-foreground sm:text-2xl">
                        Rekap Kegiatan Teknisi Lapangan
                    </h1>
                    <span class="inline-flex items-center gap-1 rounded-full border border-purple-500/30 bg-purple-500/10 px-2.5 py-0.5 text-[11px] font-extrabold text-purple-700 dark:text-purple-300">
                        <ShieldCheck class="size-3" />
                        Akses Khusus Supervisor (SPV)
                    </span>
                </div>
                <p class="text-xs text-muted-foreground sm:text-sm">
                    Monitoring seluruh kegiatan Work Order, Preventive BTS/BSC, Reguler Visit, Preventive Infra FO, dan Maintenance
                    <template v-if="departmentScope">
                        departemen <span class="font-semibold text-foreground">{{ departmentScope }}</span>.
                    </template>
                    <template v-else>
                        seluruh tim teknis.
                    </template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <Link
                    href="/work-orders"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-2 text-xs font-bold text-foreground hover:bg-muted active:scale-95 transition-all"
                >
                    <ArrowLeft class="size-4" />
                    <span>Daftar Work Order</span>
                </Link>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-2 text-xs font-bold text-foreground hover:bg-muted active:scale-95 transition-all"
                    @click="printReport"
                >
                    <Printer class="size-4" />
                    <span>Cetak</span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:brightness-105 active:scale-95 transition-all"
                    @click="exportCsv"
                >
                    <Download class="size-4" />
                    <span>Ekspor CSV</span>
                </button>
            </div>
        </div>

        <!-- KPI Statistic Cards -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-7">
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between text-muted-foreground">
                    <span class="text-xs font-semibold">Total Tugas</span>
                    <CalendarClock class="size-4" />
                </div>
                <p class="mt-2 text-2xl font-black text-foreground">{{ kpi.total }}</p>
                <span class="text-[10px] text-muted-foreground">Semua kegiatan terpilih</span>
            </div>

            <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-4 shadow-2xs">
                <div class="flex items-center justify-between text-emerald-600 dark:text-emerald-400">
                    <span class="text-xs font-semibold">Selesai</span>
                    <CheckCircle2 class="size-4" />
                </div>
                <p class="mt-2 text-2xl font-black text-emerald-600 dark:text-emerald-400">{{ kpi.completed }}</p>
                <span class="text-[10px] text-emerald-600/80">Kegiatan selesai</span>
            </div>

            <div class="rounded-2xl border border-indigo-500/30 bg-indigo-500/5 p-4 shadow-2xs">
                <div class="flex items-center justify-between text-indigo-600 dark:text-indigo-400">
                    <span class="text-xs font-semibold">Dikerjakan</span>
                    <Wrench class="size-4" />
                </div>
                <p class="mt-2 text-2xl font-black text-indigo-600 dark:text-indigo-400">{{ kpi.in_progress }}</p>
                <span class="text-[10px] text-indigo-600/80">Teknisi di lapangan</span>
            </div>

            <div class="rounded-2xl border border-purple-500/30 bg-purple-500/5 p-4 shadow-2xs">
                <div class="flex items-center justify-between text-purple-600 dark:text-purple-400">
                    <span class="text-xs font-semibold">Verifikasi</span>
                    <ShieldCheck class="size-4" />
                </div>
                <p class="mt-2 text-2xl font-black text-purple-600 dark:text-purple-400">{{ kpi.waiting_verification }}</p>
                <span class="text-[10px] text-purple-600/80">Perlu review SPV</span>
            </div>

            <div class="rounded-2xl border border-blue-500/30 bg-blue-500/5 p-4 shadow-2xs">
                <div class="flex items-center justify-between text-blue-600 dark:text-blue-400">
                    <span class="text-xs font-semibold">Terjadwal</span>
                    <Calendar class="size-4" />
                </div>
                <p class="mt-2 text-2xl font-black text-blue-600 dark:text-blue-400">{{ kpi.scheduled }}</p>
                <span class="text-[10px] text-blue-600/80">Siap dieksekusi</span>
            </div>

            <div class="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 shadow-2xs">
                <div class="flex items-center justify-between text-amber-600 dark:text-amber-400">
                    <span class="text-xs font-semibold">Rata-rata Durasi</span>
                    <Clock class="size-4" />
                </div>
                <p class="mt-2 text-2xl font-black text-amber-600 dark:text-amber-400">{{ kpi.avg_duration_formatted }}</p>
                <span class="text-[10px] text-amber-600/80">Waktu pengerjaan</span>
            </div>

            <div class="rounded-2xl border border-teal-500/30 bg-teal-500/5 p-4 shadow-2xs col-span-2 sm:col-span-1">
                <div class="flex items-center justify-between text-teal-600 dark:text-teal-400">
                    <span class="text-xs font-semibold">Total Jam</span>
                    <Activity class="size-4" />
                </div>
                <p class="mt-2 text-2xl font-black text-teal-600 dark:text-teal-400">{{ kpi.total_hours }} Jam</p>
                <span class="text-[10px] text-teal-600/80">Jam kerja terakumulasi</span>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="space-y-3 rounded-2xl border border-border/80 bg-card p-4 shadow-xs print:hidden">
            <!-- Period Quick Selectors -->
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 pb-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs font-bold text-muted-foreground mr-1">Periode:</span>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                        :class="period === 'today' ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                        @click="selectPeriod('today')"
                    >
                        Hari Ini
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                        :class="period === 'last_7_days' ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                        @click="selectPeriod('last_7_days')"
                    >
                        7 Hari Terakhir
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                        :class="period === 'this_month' ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                        @click="selectPeriod('this_month')"
                    >
                        Bulan Ini
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                        :class="period === 'all' ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                        @click="selectPeriod('all')"
                    >
                        Semua Waktu
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                        :class="period === 'custom' ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-muted/60 text-foreground hover:bg-muted'"
                        @click="period = 'custom'"
                    >
                        Custom Rentang
                    </button>
                </div>

                <button
                    type="button"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-muted-foreground hover:text-foreground"
                    @click="resetFilters"
                >
                    <RotateCcw class="size-3.5" />
                    <span>Reset Filter</span>
                </button>
            </div>

            <!-- Custom date range & filters row -->
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <!-- Search Box -->
                <div class="relative lg:col-span-2">
                    <Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari No. WO/Tiket, pelanggan, BTS, segmen FO..."
                        class="h-10 w-full rounded-xl border border-border bg-background pr-4 pl-9 text-xs font-medium text-foreground placeholder:text-muted-foreground focus:border-[#fb4f00] focus:outline-none"
                        @keydown.enter="applyFilters"
                    />
                </div>

                <!-- Jenis Kegiatan Filter -->
                <div>
                    <select
                        v-model="selectedActivityType"
                        class="h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                        @change="applyFilters"
                    >
                        <option v-for="at in activityTypeOptions" :key="at.value" :value="at.value">
                            {{ at.label }}
                        </option>
                    </select>
                </div>

                <!-- Teknisi Filter -->
                <div>
                    <select
                        v-model="selectedTech"
                        class="h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                        @change="applyFilters"
                    >
                        <option value="">Semua Teknisi (Lead/Tim)</option>
                        <option v-for="t in technicians" :key="t.id" :value="String(t.id)">
                            {{ t.name }}
                        </option>
                    </select>
                </div>

                <!-- Status Filter -->
                <div>
                    <select
                        v-model="selectedStatus"
                        class="h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                        @change="applyFilters"
                    >
                        <option v-for="st in statusOptions" :key="st.value" :value="st.value">
                            {{ st.label }}
                        </option>
                    </select>
                </div>

                <!-- Button Terapkan -->
                <div>
                    <button
                        type="button"
                        class="flex h-10 w-full items-center justify-center gap-1.5 rounded-xl bg-[#fb4f00] px-4 text-xs font-bold text-white shadow-2xs hover:bg-[#e04700] active:scale-95 transition-all"
                        @click="applyFilters"
                    >
                        <Filter class="size-3.5" />
                        <span>Terapkan</span>
                    </button>
                </div>
            </div>

            <!-- Custom date range inputs if selected -->
            <div v-if="period === 'custom'" class="flex flex-wrap items-center gap-2 pt-2 border-t border-border/60">
                <span class="text-xs font-semibold text-muted-foreground">Dari:</span>
                <input
                    v-model="dateFrom"
                    type="date"
                    class="h-9 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                />
                <span class="text-xs font-semibold text-muted-foreground">Sampai:</span>
                <input
                    v-model="dateTo"
                    type="date"
                    class="h-9 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                />
                <button
                    type="button"
                    class="h-9 rounded-xl bg-muted px-3 text-xs font-bold text-foreground hover:bg-muted/80"
                    @click="applyFilters"
                >
                    Pilih Rentang
                </button>
            </div>
        </div>

        <!-- Ringkasan Produktivitas Per Teknisi -->
        <div class="rounded-2xl border border-border/80 bg-card p-5 shadow-xs">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <Users class="size-5 text-[#fb4f00]" />
                    <h2 class="text-base font-bold text-foreground">Produktivitas Teknisi</h2>
                </div>
                <span class="text-xs text-muted-foreground">Klik kartu teknisi untuk memfilter kegiatan</span>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="tp in technicianPerformance"
                    :key="tp.id"
                    class="group relative flex flex-col justify-between rounded-xl border p-4 transition-all cursor-pointer hover:shadow-xs"
                    :class="selectedTech === String(tp.id) ? 'border-[#fb4f00] bg-[#fb4f00]/5 ring-2 ring-[#fb4f00]/20' : 'border-border/70 bg-background/50 hover:border-border'"
                    @click="filterByTechnician(tp.id)"
                >
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-extrabold text-foreground group-hover:text-[#fb4f00] transition-colors">
                                {{ tp.name }}
                            </span>
                            <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground">
                                {{ tp.total_tasks }} Tugas
                            </span>
                        </div>
                        <p class="text-[11px] text-muted-foreground">{{ tp.email }}</p>

                        <!-- Progress Bar Completion -->
                        <div class="mt-3 space-y-1">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="text-muted-foreground">Penyelesaian</span>
                                <span class="font-extrabold text-foreground">{{ tp.completion_rate }}%</span>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :class="tp.completion_rate >= 80 ? 'bg-emerald-500' : (tp.completion_rate >= 50 ? 'bg-amber-500' : 'bg-blue-500')"
                                    :style="{ width: `${tp.completion_rate}%` }"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 flex items-center justify-between border-t border-border/50 pt-2 text-[11px] text-muted-foreground">
                        <span>Selesai: <strong class="text-emerald-600 dark:text-emerald-400">{{ tp.completed_tasks }}</strong></span>
                        <span>Aktif: <strong class="text-indigo-600 dark:text-indigo-400">{{ tp.in_progress_tasks }}</strong></span>
                        <span>Rata2: <strong class="text-foreground">{{ tp.avg_duration }}</strong></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Detail Kegiatan Teknisi -->
        <div class="rounded-2xl border border-border/80 bg-card shadow-xs overflow-hidden">
            <div class="flex items-center justify-between border-b border-border/70 p-4 sm:p-5">
                <div>
                    <h3 class="text-base font-bold text-foreground">Log & Detail Kegiatan Teknisi</h3>
                    <p class="text-xs text-muted-foreground">Menampilkan {{ activities.length }} data kegiatan</p>
                </div>
            </div>

            <div v-if="activities.length === 0" class="flex flex-col items-center justify-center p-12 text-center">
                <AlertCircle class="size-10 text-muted-foreground/60" />
                <h4 class="mt-3 text-sm font-bold text-foreground">Tidak Ada Kegiatan Ditemukan</h4>
                <p class="mt-1 text-xs text-muted-foreground">Coba sesuaikan filter periode atau kata kunci pencarian Anda.</p>
                <button
                    type="button"
                    class="mt-4 rounded-xl border border-border bg-background px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                    @click="resetFilters"
                >
                    Reset Filter
                </button>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-border/80 bg-muted/40 font-bold text-muted-foreground uppercase text-[10px] tracking-wider">
                        <tr>
                            <th class="px-4 py-3">Jenis Kegiatan & Ref</th>
                            <th class="px-4 py-3">Pelanggan / Lokasi</th>
                            <th class="px-4 py-3">Detail Kegiatan</th>
                            <th class="px-4 py-3">Teknisi Pelaksana</th>
                            <th class="px-4 py-3">Status & Durasi</th>
                            <th class="px-4 py-3">Hasil Kegiatan</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr
                            v-for="act in activities"
                            :key="act.uid"
                            class="hover:bg-muted/30 transition-colors"
                        >
                            <!-- Jenis Kegiatan & Ref -->
                            <td class="px-4 py-3.5 align-top">
                                <span
                                    class="inline-block rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide"
                                    :class="act.activity_type_badge"
                                >
                                    {{ act.activity_type_label }}
                                </span>
                                <span class="font-mono font-bold text-foreground block mt-1">{{ act.wo_number }}</span>
                                <span class="text-[11px] text-muted-foreground block mt-0.5">
                                    Jadwal: {{ formatDateTime(act.scheduled_at) }}
                                </span>
                            </td>

                            <!-- Pelanggan / Lokasi -->
                            <td class="px-4 py-3.5 align-top">
                                <div class="font-bold text-foreground">{{ act.customer?.nama_pelanggan ?? '-' }}</div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                    <span v-if="act.customer?.cid" class="font-mono text-[10px] text-muted-foreground">
                                        {{ act.customer.cid }}
                                    </span>
                                    <span
                                        v-if="act.customer?.lastmile"
                                        class="rounded px-1.5 py-0.2 text-[9px] font-extrabold uppercase"
                                        :class="
                                            act.activity_type === 'PREVENTIVE_BTS'
                                                ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30'
                                                : act.activity_type === 'PREVENTIVE_INFRA'
                                                  ? 'bg-teal-500/10 text-teal-700 dark:text-teal-300 border border-teal-500/30'
                                                  : act.activity_type === 'MAINTENANCE'
                                                    ? 'bg-purple-500/10 text-purple-700 dark:text-purple-300 border border-purple-500/30'
                                                    : act.customer?.lastmile === 'WIRELESS'
                                                      ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/30'
                                                      : 'bg-blue-500/10 text-blue-700 dark:text-blue-300 border border-blue-500/30'
                                        "
                                    >
                                        {{ act.customer.lastmile }}
                                    </span>
                                </div>
                                <p v-if="act.customer?.alamat" class="text-[11px] text-muted-foreground line-clamp-1 mt-0.5 max-w-xs">
                                    {{ act.customer.alamat }}
                                </p>
                            </td>

                            <!-- Detail Kegiatan -->
                            <td class="px-4 py-3.5 align-top max-w-xs">
                                <p class="text-xs font-medium text-foreground line-clamp-2 leading-relaxed">
                                    {{ act.detail_kegiatan || '-' }}
                                </p>
                            </td>

                            <!-- Teknisi (Lead + Tim) -->
                            <td class="px-4 py-3.5 align-top">
                                <div v-if="act.assigned_technician" class="flex items-center gap-1 font-bold text-foreground">
                                    <User class="size-3 text-[#fb4f00]" />
                                    <span>{{ act.assigned_technician.name }}</span>
                                    <span class="rounded bg-muted px-1 text-[9px] text-muted-foreground font-semibold">Lead</span>
                                </div>
                                <div v-else class="text-amber-600 dark:text-amber-400 font-semibold text-[11px]">
                                    Belum ditugaskan
                                </div>

                                <!-- Tim Pendamping -->
                                <div v-if="act.team_technicians && act.team_technicians.length > 0" class="mt-1 flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <Users class="size-3 text-blue-500 shrink-0" />
                                    <span class="line-clamp-1">
                                        Tim: {{ act.team_technicians.map(t => t.name).join(', ') }}
                                    </span>
                                </div>
                            </td>

                            <!-- Status & Durasi -->
                            <td class="px-4 py-3.5">
                                <span
                                    class="inline-block rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase"
                                    :class="act.badge_class"
                                >
                                    {{ act.status_label }}
                                </span>
                                <div class="mt-1 text-[11px] text-muted-foreground">
                                    <span v-if="act.duration_formatted !== '-'" class="font-semibold text-foreground flex items-center gap-1">
                                        <Clock class="size-3 text-amber-500" />
                                        {{ act.duration_formatted }}
                                    </span>
                                    <span v-else-if="act.status === 'IN_PROGRESS'" class="text-indigo-600 dark:text-indigo-400 font-medium">
                                        Sedang berjalan...
                                    </span>
                                    <span v-else>-</span>
                                </div>
                            </td>

                            <!-- Laporan Hasil & Material -->
                            <td class="px-4 py-3.5">
                                <div v-if="act.latest_installation_report" class="space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            class="rounded px-1.5 py-0.2 text-[9px] font-bold uppercase"
                                            :class="act.latest_installation_report.verification_status === 'APPROVED' ? 'bg-emerald-500/10 text-emerald-600' : (act.latest_installation_report.verification_status === 'REJECTED' ? 'bg-rose-500/10 text-rose-600' : 'bg-purple-500/10 text-purple-600')"
                                        >
                                            {{ act.latest_installation_report.verification_status }}
                                        </span>
                                        <span v-if="act.latest_installation_report.materials?.length" class="text-[10px] text-muted-foreground">
                                            {{ act.latest_installation_report.materials.length }} Material
                                        </span>
                                        <span v-if="act.latest_installation_report.attachments?.length" class="text-[10px] text-muted-foreground">
                                            {{ act.latest_installation_report.attachments.length }} Foto
                                        </span>
                                    </div>
                                    <p v-if="act.latest_installation_report.technical_summary" class="text-[11px] text-muted-foreground line-clamp-1 max-w-xs">
                                        {{ act.latest_installation_report.technical_summary }}
                                    </p>
                                </div>
                                <span v-else class="text-[11px] text-muted-foreground italic">
                                    Belum ada laporan
                                </span>
                            </td>

                            <!-- Aksi -->
                            <td class="px-4 py-3.5 text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a
                                        v-if="act.docx_url"
                                        :href="act.docx_url"
                                        class="inline-flex items-center gap-1 rounded-lg border border-sky-500/40 bg-sky-500/10 px-2.5 py-1 text-xs font-bold text-sky-700 hover:bg-sky-600 hover:text-white transition-colors dark:text-sky-300"
                                        title="Unduh Dokumen Word (.docx)"
                                    >
                                        <Download class="size-3.5" />
                                        <span>Word</span>
                                    </a>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-bold text-foreground hover:bg-muted active:scale-95 transition-all"
                                        @click="openDetail(act)"
                                    >
                                        <Eye class="size-3.5" />
                                        <span>Detail</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ------------------------------------------------------------- -->
        <!-- MODAL: Detail Lengkap Kegiatan Teknisi (SPV View)             -->
        <!-- ------------------------------------------------------------- -->
        <Teleport to="body">
            <div
                v-if="showDetailModal && selectedActivity"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
            >
                <div class="relative max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-3xl border border-border/80 bg-card p-6 shadow-2xl">
                    <!-- Modal Header -->
                    <div class="flex items-center justify-between border-b border-border/70 pb-4">
                        <div class="flex items-center gap-2.5">
                            <CalendarClock class="size-6 text-[#fb4f00]" />
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase"
                                        :class="selectedActivity.activity_type_badge"
                                    >
                                        {{ selectedActivity.activity_type_label }}
                                    </span>
                                    <h3 class="text-lg font-black text-foreground">{{ selectedActivity.wo_number }}</h3>
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase"
                                        :class="selectedActivity.badge_class"
                                    >
                                        {{ selectedActivity.status_label }}
                                    </span>
                                </div>
                                <p class="text-xs text-muted-foreground mt-0.5">
                                    {{ selectedActivity.customer?.nama_pelanggan }} ({{ selectedActivity.customer?.cid ?? '-' }})
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="rounded-xl p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            @click="showDetailModal = false"
                        >
                            <X class="size-5" />
                        </button>
                    </div>

                    <div class="mt-5 space-y-6">
                        <!-- Ringkasan Detail Kegiatan -->
                        <div class="rounded-2xl border border-border/70 bg-muted/20 p-4 space-y-1.5 text-xs">
                            <h4 class="text-xs font-bold text-foreground uppercase tracking-wider flex items-center gap-1.5">
                                <Activity class="size-4 text-[#fb4f00]" />
                                Detail Kegiatan
                            </h4>
                            <p class="text-xs font-medium text-foreground leading-relaxed">
                                {{ selectedActivity.detail_kegiatan || '-' }}
                            </p>
                        </div>
                        <!-- Tim Teknisi & Timeline Grid -->
                        <div class="grid gap-4 sm:grid-cols-2">
                            <!-- Detail Teknisi -->
                            <div class="rounded-2xl border border-border/70 bg-background/50 p-4 space-y-2">
                                <h4 class="text-xs font-bold text-foreground uppercase tracking-wider flex items-center gap-1.5">
                                    <UserCheck class="size-4 text-[#fb4f00]" />
                                    Penugasan Teknisi
                                </h4>
                                <div class="space-y-1.5 text-xs pt-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-muted-foreground">Teknisi Utama:</span>
                                        <span class="font-extrabold text-foreground">
                                            {{ selectedActivity.assigned_technician?.name ?? 'Belum Ditugaskan' }}
                                        </span>
                                    </div>
                                    <div class="flex items-start justify-between">
                                        <span class="text-muted-foreground">Tim Pendamping:</span>
                                        <span class="text-right font-medium text-foreground">
                                            {{ selectedActivity.team_technicians?.length ? selectedActivity.team_technicians.map(t => t.name).join(', ') : 'Tidak ada' }}
                                        </span>
                                    </div>
                                    <div v-if="selectedActivity.notes" class="rounded-xl bg-muted/50 p-2.5 text-[11px] text-muted-foreground mt-2">
                                        <strong class="text-foreground">Instruksi Kerja SPV:</strong> {{ selectedActivity.notes }}
                                    </div>
                                </div>
                            </div>

                            <!-- Detail Timeline & Durasi -->
                            <div class="rounded-2xl border border-border/70 bg-background/50 p-4 space-y-2">
                                <h4 class="text-xs font-bold text-foreground uppercase tracking-wider flex items-center gap-1.5">
                                    <Clock class="size-4 text-blue-500" />
                                    Waktu & Durasi
                                </h4>
                                <div class="space-y-1.5 text-xs pt-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-muted-foreground">Jadwal:</span>
                                        <span class="font-medium text-foreground">{{ formatDateTime(selectedActivity.scheduled_at) }}</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-muted-foreground">Mulai Pengerjaan:</span>
                                        <span class="font-medium text-foreground">{{ formatDateTime(selectedActivity.started_at) }}</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-muted-foreground">Selesai / Lapor:</span>
                                        <span class="font-medium text-foreground">{{ formatDateTime(selectedActivity.completed_at ?? selectedActivity.latest_installation_report?.actual_finished_at) }}</span>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border/50 pt-1.5 font-bold">
                                        <span class="text-foreground">Total Durasi Pengerjaan:</span>
                                        <span class="text-[#fb4f00]">{{ selectedActivity.duration_formatted }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Data Pelanggan & Lokasi -->
                        <div class="rounded-2xl border border-border/70 bg-background/50 p-4 space-y-2 text-xs">
                            <h4 class="text-xs font-bold text-foreground uppercase tracking-wider flex items-center gap-1.5">
                                <MapPin class="size-4 text-emerald-600" />
                                Lokasi & Objek Kegiatan
                            </h4>
                            <div class="grid gap-2 sm:grid-cols-2 pt-1">
                                <div>
                                    <span class="text-muted-foreground">Alamat:</span>
                                    <p class="font-medium text-foreground mt-0.5">{{ selectedActivity.customer?.alamat ?? '-' }}</p>
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-muted-foreground">Kontak:</span>
                                        <span class="font-medium text-foreground">{{ selectedActivity.customer?.kontak ?? '-' }}</span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-muted-foreground">Tipe Lastmile:</span>
                                        <span class="font-extrabold text-foreground uppercase">{{ selectedActivity.customer?.lastmile ?? 'FO' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Detail Laporan Hasil Instalasi -->
                        <div v-if="selectedActivity.latest_installation_report" class="space-y-4 rounded-2xl border border-border/80 bg-muted/20 p-4">
                            <div class="flex items-center justify-between border-b border-border/60 pb-3">
                                <div class="flex items-center gap-2">
                                    <CheckCircle2 class="size-5 text-emerald-600" />
                                    <h4 class="text-sm font-bold text-foreground">Laporan Hasil Kegiatan</h4>
                                </div>
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase"
                                    :class="selectedActivity.latest_installation_report.verification_status === 'APPROVED' ? 'bg-emerald-500/10 text-emerald-600 border border-emerald-500/30' : (selectedActivity.latest_installation_report.verification_status === 'REJECTED' ? 'bg-rose-500/10 text-rose-600 border border-rose-500/30' : 'bg-purple-500/10 text-purple-600 border border-purple-500/30')"
                                >
                                    Status Verifikasi: {{ selectedActivity.latest_installation_report.verification_status }}
                                </span>
                            </div>

                            <!-- Ringkasan Teknis -->
                            <div v-if="selectedActivity.latest_installation_report.technical_summary">
                                <label class="text-[11px] font-bold text-muted-foreground">Ringkasan Teknis Lapangan:</label>
                                <p class="mt-1 rounded-xl bg-background p-3 text-xs text-foreground border border-border/60">
                                    {{ selectedActivity.latest_installation_report.technical_summary }}
                                </p>
                            </div>

                            <!-- Detail Perangkat Jaringan (Sesuai FO / Wireless) -->
                            <div v-if="selectedActivity.latest_installation_report.network_details" class="space-y-2">
                                <label class="text-[11px] font-bold text-muted-foreground">Detail Konfigurasi Jaringan Terpasang:</label>
                                <div class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-3">
                                    <div class="rounded-xl border border-border/60 bg-background p-2.5">
                                        <span class="text-[10px] text-muted-foreground block">Jenis Router:</span>
                                        <span class="font-bold text-foreground">{{ selectedActivity.latest_installation_report.network_details.jenis_router || '-' }}</span>
                                    </div>

                                    <!-- FO items -->
                                    <template v-if="(selectedActivity.customer?.lastmile ?? 'FO') === 'FO'">
                                        <div class="rounded-xl border border-border/60 bg-background p-2.5">
                                            <span class="text-[10px] text-muted-foreground block">ONU / ONT:</span>
                                            <span class="font-bold text-foreground">{{ selectedActivity.latest_installation_report.network_details.onu_ont || '-' }}</span>
                                        </div>
                                        <div class="rounded-xl border border-border/60 bg-background p-2.5">
                                            <span class="text-[10px] text-muted-foreground block">ODP:</span>
                                            <span class="font-bold text-foreground">{{ selectedActivity.latest_installation_report.network_details.odp || '-' }}</span>
                                        </div>
                                        <div class="rounded-xl border border-border/60 bg-background p-2.5">
                                            <span class="text-[10px] text-muted-foreground block">PON Port:</span>
                                            <span class="font-bold text-foreground">{{ selectedActivity.latest_installation_report.network_details.pon_port || '-' }}</span>
                                        </div>
                                    </template>

                                    <!-- Wireless items -->
                                    <template v-else>
                                        <div class="rounded-xl border border-border/60 bg-background p-2.5">
                                            <span class="text-[10px] text-muted-foreground block">Radio Station:</span>
                                            <span class="font-bold text-foreground">{{ selectedActivity.latest_installation_report.network_details.radio_station || '-' }}</span>
                                        </div>
                                        <div class="rounded-xl border border-border/60 bg-background p-2.5">
                                            <span class="text-[10px] text-muted-foreground block">AP Sektor:</span>
                                            <span class="font-bold text-foreground">{{ selectedActivity.latest_installation_report.network_details.ap_sektor || '-' }}</span>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Material / Perangkat Terpasang -->
                            <div v-if="selectedActivity.latest_installation_report.materials?.length" class="space-y-2">
                                <label class="text-[11px] font-bold text-muted-foreground flex items-center gap-1">
                                    <Package class="size-3.5 text-emerald-600" />
                                    Perangkat & Material Digunakan:
                                </label>
                                <div class="space-y-1.5">
                                    <div
                                        v-for="(mat, mIdx) in selectedActivity.latest_installation_report.materials"
                                        :key="mIdx"
                                        class="rounded-xl border border-border/60 bg-background p-2.5 text-xs"
                                    >
                                        <div class="flex items-center justify-between">
                                            <span class="font-bold text-foreground">{{ mat.item_name }}</span>
                                            <span class="rounded bg-muted px-2 py-0.5 text-[11px] font-bold text-foreground">
                                                Qty: {{ mat.quantity }}
                                            </span>
                                        </div>
                                        <div v-if="mat.serial_numbers && mat.serial_numbers.length > 0" class="mt-1 pt-1 border-t border-border/40">
                                            <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400 block">
                                                Nomor Seri Terdaftar (SN):
                                            </span>
                                            <span class="font-mono text-[11px] text-foreground">
                                                {{ mat.serial_numbers.join(', ') }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Foto Bukti Lapangan -->
                            <div v-if="selectedActivity.latest_installation_report.attachments?.length" class="space-y-2">
                                <label class="text-[11px] font-bold text-muted-foreground flex items-center gap-1">
                                    <Camera class="size-3.5 text-blue-500" />
                                    Foto Bukti Dokumentasi Instalasi:
                                </label>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-for="(photo, phIdx) in selectedActivity.latest_installation_report.attachments"
                                        :key="phIdx"
                                        type="button"
                                        class="relative size-20 overflow-hidden rounded-xl border border-border hover:opacity-90 active:scale-95 transition-all"
                                        @click="activePhotoPreview = photo"
                                    >
                                        <img :src="photo" alt="Bukti" class="h-full w-full object-cover" />
                                    </button>
                                </div>
                            </div>

                            <!-- Verifikasi SPV -->
                            <div v-if="selectedActivity.latest_installation_report.verification_notes || selectedActivity.latest_installation_report.verifier" class="rounded-xl bg-purple-500/10 border border-purple-500/30 p-3 text-xs">
                                <div class="flex items-center justify-between font-bold text-purple-700 dark:text-purple-300">
                                    <span>Catatan Evaluasi / Verifikasi Supervisor:</span>
                                    <span v-if="selectedActivity.latest_installation_report.verifier">
                                        Oleh: {{ selectedActivity.latest_installation_report.verifier.name }}
                                    </span>
                                </div>
                                <p v-if="selectedActivity.latest_installation_report.verification_notes" class="mt-1 text-purple-950 dark:text-purple-200">
                                    {{ selectedActivity.latest_installation_report.verification_notes }}
                                </p>
                            </div>
                        </div>

                        <div v-else class="rounded-2xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Teknisi belum mengunggah laporan hasil instalasi untuk pekerjaan ini.
                        </div>
                    </div>

                    <!-- Modal Actions -->
                    <div class="mt-6 flex items-center justify-between gap-2 border-t border-border/70 pt-4">
                        <a
                            v-if="selectedActivity.docx_url"
                            :href="selectedActivity.docx_url"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-500"
                        >
                            <Download class="size-4" />
                            <span>Unduh Word (.docx)</span>
                        </a>
                        <span v-else></span>
                        <button
                            type="button"
                            class="rounded-xl bg-[#fb4f00] px-5 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#e04700]"
                            @click="showDetailModal = false"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Preview Modal Foto Fullscreen -->
        <Teleport to="body">
            <div
                v-if="activePhotoPreview"
                class="fixed inset-0 z-60 flex items-center justify-center bg-black/90 p-4"
                @click="activePhotoPreview = null"
            >
                <div class="relative max-h-[90vh] max-w-[90vw]" @click.stop>
                    <button
                        type="button"
                        class="absolute -top-10 right-0 text-white hover:text-rose-400"
                        @click="activePhotoPreview = null"
                    >
                        <X class="size-6" />
                    </button>
                    <img :src="activePhotoPreview" alt="Foto Bukti Full" class="max-h-[85vh] max-w-[90vw] rounded-xl object-contain shadow-2xl" />
                </div>
            </div>
        </Teleport>
    </div>
</template>
