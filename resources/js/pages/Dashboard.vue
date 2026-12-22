<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    ArrowDownToLine,
    ArrowRight,
    ArrowUpFromLine,
    Boxes,
    Cable,
    Calendar,
    CalendarClock,
    CheckCircle2,
    ChevronRight,
    ClipboardList,
    Clock,
    FileSpreadsheet,
    HardDrive,
    Package,
    Plus,
    RadioTower,
    ShieldAlert,
    ShieldCheck,
    TriangleAlert,
    User,
    Users,
    Wifi,
    Wrench,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useRole } from '@/composables/useRole';
import { dashboard } from '@/routes';
import type { ReportRow } from '@/types/inventory';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard Operasional',
                href: dashboard(),
            },
        ],
    },
});

const props = defineProps<{
    stats: {
        incoming_this_month: number;
        outgoing_this_month: number;
        total_remaining: number;
        active_customers: number;
        pending_approvals?: number;
        total_work_orders?: number;
        active_operations?: number;
        pending_continuation_wo?: number;
        waiting_verification_wo?: number;
        total_devices?: number;
        my_tasks_count?: number;
    };
    woStats?: {
        total: number;
        pending_schedule: number;
        scheduled: number;
        in_progress: number;
        pending_continuation: number;
        waiting_verification: number;
        completed: number;
        preventive_scheduled?: number;
        preventive_in_progress?: number;
        active_preventives?: number;
        active_operations: number;
        my_tasks_count: number;
    };
    recentWorkOrders?: any[];
    customerOverview?: {
        total: number;
        active: number;
        pending_installation: number;
        fo_count: number;
        wireless_count: number;
        manage_service_count: number;
        non_manage_service_count: number;
        total_bts: number;
        active_bts: number;
    };
    deviceOverview?: {
        total_devices: number;
        active_devices: number;
        passive_devices: number;
        recent_installed: any[];
    };
    actionAlerts?: {
        pending_approvals: number;
        waiting_verifications: number;
        pending_continuations: number;
        my_active_tasks: number;
    };
    recentActivities?: any[];
    recentIncoming: ReportRow[];
    recentOutgoing: ReportRow[];
    lowStock: { item: string; stock: number; min: number; type: string }[];
    technicianSchedules?: Array<{
        id: number;
        name: string;
        email: string;
        role_label: string;
        active_schedules_count: number;
        schedules: Array<any>;
    }>;
    mySchedules?: Array<any>;
    myMetrics?: {
        work_orders: number;
        work_orders_in_progress: number;
        work_orders_scheduled: number;
        preventive_infra: number;
        preventive_infra_in_progress: number;
        preventive_infra_scheduled: number;
        preventive_bts: number;
        preventive_bts_in_progress: number;
        preventive_bts_scheduled: number;
        regular_visit: number;
        regular_visit_in_progress: number;
        regular_visit_scheduled: number;
    };
}>();

const { roleLabel, role, canViewReports, canManage, canApprove, isTeknisi } = useRole();

const currentDate = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
}).format(new Date());

// Tab selector for recent movements
const movementTab = ref<'incoming' | 'outgoing'>('incoming');

// Tab & Filter selector for technician work order & reguler activity schedules
const scheduleViewTab = ref<'schedules' | 'recent'>('schedules');
const selectedTechScheduleFilter = ref<number | 'all'>('all');
const scheduleTypeFilter = ref<'all' | 'work_order' | 'preventive'>('all');
const scheduleStatusFilter = ref<'all' | 'IN_PROGRESS'>('all');

const activeTechnicians = computed(() => {
    return props.technicianSchedules ?? [];
});

const allAssignedSchedules = computed(() => {
    const list: any[] = [];
    for (const tech of activeTechnicians.value) {
        for (const s of tech.schedules) {
            list.push({
                ...s,
                technician_id: tech.id,
                technician_name: tech.name,
                technician_email: tech.email,
                technician_role: tech.role_label,
            });
        }
    }
    return list.sort((a, b) => {
        const pa = a.sort_priority ?? 2;
        const pb = b.sort_priority ?? 2;
        if (pa !== pb) return pa - pb;
        return (a.sort_timestamp ?? Number.MAX_SAFE_INTEGER) - (b.sort_timestamp ?? Number.MAX_SAFE_INTEGER);
    });
});

const baseSchedules = computed(() => {
    return isTeknisi.value ? (props.mySchedules ?? []) : allAssignedSchedules.value;
});

const inProgressSchedulesCount = computed(() => {
    return baseSchedules.value.filter((s) => s.status === 'IN_PROGRESS').length;
});

const displayedSchedules = computed(() => {
    let list = baseSchedules.value;

    if (!isTeknisi.value && selectedTechScheduleFilter.value !== 'all') {
        const targetId = selectedTechScheduleFilter.value;
        list = list.filter(
            (s) => s.technician_id === targetId || (Array.isArray(s.team_technician_ids) && s.team_technician_ids.includes(targetId))
        );
    }

    if (scheduleTypeFilter.value !== 'all') {
        list = list.filter((s) => s.source === scheduleTypeFilter.value);
    }

    if (scheduleStatusFilter.value === 'IN_PROGRESS') {
        list = list.filter((s) => s.status === 'IN_PROGRESS');
    }

    return list;
});

// Primary KPI Cards (5 cards for Teknisi, 6 cards for SPV/Manager/Admin)
const mainMetrics = computed(() => {
    if (isTeknisi.value) {
        return [
            {
                label: 'Pelanggan Aktif',
                value: (props.customerOverview?.active ?? props.stats.active_customers ?? 0).toLocaleString('id-ID'),
                detail: `${props.customerOverview?.fo_count ?? 0} FO • ${props.customerOverview?.wireless_count ?? 0} Wireless`,
                icon: Users,
                href: '/pelanggan',
                badge: 'Pelanggan',
                tone: 'text-purple-600 bg-purple-500/10 border-purple-500/20 dark:text-purple-400',
                gradient: 'from-purple-500/15 to-transparent',
            },
            {
                label: 'Work Order Saya',
                value: (props.myMetrics?.work_orders ?? 0).toLocaleString('id-ID'),
                detail: `${props.myMetrics?.work_orders_in_progress ?? 0} dikerjakan • ${props.myMetrics?.work_orders_scheduled ?? 0} terjadwal`,
                icon: Wrench,
                href: '/work-orders?my_tasks=true',
                badge: 'Work Order',
                tone: 'text-indigo-600 bg-indigo-500/10 border-indigo-500/20 dark:text-indigo-400',
                gradient: 'from-indigo-500/15 to-transparent',
            },
            {
                label: 'Preventive Infra',
                value: (props.myMetrics?.preventive_infra ?? 0).toLocaleString('id-ID'),
                detail: `${props.myMetrics?.preventive_infra_in_progress ?? 0} dikerjakan • ${props.myMetrics?.preventive_infra_scheduled ?? 0} terjadwal`,
                icon: Cable,
                href: '/work-orders/reguler-activity?tab=infra',
                badge: 'Infra FO',
                tone: 'text-sky-600 bg-sky-500/10 border-sky-500/20 dark:text-sky-400',
                gradient: 'from-sky-500/15 to-transparent',
            },
            {
                label: 'Preventive BTS/BSC',
                value: (props.myMetrics?.preventive_bts ?? 0).toLocaleString('id-ID'),
                detail: `${props.myMetrics?.preventive_bts_in_progress ?? 0} dikerjakan • ${props.myMetrics?.preventive_bts_scheduled ?? 0} terjadwal`,
                icon: RadioTower,
                href: '/work-orders/reguler-activity?tab=bts',
                badge: 'BTS/BSC',
                tone: 'text-[#fb4f00] bg-[#fb4f00]/10 border-[#fb4f00]/20',
                gradient: 'from-[#fb4f00]/15 to-transparent',
            },
            {
                label: 'Reguler Visit',
                value: (props.myMetrics?.regular_visit ?? 0).toLocaleString('id-ID'),
                detail: `${props.myMetrics?.regular_visit_in_progress ?? 0} dikerjakan • ${props.myMetrics?.regular_visit_scheduled ?? 0} terjadwal`,
                icon: CalendarClock,
                href: '/work-orders/reguler-activity?tab=customers',
                badge: 'Visit',
                tone: 'text-emerald-600 bg-emerald-500/10 border-emerald-500/20 dark:text-emerald-400',
                gradient: 'from-emerald-500/15 to-transparent',
            },
        ];
    }

    return [
        {
            label: 'Operasi Lapangan Berjalan',
            value: (props.woStats?.active_operations ?? props.stats.active_operations ?? 0).toLocaleString('id-ID'),
            detail: `${(props.woStats?.in_progress ?? 0) + (props.woStats?.preventive_in_progress ?? 0)} dikerjakan • ${props.woStats?.active_preventives ?? 0} reguler`,
            icon: Wrench,
            href: '/work-orders',
            badge: 'Operasional',
            tone: 'text-indigo-600 bg-indigo-500/10 border-indigo-500/20 dark:text-indigo-400',
            gradient: 'from-indigo-500/15 to-transparent',
        },
        {
            label: 'Pelanggan Aktif',
            value: (props.customerOverview?.active ?? props.stats.active_customers ?? 0).toLocaleString('id-ID'),
            detail: `${props.customerOverview?.fo_count ?? 0} FO • ${props.customerOverview?.wireless_count ?? 0} Wireless`,
            icon: Users,
            href: '/pelanggan',
            badge: 'Pelanggan',
            tone: 'text-purple-600 bg-purple-500/10 border-purple-500/20 dark:text-purple-400',
            gradient: 'from-purple-500/15 to-transparent',
        },
        {
            label: 'Perangkat di Pelanggan',
            value: (props.deviceOverview?.total_devices ?? props.stats.total_devices ?? 0).toLocaleString('id-ID'),
            detail: `${props.deviceOverview?.active_devices ?? 0} Aktif • ${props.deviceOverview?.passive_devices ?? 0} Pasif`,
            icon: HardDrive,
            href: canManage.value ? '/rekap-perangkat' : '/pelanggan',
            badge: 'Perangkat',
            tone: 'text-teal-600 bg-teal-500/10 border-teal-500/20 dark:text-teal-400',
            gradient: 'from-teal-500/15 to-transparent',
        },
        {
            label: 'Total Stok Tersedia',
            value: props.stats.total_remaining.toLocaleString('id-ID'),
            detail: `${props.lowStock.length} barang menipis`,
            icon: Boxes,
            href: '/stok',
            badge: 'Gudang',
            tone: 'text-sky-600 bg-sky-500/10 border-sky-500/20 dark:text-sky-400',
            gradient: 'from-sky-500/15 to-transparent',
        },
        {
            label: 'Barang Masuk (Bulan Ini)',
            value: props.stats.incoming_this_month.toLocaleString('id-ID'),
            detail: 'Total transaksi inflow',
            icon: ArrowDownToLine,
            href: '/barang-masuk',
            badge: 'Inflow',
            tone: 'text-emerald-600 bg-emerald-500/10 border-emerald-500/20 dark:text-emerald-400',
            gradient: 'from-emerald-500/15 to-transparent',
        },
        {
            label: 'Barang Keluar (Bulan Ini)',
            value: props.stats.outgoing_this_month.toLocaleString('id-ID'),
            detail: 'Total transaksi outflow',
            icon: ArrowUpFromLine,
            href: '/barang-keluar',
            badge: 'Outflow',
            tone: 'text-[#fb4f00] bg-[#fb4f00]/10 border-[#fb4f00]/20',
            gradient: 'from-[#fb4f00]/15 to-transparent',
        },
    ];
});

function formatDateTime(val: string | null | undefined): string {
    if (!val) return '-';
    return new Date(val).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function formatDateOnly(val: string | null | undefined): string {
    if (!val) return '-';
    return new Date(val).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function woStatusBadge(status: string) {
    switch (status) {
        case 'PENDING_SCHEDULE':
            return { label: 'Menunggu Jadwal', class: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/20' };
        case 'SCHEDULED':
            return { label: 'Terjadwal', class: 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border-blue-500/20' };
        case 'IN_PROGRESS':
            return { label: 'Sedang Dikerjakan', class: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border-indigo-500/20' };
        case 'PENDING_CONTINUATION':
            return { label: 'Lanjut Besok', class: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/20' };
        case 'WAITING_VERIFICATION':
            return { label: 'Menunggu Verifikasi', class: 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border-purple-500/20' };
        case 'REVISION_NEEDED':
            return { label: 'Perlu Revisi', class: 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/20' };
        case 'COMPLETED':
            return { label: 'Selesai', class: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' };
        default:
            return { label: status, class: 'bg-zinc-500/15 text-zinc-600 dark:text-zinc-400 border-zinc-500/20' };
    }
}
</script>

<template>
    <Head title="Dashboard Operasional & Inventaris" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <!-- Hero Banner with BLiP Accent -->
        <div class="relative overflow-hidden rounded-2xl border border-border/70 bg-card p-6 shadow-sm">
            <!-- Decorative BLiP Ambient Glow -->
            <div class="pointer-events-none absolute -top-16 -right-16 h-64 w-64 rounded-full bg-gradient-to-br from-[#fb4f00]/20 via-indigo-500/15 to-transparent blur-3xl dark:from-[#fb4f00]/25"></div>
            <div class="pointer-events-none absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-[#fb4f00] via-orange-400 to-indigo-500"></div>

            <div class="relative z-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-2.5 py-0.5 text-xs font-bold text-[#fb4f00]">
                            <span class="size-1.5 animate-pulse rounded-full bg-[#fb4f00]"></span>
                            BLiP Nusra Operational Hub
                        </span>
                        <span class="text-xs text-muted-foreground">{{ currentDate }}</span>
                        <span class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-foreground">
                            Role: {{ roleLabel }}
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-foreground md:text-3xl">
                        Dashboard Operasional & Inventaris
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Pusat kendali terintegrasi instalasi pelanggan, jadwal teknisi lapangan, alur perangkat aktif/pasif, dan inventaris gudang BLiP Nusra.
                    </p>
                </div>

                <!-- Quick Action Buttons -->
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        v-if="canManage"
                        href="/work-orders"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 px-3.5 py-2 text-xs font-bold text-white shadow-xs transition-all hover:brightness-105 active:scale-95"
                    >
                        <ClipboardList class="size-4" />
                        <span>Work Order</span>
                    </Link>
                    <Link
                        href="/barang-masuk"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-3.5 py-2 text-xs font-bold text-white shadow-xs transition-all hover:brightness-105 active:scale-95"
                    >
                        <ArrowDownToLine class="size-4" />
                        <span>Barang Masuk</span>
                    </Link>
                    <Link
                        href="/barang-keluar"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-3.5 py-2 text-xs font-bold text-white shadow-xs shadow-[#fb4f00]/20 transition-all hover:brightness-105 active:scale-95"
                    >
                        <ArrowUpFromLine class="size-4" />
                        <span>Barang Keluar</span>
                    </Link>
                    <Link
                        href="/stok"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-bold text-foreground transition-all hover:border-[#fb4f00]/40 hover:bg-[#fb4f00]/5 active:scale-95"
                    >
                        <Boxes class="size-4 text-[#fb4f00]" />
                        <span>Stok</span>
                    </Link>
                    <Link
                        href="/pelanggan"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-bold text-foreground transition-all hover:border-[#fb4f00]/40 hover:bg-[#fb4f00]/5 active:scale-95"
                    >
                        <Users class="size-4 text-purple-500" />
                        <span>Pelanggan</span>
                    </Link>
                    <Link
                        v-if="canViewReports"
                        href="/laporan"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-semibold text-muted-foreground transition-all hover:border-foreground/30 hover:text-foreground active:scale-95"
                    >
                        <FileSpreadsheet class="size-4" />
                        <span>Laporan</span>
                    </Link>
                </div>
            </div>
        </div>

        <!-- Action Alerts Banner Hub -->
        <div v-if="(actionAlerts?.pending_approvals || 0) > 0 || (actionAlerts?.waiting_verifications || 0) > 0 || (actionAlerts?.pending_continuations || 0) > 0 || (isTeknisi && (actionAlerts?.my_active_tasks || 0) > 0)" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <!-- 1. Pending Approvals (SPV / Manager) -->
            <div
                v-if="canApprove && (actionAlerts?.pending_approvals || 0) > 0"
                class="flex items-center justify-between gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 shadow-2xs"
            >
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-400">
                        <Clock class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-xs font-bold text-foreground">
                            {{ actionAlerts?.pending_approvals }} Transaksi Pending Approval
                        </h3>
                        <p class="text-[11px] text-muted-foreground">
                            Mutasi gudang teknisi menunggu persetujuan
                        </p>
                    </div>
                </div>
                <Link
                    href="/persetujuan"
                    class="inline-flex shrink-0 items-center gap-1 rounded-xl bg-amber-500 px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-amber-600 active:scale-95"
                >
                    <span>Tinjau</span>
                    <ChevronRight class="size-3.5" />
                </Link>
            </div>

            <!-- 2. Waiting WO Verifications (SPV / Manager) -->
            <div
                v-if="canApprove && (actionAlerts?.waiting_verifications || 0) > 0"
                class="flex items-center justify-between gap-3 rounded-2xl border border-purple-500/40 bg-purple-500/10 p-4 shadow-2xs"
            >
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-purple-500/20 text-purple-600 dark:text-purple-400">
                        <ShieldCheck class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-xs font-bold text-foreground">
                            {{ actionAlerts?.waiting_verifications }} Laporan WO Menunggu Verifikasi
                        </h3>
                        <p class="text-[11px] text-muted-foreground">
                            Hasil instalasi lapangan siap diverifikasi
                        </p>
                    </div>
                </div>
                <Link
                    href="/work-orders?status=WAITING_VERIFICATION"
                    class="inline-flex shrink-0 items-center gap-1 rounded-xl bg-purple-600 px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-purple-700 active:scale-95"
                >
                    <span>Verifikasi</span>
                    <ChevronRight class="size-3.5" />
                </Link>
            </div>

            <!-- 3. Pending Continuation Notice (SPV / Manager) -->
            <div
                v-if="canManage && (actionAlerts?.pending_continuations || 0) > 0"
                class="flex items-center justify-between gap-3 rounded-2xl border border-orange-500/40 bg-orange-500/10 p-4 shadow-2xs"
            >
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-orange-500/20 text-orange-600 dark:text-orange-400">
                        <CalendarClock class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-xs font-bold text-foreground">
                            {{ actionAlerts?.pending_continuations }} WO Dilanjutkan Besok
                        </h3>
                        <p class="text-[11px] text-muted-foreground">
                            Pekerjaan tertunda memerlukan konfirmasi SPV
                        </p>
                    </div>
                </div>
                <Link
                    href="/work-orders?status=PENDING_CONTINUATION"
                    class="inline-flex shrink-0 items-center gap-1 rounded-xl bg-[#fb4f00] px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-[#ff6b26] active:scale-95"
                >
                    <span>Ketahui</span>
                    <ChevronRight class="size-3.5" />
                </Link>
            </div>

            <!-- 4. Technician Active Tasks Alert -->
            <div
                v-if="isTeknisi && (actionAlerts?.my_active_tasks || 0) > 0"
                class="flex items-center justify-between gap-3 rounded-2xl border border-indigo-500/40 bg-indigo-500/10 p-4 shadow-2xs sm:col-span-2 lg:col-span-1"
            >
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-indigo-500/20 text-indigo-600 dark:text-indigo-400">
                        <Wrench class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-xs font-bold text-foreground">
                            {{ actionAlerts?.my_active_tasks }} Jadwal & Tugas Aktif Anda
                        </h3>
                        <p class="text-[11px] text-muted-foreground">
                            Work Order & Reguler Activity yang ditugaskan SPV kepada Anda
                        </p>
                    </div>
                </div>
                <Link
                    href="/work-orders?my_tasks=true"
                    class="inline-flex shrink-0 items-center gap-1 rounded-xl bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-indigo-700 active:scale-95"
                >
                    <span>Tugas Saya</span>
                    <ChevronRight class="size-3.5" />
                </Link>
            </div>
        </div>

        <!-- Primary Metric Cards -->
        <div :class="['grid gap-4 sm:grid-cols-2 lg:grid-cols-3', isTeknisi ? 'xl:grid-cols-5' : 'xl:grid-cols-6']">
            <Link
                v-for="m in mainMetrics"
                :key="m.label"
                :href="m.href"
                class="group relative block overflow-hidden rounded-2xl border border-border/80 bg-card p-4 shadow-2xs transition-all duration-200 hover:-translate-y-0.5 hover:border-[#fb4f00]/40 hover:shadow-md active:scale-95"
            >
                <div :class="['pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r', m.gradient]"></div>
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-semibold text-muted-foreground">{{ m.label }}</span>
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-foreground">{{ m.value }}</p>
                    </div>
                    <div :class="['rounded-xl border p-2 transition-transform duration-200 group-hover:scale-110', m.tone]">
                        <component :is="m.icon" class="size-4" />
                    </div>
                </div>
                <div class="mt-3 flex items-center justify-between border-t border-border/40 pt-2 text-[11px] text-muted-foreground">
                    <span class="truncate font-medium">{{ m.detail }}</span>
                    <span class="text-xs font-bold text-[#fb4f00] opacity-0 transition-opacity group-hover:opacity-100">&rarr;</span>
                </div>
            </Link>
        </div>

        <!-- Work Order Operations Pipeline & Recent Tasks -->
        <div class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-xs">
            <div class="flex flex-col gap-3 border-b border-border/70 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                <div class="flex items-center gap-2.5">
                    <div class="rounded-xl bg-indigo-500/10 p-2 text-indigo-600 dark:text-indigo-400">
                        <ClipboardList class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-foreground">Pipeline Work Order & Lapangan</h2>
                        <p class="text-xs text-muted-foreground">
                            Pantau pergerakan jadwal instalasi, tugas aktif teknisi, dan verifikasi penyelesaian.
                        </p>
                    </div>
                </div>
                <Link
                    href="/work-orders"
                    class="group inline-flex items-center gap-1.5 text-xs font-bold text-[#fb4f00] hover:underline"
                >
                    <span>Buka Semua Work Order</span>
                    <ArrowRight class="size-3.5 transition-transform group-hover:translate-x-0.5" />
                </Link>
            </div>

            <!-- Pipeline Status Mini Cards -->
            <div class="grid grid-cols-2 divide-y divide-border/60 border-b border-border/60 sm:grid-cols-3 sm:divide-y-0 sm:divide-x lg:grid-cols-6">
                <Link
                    href="/work-orders?status=PENDING_SCHEDULE"
                    class="flex flex-col p-4 transition-colors hover:bg-muted/40"
                >
                    <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">Butuh Jadwal</span>
                    <span class="mt-1 text-xl font-extrabold text-foreground">{{ woStats?.pending_schedule ?? 0 }}</span>
                    <span class="text-[10px] text-muted-foreground">Antrean awal</span>
                </Link>

                <Link
                    href="/work-orders?status=SCHEDULED"
                    class="flex flex-col p-4 transition-colors hover:bg-muted/40"
                >
                    <span class="text-xs font-semibold text-blue-600 dark:text-blue-400">Terjadwal</span>
                    <span class="mt-1 text-xl font-extrabold text-foreground">{{ (woStats?.scheduled ?? 0) + (woStats?.preventive_scheduled ?? 0) }}</span>
                    <span class="text-[10px] text-muted-foreground">
                        {{ woStats?.scheduled ?? 0 }} WO • {{ woStats?.preventive_scheduled ?? 0 }} Reguler
                    </span>
                </Link>

                <Link
                    href="/work-orders?status=IN_PROGRESS"
                    class="flex flex-col p-4 transition-colors hover:bg-muted/40"
                >
                    <span class="text-xs font-semibold text-indigo-600 dark:text-indigo-400">Sedang Dikerjakan</span>
                    <span class="mt-1 text-xl font-extrabold text-foreground">{{ (woStats?.in_progress ?? 0) + (woStats?.preventive_in_progress ?? 0) }}</span>
                    <span class="text-[10px] text-muted-foreground">
                        {{ woStats?.in_progress ?? 0 }} WO • {{ woStats?.preventive_in_progress ?? 0 }} Reguler
                    </span>
                </Link>

                <Link
                    href="/work-orders?status=PENDING_CONTINUATION"
                    class="flex flex-col p-4 transition-colors hover:bg-muted/40"
                >
                    <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">Lanjut Besok</span>
                    <span class="mt-1 text-xl font-extrabold text-amber-600 dark:text-amber-400">{{ woStats?.pending_continuation ?? 0 }}</span>
                    <span class="text-[10px] text-muted-foreground">Tertunda hari ini</span>
                </Link>

                <Link
                    href="/work-orders?status=WAITING_VERIFICATION"
                    class="flex flex-col p-4 transition-colors hover:bg-muted/40"
                >
                    <span class="text-xs font-semibold text-purple-600 dark:text-purple-400">Verifikasi</span>
                    <span class="mt-1 text-xl font-extrabold text-foreground">{{ woStats?.waiting_verification ?? 0 }}</span>
                    <span class="text-[10px] text-muted-foreground">Menunggu SPV/Mgr</span>
                </Link>

                <Link
                    href="/work-orders?status=COMPLETED"
                    class="flex flex-col p-4 transition-colors hover:bg-muted/40"
                >
                    <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">Selesai</span>
                    <span class="mt-1 text-xl font-extrabold text-foreground">{{ woStats?.completed ?? 0 }}</span>
                    <span class="text-[10px] text-muted-foreground">Pelanggan aktif</span>
                </Link>
            </div>

            <!-- Schedule & Recent Work Orders Navigation Tabs -->
            <div class="flex flex-col gap-2.5 border-b border-border/70 bg-muted/20 px-4 py-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all"
                            :class="
                                scheduleViewTab === 'schedules'
                                    ? 'bg-[#fb4f00] text-white shadow-xs'
                                    : 'bg-background text-muted-foreground hover:text-foreground border border-border'
                            "
                            @click="scheduleViewTab = 'schedules'"
                        >
                            <CalendarClock class="size-3.5" />
                            <span>{{ isTeknisi ? 'Jadwal & Tugas Saya' : 'Jadwal Penugasan Terkini' }}</span>
                            <span
                                class="rounded-full px-1.5 py-0.2 text-[10px]"
                                :class="scheduleViewTab === 'schedules' ? 'bg-white/20 text-white' : 'bg-muted text-foreground'"
                            >
                                {{ baseSchedules.length }}
                            </span>
                        </button>

                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all"
                            :class="
                                scheduleViewTab === 'recent'
                                    ? 'bg-[#fb4f00] text-white shadow-xs'
                                    : 'bg-background text-muted-foreground hover:text-foreground border border-border'
                            "
                            @click="scheduleViewTab = 'recent'"
                        >
                            <ClipboardList class="size-3.5" />
                            <span>Semua WO Terbaru ({{ recentWorkOrders?.length ?? 0 }})</span>
                        </button>
                    </div>

                    <!-- Quick Status & Activity Type Filters -->
                    <div v-if="scheduleViewTab === 'schedules'" class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-bold transition-all"
                            :class="
                                scheduleStatusFilter === 'IN_PROGRESS'
                                    ? 'bg-indigo-600 text-white shadow-xs'
                                    : 'bg-background border border-border text-muted-foreground hover:text-foreground'
                            "
                            @click="scheduleStatusFilter = scheduleStatusFilter === 'IN_PROGRESS' ? 'all' : 'IN_PROGRESS'"
                        >
                            <span
                                class="size-1.5 rounded-full"
                                :class="scheduleStatusFilter === 'IN_PROGRESS' ? 'bg-white animate-pulse' : 'bg-indigo-500'"
                            ></span>
                            <span>Sedang Dikerjakan ({{ inProgressSchedulesCount }})</span>
                        </button>

                        <div class="flex items-center rounded-md border border-border bg-background p-0.5 text-[11px]">
                            <button
                                type="button"
                                class="rounded px-2 py-0.5 font-semibold transition-colors"
                                :class="scheduleTypeFilter === 'all' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground'"
                                @click="scheduleTypeFilter = 'all'"
                            >
                                Semua Jenis
                            </button>
                            <button
                                type="button"
                                class="rounded px-2 py-0.5 font-semibold transition-colors"
                                :class="scheduleTypeFilter === 'work_order' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground'"
                                @click="scheduleTypeFilter = 'work_order'"
                            >
                                Work Order
                            </button>
                            <button
                                type="button"
                                class="rounded px-2 py-0.5 font-semibold transition-colors"
                                :class="scheduleTypeFilter === 'preventive' ? 'bg-teal-600 text-white' : 'text-muted-foreground hover:text-foreground'"
                                @click="scheduleTypeFilter = 'preventive'"
                            >
                                Reguler Activity
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Technician Filter Pills for SPV / Manager / Admin -->
                <div v-if="scheduleViewTab === 'schedules' && !isTeknisi && activeTechnicians.length > 0" class="flex flex-wrap items-center gap-1.5 pt-0.5">
                    <span class="text-[11px] font-semibold text-muted-foreground mr-1">Filter Tim Teknis:</span>
                    <button
                        type="button"
                        class="rounded-md px-2 py-1 text-[11px] font-bold transition-all"
                        :class="
                            selectedTechScheduleFilter === 'all'
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'bg-background border border-border text-muted-foreground hover:text-foreground'
                        "
                        @click="selectedTechScheduleFilter = 'all'"
                    >
                        Semua ({{ allAssignedSchedules.length }})
                    </button>
                    <button
                        v-for="tech in activeTechnicians"
                        :key="tech.id"
                        type="button"
                        class="rounded-md px-2 py-1 text-[11px] font-medium transition-all inline-flex items-center gap-1"
                        :class="
                            selectedTechScheduleFilter === tech.id
                                ? 'bg-primary text-primary-foreground font-bold shadow-xs'
                                : 'bg-background border border-border text-muted-foreground hover:text-foreground'
                        "
                        @click="selectedTechScheduleFilter = tech.id"
                    >
                        <span>{{ tech.name }}</span>
                        <span
                            class="rounded-full px-1 text-[9px] font-bold"
                            :class="tech.active_schedules_count > 0 ? 'bg-[#fb4f00] text-white' : 'bg-muted text-muted-foreground'"
                        >
                            {{ tech.active_schedules_count }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- View 1: Unified Technician Schedules Table (Work Order + Reguler Activity) -->
            <div v-if="scheduleViewTab === 'schedules'" class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-border/70 bg-muted/30 text-[11px] font-bold uppercase text-muted-foreground">
                        <tr>
                            <th v-if="!isTeknisi" class="px-4 py-3">Teknisi Bertugas</th>
                            <th class="px-4 py-3">Waktu Jadwal</th>
                            <th class="px-4 py-3">Kegiatan / Work Order</th>
                            <th class="px-4 py-3">Pelanggan / Lokasi BTS</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Pemberi Tugas / Catatan</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr
                            v-for="sch in displayedSchedules"
                            :key="sch.id"
                            class="transition-colors hover:bg-muted/30"
                            :class="sch.status === 'IN_PROGRESS' ? 'bg-indigo-500/[0.03]' : ''"
                        >
                            <td v-if="!isTeknisi" class="px-4 py-3">
                                <div class="flex items-center gap-1.5 font-bold text-foreground">
                                    <User class="size-3.5 text-[#fb4f00]" />
                                    <span>{{ sch.technician_name }}</span>
                                </div>
                                <div class="text-[10px] text-muted-foreground pl-5">{{ sch.technician_role }}</div>
                                <div
                                    v-if="sch.team_technicians && sch.team_technicians.length > 0"
                                    class="text-[10px] text-indigo-600 dark:text-indigo-400 pl-5 mt-0.5 truncate max-w-[180px]"
                                    :title="`Tim: ${sch.team_technicians.join(', ')}`"
                                >
                                    Tim: {{ sch.team_technicians.join(', ') }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div v-if="sch.status === 'IN_PROGRESS'" class="space-y-0.5">
                                    <span class="inline-flex items-center gap-1 rounded bg-indigo-500/15 px-1.5 py-0.5 text-[10px] font-bold text-indigo-700 dark:text-indigo-300">
                                        <span class="size-1.5 rounded-full bg-indigo-600 animate-pulse"></span> Sedang Dikerjakan
                                    </span>
                                    <div class="font-bold text-foreground">{{ sch.scheduled_at_formatted }}</div>
                                </div>
                                <div v-else-if="sch.continuation_scheduled_at_formatted" class="space-y-0.5">
                                    <span class="inline-flex items-center gap-1 rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300">
                                        <Clock class="size-3" /> Lanjutan Besok
                                    </span>
                                    <div class="font-bold text-foreground">{{ sch.continuation_scheduled_at_formatted }}</div>
                                </div>
                                <div v-else class="space-y-0.5">
                                    <span class="inline-flex items-center gap-1 rounded bg-blue-500/10 px-1.5 py-0.5 text-[10px] font-bold text-blue-600 dark:text-blue-400">
                                        <Calendar class="size-3" /> Terjadwal
                                    </span>
                                    <div class="font-bold text-foreground">{{ sch.scheduled_at_formatted }}</div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-foreground">{{ sch.wo_number }}</div>
                                <span
                                    v-if="sch.is_preventive"
                                    class="inline-flex items-center gap-1 mt-0.5 rounded bg-teal-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-teal-700 dark:text-teal-300"
                                >
                                    <RadioTower class="size-2.5" />
                                    {{ sch.type_label }}
                                </span>
                                <span
                                    v-else
                                    class="inline-block mt-0.5 rounded px-1.5 py-0.2 text-[10px] font-semibold"
                                    :class="sch.is_dismantle ? 'bg-red-500/10 text-red-600' : 'bg-emerald-500/10 text-emerald-600'"
                                >
                                    {{ sch.type_label }}
                                </span>
                            </td>
                            <td class="px-4 py-3 max-w-[220px]">
                                <div class="font-semibold text-foreground truncate">{{ sch.customer?.nama_pelanggan ?? '-' }}</div>
                                <div class="text-[11px] text-muted-foreground truncate">{{ sch.customer?.alamat ?? '-' }}</div>
                                <div v-if="sch.customer?.bts_name" class="text-[10px] text-[#fb4f00] truncate">
                                    BTS: {{ sch.customer.bts_name }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="sch.badge_class"
                                >
                                    {{ sch.status_label }}
                                </span>
                            </td>
                            <td class="px-4 py-3 max-w-[200px] text-muted-foreground">
                                <div class="text-[11px] font-medium text-foreground">
                                    SPV: {{ sch.spv_name }}
                                </div>
                                <div v-if="isTeknisi && sch.team_technicians && sch.team_technicians.length > 0" class="text-[10px] text-indigo-600 dark:text-indigo-400 truncate">
                                    Tim: {{ sch.team_technicians.join(', ') }}
                                </div>
                                <div v-if="sch.continuation_reason" class="text-[10px] text-amber-600 dark:text-amber-400 line-clamp-1 italic">
                                    Alasan tunda: {{ sch.continuation_reason }}
                                </div>
                                <div v-else-if="sch.notes" class="text-[10px] text-muted-foreground line-clamp-1">
                                    Catatan: {{ sch.notes }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <Link
                                    :href="sch.target_url || `/work-orders?q=${sch.wo_number}`"
                                    class="inline-flex items-center gap-1 font-bold text-[#fb4f00] hover:underline"
                                >
                                    <span>{{ sch.action_label || 'Buka WO' }}</span>
                                    <ArrowRight class="size-3" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="displayedSchedules.length === 0">
                            <td :colspan="isTeknisi ? 6 : 7" class="py-10 text-center text-muted-foreground space-y-1">
                                <CalendarClock class="mx-auto size-7 text-muted-foreground/40" />
                                <p class="font-medium text-foreground">Tidak ada jadwal penugasan aktif pada filter ini.</p>
                                <p class="text-[11px]">Semua pekerjaan telah selesai atau belum ada penugasan baru dari SPV.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- View 2: Recent Work Orders Table / List -->
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-border/70 bg-muted/30 text-[11px] font-bold uppercase text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3">No. Work Order</th>
                            <th class="px-4 py-3">Pelanggan</th>
                            <th class="px-4 py-3">Lastmile / Tipe</th>
                            <th class="px-4 py-3">Teknisi Penanggung Jawab</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Jadwal / Waktu</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr
                            v-for="wo in recentWorkOrders"
                            :key="wo.id"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <td class="px-4 py-3 font-bold text-foreground">
                                {{ wo.wo_number }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-foreground">{{ wo.customer?.nama_pelanggan ?? '-' }}</div>
                                <div class="text-[11px] text-muted-foreground">CID: {{ wo.customer?.cid ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded bg-muted px-1.5 py-0.5 font-semibold text-[11px]">
                                    {{ wo.customer?.lastmile || 'FO' }}
                                </span>
                                <span class="ml-1 text-[11px] text-muted-foreground">({{ wo.customer?.tipe_pelanggan || '-' }})</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1.5">
                                    <User class="size-3.5 text-muted-foreground" />
                                    <span class="font-medium text-foreground">{{ wo.assigned_technician?.name ?? 'Belum Ditugaskan' }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold"
                                    :class="woStatusBadge(wo.status).class"
                                >
                                    {{ woStatusBadge(wo.status).label }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                <span v-if="wo.status === 'PENDING_CONTINUATION' && wo.continuation_scheduled_at" class="font-semibold text-amber-600 dark:text-amber-400">
                                    Besok: {{ formatDateTime(wo.continuation_scheduled_at) }}
                                </span>
                                <span v-else>
                                    {{ formatDateTime(wo.scheduled_at) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <Link
                                    href="/work-orders"
                                    class="font-bold text-[#fb4f00] hover:underline"
                                >
                                    Buka Detail &rarr;
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!recentWorkOrders || recentWorkOrders.length === 0">
                            <td colspan="7" class="py-8 text-center text-muted-foreground">
                                Belum ada data Work Order tercatat.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Two Columns: Customer & Infrastructure Insights vs Warehouse & Devices -->
        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Left Card: Customer & Network Infrastructure Breakdown -->
            <div class="flex flex-col rounded-2xl border border-border/80 bg-card p-5 shadow-xs">
                <div class="flex items-center justify-between border-b border-border/70 pb-3">
                    <div class="flex items-center gap-2">
                        <RadioTower class="size-5 text-purple-600" />
                        <h2 class="text-sm font-bold text-foreground">Distribusi Jaringan & Pelanggan</h2>
                    </div>
                    <Link href="/pelanggan" class="text-xs font-bold text-[#fb4f00] hover:underline">
                        Lihat Pelanggan &rarr;
                    </Link>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <!-- Lastmile Distribution FO vs Wireless -->
                    <div class="rounded-xl border border-border/80 bg-muted/20 p-3.5 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-foreground flex items-center gap-1.5">
                                <Cable class="size-4 text-emerald-500" />
                                Media Lastmile
                            </span>
                            <span class="text-[11px] font-semibold text-muted-foreground">
                                {{ (customerOverview?.fo_count ?? 0) + (customerOverview?.wireless_count ?? 0) }} total
                            </span>
                        </div>
                        <div class="space-y-1.5 pt-1">
                            <div class="flex justify-between text-xs">
                                <span class="font-medium text-emerald-600 dark:text-emerald-400">Fiber Optic (FO)</span>
                                <span class="font-bold text-foreground">{{ customerOverview?.fo_count ?? 0 }}</span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span class="font-medium text-amber-600 dark:text-amber-400">Wireless Radio</span>
                                <span class="font-bold text-foreground">{{ customerOverview?.wireless_count ?? 0 }}</span>
                            </div>
                        </div>
                        <!-- Visual bar -->
                        <div class="h-2 w-full overflow-hidden rounded-full bg-muted flex">
                            <div
                                class="bg-emerald-500 h-full"
                                :style="{ width: `${((customerOverview?.fo_count ?? 0) / Math.max(1, ((customerOverview?.fo_count ?? 0) + (customerOverview?.wireless_count ?? 0)))) * 100}%` }"
                            ></div>
                            <div
                                class="bg-amber-500 h-full"
                                :style="{ width: `${((customerOverview?.wireless_count ?? 0) / Math.max(1, ((customerOverview?.fo_count ?? 0) + (customerOverview?.wireless_count ?? 0)))) * 100}%` }"
                            ></div>
                        </div>
                    </div>

                    <!-- Service Distribution Manage vs Non-Manage -->
                    <div class="rounded-xl border border-border/80 bg-muted/20 p-3.5 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-foreground flex items-center gap-1.5">
                                <Wifi class="size-4 text-purple-500" />
                                Tipe Layanan
                            </span>
                            <span class="text-[11px] font-semibold text-muted-foreground">
                                {{ customerOverview?.total ?? 0 }} Pelanggan
                            </span>
                        </div>
                        <div class="space-y-1.5 pt-1">
                            <div class="flex justify-between text-xs">
                                <span class="font-medium text-purple-600 dark:text-purple-400">Manage Service</span>
                                <span class="font-bold text-foreground">{{ customerOverview?.manage_service_count ?? 0 }}</span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span class="font-medium text-sky-600 dark:text-sky-400">Non Manage Service</span>
                                <span class="font-bold text-foreground">{{ customerOverview?.non_manage_service_count ?? 0 }}</span>
                            </div>
                        </div>
                        <!-- Visual bar -->
                        <div class="h-2 w-full overflow-hidden rounded-full bg-muted flex">
                            <div
                                class="bg-purple-500 h-full"
                                :style="{ width: `${((customerOverview?.manage_service_count ?? 0) / Math.max(1, ((customerOverview?.manage_service_count ?? 0) + (customerOverview?.non_manage_service_count ?? 0)))) * 100}%` }"
                            ></div>
                            <div
                                class="bg-sky-500 h-full"
                                :style="{ width: `${((customerOverview?.non_manage_service_count ?? 0) / Math.max(1, ((customerOverview?.manage_service_count ?? 0) + (customerOverview?.non_manage_service_count ?? 0)))) * 100}%` }"
                            ></div>
                        </div>
                    </div>
                </div>

                <!-- Perangkat Pelanggan Summary -->
                <div class="mt-4 rounded-xl border border-border/80 p-3.5">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <HardDrive class="size-4 text-teal-600" />
                            <span class="text-xs font-bold text-foreground">Rekap Perangkat Terpasang</span>
                        </div>
                        <span class="rounded-full bg-teal-500/10 px-2 py-0.5 text-[10px] font-bold text-teal-600 dark:text-teal-400">
                            {{ deviceOverview?.total_devices ?? 0 }} Total Unit
                        </span>
                    </div>

                    <div class="mt-3 grid grid-cols-2 gap-2 text-center text-xs">
                        <div class="rounded-lg bg-teal-500/10 p-2.5">
                            <span class="text-[11px] font-semibold text-muted-foreground">Perangkat Aktif</span>
                            <p class="mt-0.5 text-lg font-extrabold text-teal-700 dark:text-teal-300">
                                {{ deviceOverview?.active_devices ?? 0 }}
                            </p>
                            <span class="text-[10px] text-muted-foreground">Router, ONT, Radio, Switch</span>
                        </div>
                        <div class="rounded-lg bg-sky-500/10 p-2.5">
                            <span class="text-[11px] font-semibold text-muted-foreground">Perangkat Pasif</span>
                            <p class="mt-0.5 text-lg font-extrabold text-sky-700 dark:text-sky-300">
                                {{ deviceOverview?.passive_devices ?? 0 }}
                            </p>
                            <span class="text-[10px] text-muted-foreground">ODP, Patch Cord, Closure</span>
                        </div>
                    </div>

                    <!-- BTS Infrastructure Mini Banner -->
                    <div class="mt-3 flex items-center justify-between rounded-lg bg-muted/40 p-2.5 text-xs">
                        <div class="flex items-center gap-2">
                            <RadioTower class="size-4 text-[#fb4f00]" />
                            <span class="font-semibold text-foreground">Infrastruktur BTS / BSC</span>
                        </div>
                        <span class="font-bold text-[#fb4f00]">
                            {{ customerOverview?.active_bts ?? 0 }} / {{ customerOverview?.total_bts ?? 0 }} Site Aktif
                        </span>
                    </div>
                </div>
            </div>

            <!-- Right Card: Low Stock Alerts & Recent Inventory Movement -->
            <div class="flex flex-col rounded-2xl border border-border/80 bg-card p-5 shadow-xs">
                <!-- Low Stock Alert -->
                <div class="flex items-center justify-between border-b border-border/70 pb-3">
                    <div class="flex items-center gap-2">
                        <TriangleAlert class="size-5 text-amber-500" />
                        <h2 class="text-sm font-bold text-foreground">Peringatan Stok Menipis</h2>
                    </div>
                    <Link href="/stok" class="text-xs font-bold text-[#fb4f00] hover:underline">
                        Lihat Stok &rarr;
                    </Link>
                </div>

                <div v-if="lowStock && lowStock.length > 0" class="mt-3 divide-y divide-border/60">
                    <div
                        v-for="(item, idx) in lowStock"
                        :key="idx"
                        class="flex items-center justify-between py-2 text-xs"
                    >
                        <div>
                            <span class="font-bold text-foreground">{{ item.item }}</span>
                            <span class="ml-1.5 rounded bg-muted px-1.5 py-0.2 text-[10px] text-muted-foreground">{{ item.type }}</span>
                        </div>
                        <div class="text-right">
                            <span class="font-extrabold text-rose-600 dark:text-rose-400">{{ item.stock }}</span>
                            <span class="text-[11px] text-muted-foreground"> / min {{ item.min }}</span>
                        </div>
                    </div>
                </div>
                <div v-else class="py-4 text-center text-xs text-muted-foreground">
                    Semua stok perangkat & komponen berada di atas batas minimum.
                </div>

                <!-- Recent Movement Tabs (Barang Masuk / Barang Keluar) -->
                <div class="mt-4 border-t border-border/70 pt-4">
                    <div class="flex items-center justify-between">
                        <div class="flex rounded-xl bg-muted p-1 text-xs">
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1 font-bold transition-all"
                                :class="movementTab === 'incoming' ? 'bg-card text-emerald-600 shadow-2xs' : 'text-muted-foreground hover:text-foreground'"
                                @click="movementTab = 'incoming'"
                            >
                                Barang Masuk ({{ recentIncoming?.length ?? 0 }})
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1 font-bold transition-all"
                                :class="movementTab === 'outgoing' ? 'bg-card text-[#fb4f00] shadow-2xs' : 'text-muted-foreground hover:text-foreground'"
                                @click="movementTab = 'outgoing'"
                            >
                                Barang Keluar ({{ recentOutgoing?.length ?? 0 }})
                            </button>
                        </div>
                        <Link
                            :href="movementTab === 'incoming' ? '/barang-masuk' : '/barang-keluar'"
                            class="text-xs font-bold text-[#fb4f00] hover:underline"
                        >
                            Buka Detail &rarr;
                        </Link>
                    </div>

                    <!-- Movement List -->
                    <div class="mt-3 space-y-2">
                        <!-- Incoming List -->
                        <template v-if="movementTab === 'incoming'">
                            <div
                                v-for="inc in recentIncoming"
                                :key="inc.id"
                                class="flex items-center justify-between rounded-xl bg-muted/20 p-2.5 text-xs transition-colors hover:bg-muted/40"
                            >
                                <div>
                                    <div class="font-bold text-foreground">{{ inc.reference }}</div>
                                    <div class="text-[11px] text-muted-foreground">{{ inc.activity }} • {{ formatDateOnly(inc.transaction_date) }}</div>
                                </div>
                                <div class="text-right">
                                    <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                                        +{{ inc.total_items }} unit
                                    </span>
                                </div>
                            </div>
                            <div v-if="!recentIncoming || recentIncoming.length === 0" class="py-4 text-center text-xs text-muted-foreground">
                                Belum ada transaksi barang masuk terbaru.
                            </div>
                        </template>

                        <!-- Outgoing List -->
                        <template v-if="movementTab === 'outgoing'">
                            <div
                                v-for="out in recentOutgoing"
                                :key="out.id"
                                class="flex items-center justify-between rounded-xl bg-muted/20 p-2.5 text-xs transition-colors hover:bg-muted/40"
                            >
                                <div>
                                    <div class="font-bold text-foreground">{{ out.reference }}</div>
                                    <div class="text-[11px] text-muted-foreground">{{ out.activity }} • {{ out.customer_name ?? '-' }}</div>
                                </div>
                                <div class="text-right">
                                    <span class="rounded-full bg-orange-500/10 px-2 py-0.5 text-[11px] font-bold text-[#fb4f00]">
                                        -{{ out.total_items }} unit
                                    </span>
                                </div>
                            </div>
                            <div v-if="!recentOutgoing || recentOutgoing.length === 0" class="py-4 text-center text-xs text-muted-foreground">
                                Belum ada transaksi barang keluar terbaru.
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Activity Feed (Audit Trail) for SPV / Manager / Admin -->
        <div v-if="recentActivities && recentActivities.length > 0" class="rounded-2xl border border-border/80 bg-card p-5 shadow-xs">
            <div class="flex items-center justify-between border-b border-border/70 pb-3">
                <div class="flex items-center gap-2">
                    <Activity class="size-5 text-[#fb4f00]" />
                    <div>
                        <h2 class="text-sm font-bold text-foreground">Aktivitas Sistem Terkini</h2>
                        <p class="text-[11px] text-muted-foreground">Catatan jejak audit aksi operasional dan perubahan data</p>
                    </div>
                </div>
                <Link
                    v-if="canApprove"
                    href="/log-aktivitas"
                    class="group inline-flex items-center gap-1 text-xs font-bold text-[#fb4f00] hover:underline"
                >
                    <span>Log Aktivitas Lengkap</span>
                    <ArrowRight class="size-3.5 transition-transform group-hover:translate-x-0.5" />
                </Link>
            </div>

            <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="act in recentActivities"
                    :key="act.id"
                    class="rounded-xl border border-border/60 bg-muted/20 p-3 text-xs space-y-1 transition-colors hover:bg-muted/40"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-foreground">{{ act.user_name ?? 'Sistem' }}</span>
                        <span class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
                            {{ act.user_role ?? '-' }}
                        </span>
                    </div>
                    <p class="text-[11px] text-foreground line-clamp-2">
                        {{ act.description }}
                    </p>
                    <div class="text-[10px] text-muted-foreground pt-1 flex items-center justify-between">
                        <span>{{ act.module }}</span>
                        <span>{{ formatDateTime(act.created_at) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
