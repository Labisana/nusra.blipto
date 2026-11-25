<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    Calendar,
    CalendarClock,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Clock,
    Eye,
    Filter,
    Globe,
    RotateCcw,
    ScrollText,
    Search,
    ShieldAlert,
    ShieldCheck,
    User,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Log Aktivitas', href: '/log-aktivitas' },
        ],
    },
});

type ActivityLogItem = {
    id: number;
    user_id: number | null;
    user_name: string;
    user_role: string | null;
    action: string;
    module: string;
    subject_type: string | null;
    subject_id: number | null;
    subject_ref: string | null;
    description: string;
    properties: Record<string, any> | null;
    ip_address: string | null;
    user_agent: string | null;
    created_at: string;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedLogs = {
    data: ActivityLogItem[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

const props = defineProps<{
    logs: PaginatedLogs;
    stats: {
        total_logs: number;
        today_logs: number;
        total_approvals: number;
        total_work_orders: number;
    };
    modules: { value: string; label: string }[];
    actions: { value: string; label: string }[];
    filters: {
        q: string;
        module: string;
        action: string;
        start_date: string | null;
        end_date: string | null;
    };
}>();

const q = ref(props.filters.q ?? '');
const selectedModule = ref(props.filters.module ?? '');
const selectedAction = ref(props.filters.action ?? '');
const startDate = ref(props.filters.start_date ?? '');
const endDate = ref(props.filters.end_date ?? '');

const selectedLog = ref<ActivityLogItem | null>(null);
const showDetailModal = ref(false);

function applyFilters() {
    router.get(
        '/log-aktivitas',
        {
            q: q.value || undefined,
            module: selectedModule.value || undefined,
            action: selectedAction.value || undefined,
            start_date: startDate.value || undefined,
            end_date: endDate.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function resetFilters() {
    q.value = '';
    selectedModule.value = '';
    selectedAction.value = '';
    startDate.value = '';
    endDate.value = '';
    applyFilters();
}

function openDetail(log: ActivityLogItem) {
    selectedLog.value = log;
    showDetailModal.value = true;
}

function closeDetail() {
    showDetailModal.value = false;
    selectedLog.value = null;
}

function getActionBadge(action: string) {
    switch (action.toUpperCase()) {
        case 'CREATE':
            return { label: 'CREATE', class: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' };
        case 'UPDATE':
            return { label: 'UPDATE', class: 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20' };
        case 'DELETE':
            return { label: 'DELETE', class: 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border-rose-500/20' };
        case 'APPROVE':
            return { label: 'APPROVE', class: 'bg-green-500/15 text-green-700 dark:text-green-300 border-green-500/30' };
        case 'REJECT':
            return { label: 'REJECT', class: 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/20' };
        case 'SCHEDULE':
            return { label: 'SCHEDULE', class: 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border-purple-500/20' };
        case 'START':
            return { label: 'START', class: 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400 border-cyan-500/20' };
        case 'SUBMIT_REPORT':
            return { label: 'REPORT', class: 'bg-blue-500/10 text-blue-600 dark:text-blue-400 border-blue-500/20' };
        default:
            return { label: action, class: 'bg-muted text-muted-foreground border-border' };
    }
}

function getModuleBadge(module: string) {
    switch (module.toLowerCase()) {
        case 'work_order':
            return { label: 'Work Order', class: 'bg-violet-500/10 text-violet-600 dark:text-violet-400 border-violet-500/20' };
        case 'barang_keluar':
            return { label: 'Barang Keluar', class: 'bg-orange-500/10 text-[#fb4f00] border-orange-500/20' };
        case 'barang_masuk':
            return { label: 'Barang Masuk', class: 'bg-teal-500/10 text-teal-600 dark:text-teal-400 border-teal-500/20' };
        case 'pelanggan':
            return { label: 'Pelanggan', class: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border-indigo-500/20' };
        case 'stok':
            return { label: 'Stok', class: 'bg-sky-500/10 text-sky-600 dark:text-sky-400 border-sky-500/20' };
        case 'pengguna':
            return { label: 'Pengguna', class: 'bg-pink-500/10 text-pink-600 dark:text-pink-400 border-pink-500/20' };
        default:
            return { label: module, class: 'bg-muted text-muted-foreground border-border' };
    }
}

function getRoleBadge(role: string | null) {
    switch (role?.toLowerCase()) {
        case 'spv':
            return 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border-purple-500/30';
        case 'manager':
            return 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-500/30';
        case 'admin':
            return 'bg-blue-500/15 text-blue-700 dark:text-blue-300 border-blue-500/30';
        case 'teknisi':
        case 'ts_representative':
        case 'ts_area':
            return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30';
        default:
            return 'bg-muted text-muted-foreground border-border';
    }
}

function formatDate(isoString: string): string {
    if (!isoString) return '-';
    const date = new Date(isoString);
    return date.toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
}
</script>

<template>
    <Head title="Log Aktivitas Sistem" />

    <div class="space-y-6 pb-16">
        <!-- Header Banner -->
        <div class="relative overflow-hidden rounded-2xl border border-border/80 bg-gradient-to-r from-card via-card to-muted/40 p-5 shadow-xs sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="flex size-9 items-center justify-center rounded-xl bg-[#fb4f00]/10 text-[#fb4f00]">
                            <ScrollText class="size-5" />
                        </div>
                        <h1 class="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                            Log Aktivitas Sistem
                        </h1>
                        <span class="inline-flex items-center gap-1 rounded-full border border-purple-500/30 bg-purple-500/10 px-2.5 py-0.5 text-xs font-semibold text-purple-600 dark:text-purple-400">
                            <ShieldCheck class="size-3" />
                            SPV & Manager
                        </span>
                    </div>
                    <p class="text-xs text-muted-foreground sm:text-sm">
                        Audit trail otomatis pencatatan transaksi barang, Work Order, pelanggan, dan persetujuan.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground shadow-2xs hover:bg-muted active:scale-95"
                        @click="applyFilters"
                    >
                        <RotateCcw class="size-3.5 text-muted-foreground" />
                        Segarkan
                    </button>
                </div>
            </div>
        </div>

        <!-- Quick Stats Cards -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
            <div class="rounded-xl border border-border bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Total Catatan Log</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-blue-500/10 text-blue-600 dark:text-blue-400">
                        <Activity class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.total_logs.toLocaleString('id-ID') }}
                </p>
                <p class="text-[11px] text-muted-foreground">Seluruh riwayat aksi</p>
            </div>

            <div class="rounded-xl border border-border bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Aktivitas Hari Ini</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                        <CalendarClock class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.today_logs.toLocaleString('id-ID') }}
                </p>
                <p class="text-[11px] text-muted-foreground">Log terekam 24 jam</p>
            </div>

            <div class="rounded-xl border border-border bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Persetujuan & Revisi</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-purple-500/10 text-purple-600 dark:text-purple-400">
                        <ShieldCheck class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.total_approvals.toLocaleString('id-ID') }}
                </p>
                <p class="text-[11px] text-muted-foreground">Keputusan SPV/Manager</p>
            </div>

            <div class="rounded-xl border border-border bg-card p-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-muted-foreground">Work Order</span>
                    <div class="flex size-7 items-center justify-center rounded-lg bg-violet-500/10 text-violet-600 dark:text-violet-400">
                        <ClipboardList class="size-4" />
                    </div>
                </div>
                <p class="mt-2 text-2xl font-bold text-foreground">
                    {{ stats.total_work_orders.toLocaleString('id-ID') }}
                </p>
                <p class="text-[11px] text-muted-foreground">Aksi instalasi & teknisi</p>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="rounded-xl border border-border bg-card p-4 shadow-2xs">
            <form @submit.prevent="applyFilters" class="space-y-3">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <!-- Search Input -->
                    <div class="relative lg:col-span-2">
                        <Search class="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                        <input
                            v-model="q"
                            type="search"
                            placeholder="Cari deskripsi, referensi, user, IP..."
                            class="w-full rounded-lg border border-input bg-background py-2 pr-3 pl-9 text-xs text-foreground placeholder:text-muted-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        />
                    </div>

                    <!-- Modul Filter -->
                    <div>
                        <select
                            v-model="selectedModule"
                            class="w-full rounded-lg border border-input bg-background px-3 py-2 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        >
                            <option value="">Semua Modul</option>
                            <option v-for="m in modules" :key="m.value" :value="m.value">
                                {{ m.label }}
                            </option>
                        </select>
                    </div>

                    <!-- Aksi Filter -->
                    <div>
                        <select
                            v-model="selectedAction"
                            class="w-full rounded-lg border border-input bg-background px-3 py-2 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        >
                            <option value="">Semua Aksi</option>
                            <option v-for="a in actions" :key="a.value" :value="a.value">
                                {{ a.label }}
                            </option>
                        </select>
                    </div>

                    <!-- Date Range & Action Buttons -->
                    <div class="flex items-center gap-2">
                        <input
                            v-model="startDate"
                            type="date"
                            title="Tanggal Mulai"
                            class="w-1/2 rounded-lg border border-input bg-background px-2 py-2 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        />
                        <span class="text-muted-foreground">-</span>
                        <input
                            v-model="endDate"
                            type="date"
                            title="Tanggal Akhir"
                            class="w-1/2 rounded-lg border border-input bg-background px-2 py-2 text-xs text-foreground focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1 border-t border-border/50">
                    <button
                        type="button"
                        class="rounded-lg border border-border px-3 py-1.5 text-xs font-medium text-muted-foreground hover:bg-muted active:scale-95"
                        @click="resetFilters"
                    >
                        Reset Filter
                    </button>
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#fb4f00] px-3.5 py-1.5 text-xs font-semibold text-white shadow-2xs hover:bg-[#e04600] active:scale-95"
                    >
                        <Filter class="size-3.5" />
                        Terapkan
                    </button>
                </div>
            </form>
        </div>

        <!-- Table View (Desktop & Tablet) -->
        <div class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-border bg-muted/40 font-semibold text-muted-foreground uppercase tracking-wider">
                        <tr>
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Pengguna</th>
                            <th class="px-4 py-3">Modul</th>
                            <th class="px-4 py-3">Aksi</th>
                            <th class="px-4 py-3">Referensi</th>
                            <th class="px-4 py-3">Deskripsi Aktivitas</th>
                            <th class="px-4 py-3 text-right">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr v-if="logs.data.length === 0">
                            <td colspan="7" class="px-4 py-10 text-center text-muted-foreground">
                                <ScrollText class="mx-auto mb-2 size-8 text-muted-foreground/40" />
                                <p class="font-medium">Tidak ada catatan log aktivitas yang ditemukan.</p>
                                <p class="text-[11px]">Coba ubah kriteria pencarian atau filter Anda.</p>
                            </td>
                        </tr>

                        <tr
                            v-for="log in logs.data"
                            :key="log.id"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <!-- Waktu & IP -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-medium text-foreground">
                                    {{ formatDate(log.created_at) }}
                                </div>
                                <div v-if="log.ip_address" class="flex items-center gap-1 text-[10px] text-muted-foreground">
                                    <Globe class="size-3" />
                                    <span>{{ log.ip_address }}</span>
                                </div>
                            </td>

                            <!-- Pengguna & Peran -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <div class="flex size-7 items-center justify-center rounded-full bg-muted font-bold text-muted-foreground">
                                        {{ log.user_name.charAt(0).toUpperCase() }}
                                    </div>
                                    <div>
                                        <div class="font-semibold text-foreground">
                                            {{ log.user_name }}
                                        </div>
                                        <span
                                            v-if="log.user_role"
                                            class="inline-block rounded-sm border px-1.5 py-0.2 text-[9px] font-bold uppercase tracking-wide"
                                            :class="getRoleBadge(log.user_role)"
                                        >
                                            {{ log.user_role }}
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <!-- Modul -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-block rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="getModuleBadge(log.module).class"
                                >
                                    {{ getModuleBadge(log.module).label }}
                                </span>
                            </td>

                            <!-- Aksi -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-block rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                    :class="getActionBadge(log.action).class"
                                >
                                    {{ getActionBadge(log.action).label }}
                                </span>
                            </td>

                            <!-- Referensi -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="log.subject_ref"
                                    class="font-mono text-[11px] font-medium text-foreground bg-muted/60 px-1.5 py-0.5 rounded"
                                >
                                    {{ log.subject_ref }}
                                </span>
                                <span v-else class="text-muted-foreground">-</span>
                            </td>

                            <!-- Deskripsi -->
                            <td class="px-4 py-3 max-w-md">
                                <p class="line-clamp-2 text-foreground font-normal">
                                    {{ log.description }}
                                </p>
                            </td>

                            <!-- Tombol Aksi Detail -->
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground shadow-2xs hover:bg-muted active:scale-95"
                                    @click="openDetail(log)"
                                >
                                    <Eye class="size-3.5 text-muted-foreground" />
                                    <span>Detail</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <div
                v-if="logs.total > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-border px-4 py-3 sm:flex-row text-xs text-muted-foreground"
            >
                <div>
                    Menampilkan <span class="font-semibold text-foreground">{{ logs.from ?? 0 }}</span> sampai
                    <span class="font-semibold text-foreground">{{ logs.to ?? 0 }}</span> dari
                    <span class="font-semibold text-foreground">{{ logs.total }}</span> log aktivitas
                </div>

                <div class="flex items-center gap-1">
                    <template v-for="(link, i) in logs.links" :key="i">
                        <span
                            v-if="!link.url"
                            class="px-2.5 py-1 text-muted-foreground/50 text-xs"
                            v-html="link.label"
                        ></span>
                        <button
                            v-else
                            type="button"
                            class="rounded-md border px-2.5 py-1 text-xs font-medium transition-colors"
                            :class="
                                link.active
                                    ? 'border-[#fb4f00] bg-[#fb4f00] text-white'
                                    : 'border-border bg-background text-foreground hover:bg-muted'
                            "
                            @click="router.visit(link.url, { preserveState: true, preserveScroll: true })"
                            v-html="link.label"
                        ></button>
                    </template>
                </div>
            </div>
        </div>

        <!-- Detail Modal -->
        <Teleport to="body">
            <div
                v-if="showDetailModal && selectedLog"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
            >
                <div
                    class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity"
                    @click="closeDetail"
                ></div>

                <div
                    class="relative z-10 w-full max-w-xl animate-in rounded-2xl border border-border bg-card p-6 shadow-2xl transition-all zoom-in-95"
                >
                    <div class="flex items-center justify-between border-b border-border pb-3">
                        <div class="flex items-center gap-2">
                            <div class="flex size-8 items-center justify-center rounded-lg bg-[#fb4f00]/10 text-[#fb4f00]">
                                <ScrollText class="size-4" />
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-foreground">Detail Catatan Log #{{ selectedLog.id }}</h3>
                                <p class="text-[11px] text-muted-foreground">{{ formatDate(selectedLog.created_at) }}</p>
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

                    <div class="mt-4 space-y-4 text-xs">
                        <!-- Summary Metadata -->
                        <div class="grid grid-cols-2 gap-3 rounded-xl border border-border bg-muted/30 p-3">
                            <div>
                                <span class="text-muted-foreground">Pelaku (User):</span>
                                <p class="font-semibold text-foreground">{{ selectedLog.user_name }}</p>
                                <span
                                    v-if="selectedLog.user_role"
                                    class="inline-block rounded-sm border px-1.5 py-0.2 text-[9px] font-bold uppercase tracking-wide mt-0.5"
                                    :class="getRoleBadge(selectedLog.user_role)"
                                >
                                    {{ selectedLog.user_role }}
                                </span>
                            </div>

                            <div>
                                <span class="text-muted-foreground">Aksi & Modul:</span>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <span
                                        class="rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                        :class="getActionBadge(selectedLog.action).class"
                                    >
                                        {{ getActionBadge(selectedLog.action).label }}
                                    </span>
                                    <span
                                        class="rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                        :class="getModuleBadge(selectedLog.module).class"
                                    >
                                        {{ getModuleBadge(selectedLog.module).label }}
                                    </span>
                                </div>
                            </div>

                            <div v-if="selectedLog.subject_ref">
                                <span class="text-muted-foreground">Nomor Referensi:</span>
                                <p class="font-mono font-semibold text-foreground">{{ selectedLog.subject_ref }}</p>
                            </div>

                            <div v-if="selectedLog.ip_address">
                                <span class="text-muted-foreground">IP Address:</span>
                                <p class="font-mono text-foreground">{{ selectedLog.ip_address }}</p>
                            </div>
                        </div>

                        <!-- Description -->
                        <div>
                            <span class="font-semibold text-foreground">Deskripsi Lengkap:</span>
                            <div class="mt-1 rounded-lg border border-border bg-background p-3 text-muted-foreground">
                                {{ selectedLog.description }}
                            </div>
                        </div>

                        <!-- JSON Properties Viewer -->
                        <div v-if="selectedLog.properties && Object.keys(selectedLog.properties).length > 0">
                            <span class="font-semibold text-foreground">Data Parameter / Properties (Payload):</span>
                            <pre class="mt-1 max-h-48 overflow-y-auto rounded-lg border border-border bg-muted/50 p-3 font-mono text-[11px] text-foreground">{{ JSON.stringify(selectedLog.properties, null, 2) }}</pre>
                        </div>

                        <!-- User Agent -->
                        <div v-if="selectedLog.user_agent" class="text-[10px] text-muted-foreground">
                            <span>User Agent: </span>
                            <span class="font-mono">{{ selectedLog.user_agent }}</span>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end border-t border-border pt-3">
                        <button
                            type="button"
                            class="rounded-lg bg-muted px-4 py-1.5 text-xs font-semibold text-foreground hover:bg-muted/80 active:scale-95"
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
