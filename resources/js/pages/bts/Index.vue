<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Calendar,
    CalendarCheck2,
    CheckCircle2,
    Clock,
    Pencil,
    Play,
    Plus,
    RadioTower,
    Search,
    Trash2,
    Users,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useRole } from '@/composables/useRole';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Data BTS/BSC', href: '/bts-bsc' },
        ],
    },
});

type PreventiveProgress = {
    total: number;
    pending_schedule: number;
    scheduled: number;
    in_progress: number;
    completed: number;
};

type BtsRow = {
    id: number;
    nama: string;
    alamat: string;
    status: string;
    monthly_visit_quota: number;
    preventive_progress?: PreventiveProgress;
};

type TechnicianOption = {
    id: number;
    name: string;
    email: string;
    role_label: string;
    is_technician_role: boolean;
};

type PreventiveScheduleRow = {
    id: number;
    reference_code: string;
    bts_bsc_id: number;
    bts_nama: string;
    bts_alamat: string;
    bts_quota: number;
    period_month: string;
    visit_sequence: number;
    target_week: number;
    is_carry_over: boolean;
    scheduled_date: string | null;
    assigned_technician_id: number | null;
    assigned_technician: { id: number; name: string; email: string } | null;
    team_technician_ids: number[];
    team_technicians: { id: number; name: string; email: string }[];
    status: string;
    status_label: string;
    badge_class: string;
    started_at: string | null;
    completed_at: string | null;
    notes: string | null;
    result_summary: string | null;
    assigner_name: string | null;
    completer_name: string | null;
};

type WeeklyTab = {
    week: number;
    label: string;
    start_date: string;
    end_date: string;
    range_label: string;
    own_total: number;
    carry_over_count: number;
    total: number;
    completed: number;
    is_current: boolean;
};

type PreventiveSummary = {
    month: string;
    selected_week: number;
    selected_week_meta: {
        week: number;
        label: string;
        start_date: string;
        end_date: string;
        range_label: string;
    } | null;
    monthly_total_quota: number;
    monthly_completed: number;
    total_quota: number;
    carry_over_count: number;
    pending_schedule: number;
    scheduled: number;
    in_progress: number;
    completed: number;
};

const props = defineProps<{
    btsList: BtsRow[];
    preventiveSchedules: PreventiveScheduleRow[];
    preventiveSummary: PreventiveSummary;
    weeklyTabs?: WeeklyTab[];
    technicians: TechnicianOption[];
    canViewPreventive?: boolean;
    filters: { q: string; month: string; week?: number };
    statuses: string[];
}>();

const { roleLabel, canManage, isSpv, isManager, user } = useRole();
const canSchedulePreventive = computed(
    () => Boolean(props.canViewPreventive) && (isSpv.value || isManager.value),
);

const showForm = ref(false);
const editingId = ref<number | null>(null);
const search = ref(props.filters.q ?? '');
const selectedMonth = ref(props.filters.month ?? '');
const selectedWeek = ref<number>(props.filters.week ?? props.preventiveSummary?.selected_week ?? 1);
const filterScheduleBts = ref<string>('');
const filterScheduleStatus = ref<string>('');

const form = useForm({
    nama: '',
    alamat: '',
    status: 'Aktif',
    monthly_visit_quota: 0,
});

// Modal Atur Jadwal Preventive (SPV/Manager)
const showScheduleModal = ref(false);
const activeSchedule = ref<PreventiveScheduleRow | null>(null);
const scheduleForm = useForm({
    scheduled_date: '',
    assigned_technician_id: '' as number | '',
    team_technician_ids: [] as number[],
    notes: '',
});

// Modal Selesai & Hasil Kegiatan Preventive
const showCompleteModal = ref(false);
const activeCompleteSchedule = ref<PreventiveScheduleRow | null>(null);
const completeForm = useForm({
    result_summary: '',
});

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return props.btsList;
    }

    return props.btsList.filter((row) =>
        [row.nama, row.alamat, row.status, String(row.id)].some((value) =>
            value.toLowerCase().includes(term),
        ),
    );
});

const filteredSchedules = computed(() => {
    return props.preventiveSchedules.filter((s) => {
        if (filterScheduleBts.value && String(s.bts_bsc_id) !== filterScheduleBts.value) {
            return false;
        }
        if (filterScheduleStatus.value && s.status !== filterScheduleStatus.value) {
            return false;
        }
        return true;
    });
});

function changeMonth() {
    selectedWeek.value = 1;
    router.get(
        '/bts-bsc',
        {
            month: selectedMonth.value,
            week: 1,
            q: search.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function selectWeek(weekNum: number) {
    selectedWeek.value = weekNum;
    router.get(
        '/bts-bsc',
        {
            month: selectedMonth.value,
            week: weekNum,
            q: search.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function focusBtsSchedule(btsId: number) {
    filterScheduleBts.value =
        filterScheduleBts.value === String(btsId) ? '' : String(btsId);
    const el = document.getElementById('jadwal-preventive-section');
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function canExecuteSchedule(s: PreventiveScheduleRow): boolean {
    if (canSchedulePreventive.value) return true;
    const uid = user.value?.id;
    if (!uid) return false;
    return (
        s.assigned_technician_id === uid ||
        (s.team_technician_ids ?? []).includes(uid)
    );
}

function openAdd() {
    if (!canManage.value) return;
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.status = 'Aktif';
    form.monthly_visit_quota = 0;
    showForm.value = true;
}

function openEdit(row: BtsRow) {
    if (!canManage.value) return;
    editingId.value = row.id;
    form.clearErrors();
    form.nama = row.nama;
    form.alamat = row.alamat;
    form.status = row.status;
    form.monthly_visit_quota = row.monthly_visit_quota ?? 0;
    showForm.value = true;
}

function closeForm() {
    showForm.value = false;
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            form.reset();
        },
    };

    if (editingId.value) {
        form.put(`/bts-bsc/${editingId.value}`, options);
        return;
    }

    form.post('/bts-bsc', options);
}

function destroy(row: BtsRow) {
    if (!canManage.value) return;

    if (confirm(`Hapus data ${row.nama}?`)) {
        router.delete(`/bts-bsc/${row.id}`, { preserveScroll: true });
    }
}

function openScheduleModal(s: PreventiveScheduleRow) {
    if (!canSchedulePreventive.value) return;
    activeSchedule.value = s;
    scheduleForm.clearErrors();
    scheduleForm.scheduled_date =
        s.scheduled_date ??
        props.preventiveSummary.selected_week_meta?.start_date ??
        `${s.period_month}-01`;
    scheduleForm.assigned_technician_id = s.assigned_technician_id ?? '';
    scheduleForm.team_technician_ids = [...(s.team_technician_ids ?? [])];
    scheduleForm.notes = s.notes ?? '';
    showScheduleModal.value = true;
}

function closeScheduleModal() {
    showScheduleModal.value = false;
    activeSchedule.value = null;
}

function toggleTeamMember(techId: number) {
    const idx = scheduleForm.team_technician_ids.indexOf(techId);
    if (idx >= 0) {
        scheduleForm.team_technician_ids.splice(idx, 1);
    } else {
        scheduleForm.team_technician_ids.push(techId);
    }
}

function submitSchedule() {
    if (!activeSchedule.value) return;
    scheduleForm.post(`/bts-bsc/preventive/${activeSchedule.value.id}/schedule`, {
        preserveScroll: true,
        onSuccess: () => {
            closeScheduleModal();
        },
    });
}

function startPreventive(s: PreventiveScheduleRow) {
    router.post(
        `/bts-bsc/preventive/${s.id}/start`,
        {},
        { preserveScroll: true },
    );
}

function openCompleteModal(s: PreventiveScheduleRow) {
    activeCompleteSchedule.value = s;
    completeForm.clearErrors();
    completeForm.result_summary = s.result_summary ?? '';
    showCompleteModal.value = true;
}

function closeCompleteModal() {
    showCompleteModal.value = false;
    activeCompleteSchedule.value = null;
}

function submitComplete() {
    if (!activeCompleteSchedule.value) return;
    completeForm.post(
        `/bts-bsc/preventive/${activeCompleteSchedule.value.id}/complete`,
        {
            preserveScroll: true,
            onSuccess: () => {
                closeCompleteModal();
            },
        },
    );
}

function formatMonthLabel(ym: string): string {
    if (!/^\d{4}-\d{2}$/.test(ym)) return ym;
    const [y, m] = ym.split('-').map(Number);
    const months = [
        'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember',
    ];
    return `${months[(m ?? 1) - 1] ?? m} ${y}`;
}
</script>

<template>
    <Head title="Data BTS/BSC & Jadwal Preventive" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2">
                    <h1
                        class="text-2xl font-bold tracking-tight text-foreground"
                    >
                        Data BTS / BSC
                    </h1>
                    <span
                        class="rounded-full bg-[#fb4f00]/10 px-2.5 py-0.5 text-xs font-semibold text-[#fb4f00]"
                    >
                        {{ btsList.length }} Site
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Kelola data BTS/BSC, jatah preventive bulanan, dan penjadwalan tim teknisi.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <Link
                    v-if="canSchedulePreventive"
                    href="/work-orders/rekap-kegiatan"
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-card px-3.5 py-2 text-xs font-semibold text-foreground shadow-2xs transition-all hover:bg-muted active:scale-95"
                >
                    <CalendarCheck2 class="size-4 text-[#fb4f00]" />
                    <span>Rekap Kegiatan</span>
                </Link>
                <span
                    class="rounded-xl border border-border bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground shadow-2xs"
                >
                    Peran:
                    <span class="font-semibold text-foreground">{{
                        roleLabel
                    }}</span>
                </span>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-[#fb4f00]/25 transition-all hover:brightness-105 active:scale-95 disabled:pointer-events-none disabled:opacity-50"
                    :disabled="!canManage"
                    @click="openAdd"
                >
                    <Plus class="size-4" /> Tambah BTS/BSC
                </button>
            </div>
        </div>

        <div
            v-if="!canManage"
            class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-xs text-amber-700 dark:text-amber-300"
        >
            Peran Teknisi hanya dapat melihat data BTS/BSC (tanpa tambah, edit, atau hapus).
        </div>

        <!-- Daftar Titik BTS/BSC + Jatah Preventive -->
        <div class="rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div
                class="flex flex-col gap-3 border-b border-border/70 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2.5">
                    <div class="rounded-xl bg-[#fb4f00]/10 p-2 text-[#fb4f00]">
                        <RadioTower class="size-4" />
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-foreground">
                            Daftar Titik BTS/BSC &amp; Jatah Preventive
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Jatah visit bulanan otomatis berulang setiap bulan
                        </p>
                    </div>
                </div>
                <div class="relative w-full sm:w-72">
                    <Search
                        class="pointer-events-none absolute top-2 left-3 size-3.5 text-muted-foreground"
                    />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari ID, nama site, alamat..."
                        class="w-full rounded-xl border border-border bg-background py-1.5 pr-8 pl-8.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                    />
                    <button
                        v-if="search"
                        class="absolute top-2 right-2.5 text-muted-foreground hover:text-foreground"
                        @click="search = ''"
                    >
                        <X class="size-3.5" />
                    </button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-border/60 bg-muted/40 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">ID</th>
                            <th class="px-4 py-3">Nama Site BTS/BSC</th>
                            <th class="px-4 py-3">Alamat Lokasi</th>
                            <th class="px-4 py-3">Jatah Preventive</th>
                            <th v-if="canSchedulePreventive" class="px-4 py-3">Progress ({{ formatMonthLabel(preventiveSummary.month) }})</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/50 text-xs">
                        <tr
                            v-for="r in filtered"
                            :key="r.id"
                            class="transition-colors hover:bg-[#fb4f00]/[0.02] dark:hover:bg-[#fb4f00]/[0.05]"
                        >
                            <td
                                class="px-4 py-3 font-mono font-medium whitespace-nowrap text-muted-foreground"
                            >
                                {{ r.id }}
                            </td>
                            <td
                                class="min-w-[170px] px-4 py-3 font-bold text-foreground"
                            >
                                {{ r.nama }}
                            </td>
                            <td
                                class="min-w-[230px] px-4 py-3 text-muted-foreground"
                            >
                                {{ r.alamat }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="r.monthly_visit_quota > 0"
                                    class="inline-flex items-center gap-1 rounded-full border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-2.5 py-0.5 text-[11px] font-bold text-[#fb4f00]"
                                >
                                    <Calendar class="size-3" />
                                    {{ r.monthly_visit_quota }}x / Bulan
                                </span>
                                <span v-else class="text-muted-foreground">-</span>
                            </td>
                            <td v-if="canSchedulePreventive" class="min-w-[170px] px-4 py-3">
                                <button
                                    v-if="r.monthly_visit_quota > 0"
                                    type="button"
                                    class="w-full text-left group"
                                    @click="focusBtsSchedule(r.id)"
                                >
                                    <div class="flex items-center justify-between text-[11px]">
                                        <span class="font-semibold text-foreground group-hover:text-[#fb4f00]">
                                            {{ r.preventive_progress?.completed ?? 0 }} / {{ r.monthly_visit_quota }} Selesai
                                        </span>
                                        <span class="text-muted-foreground">
                                            {{ (r.preventive_progress?.scheduled ?? 0) + (r.preventive_progress?.in_progress ?? 0) }} terjadwal
                                        </span>
                                    </div>
                                    <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            class="h-full rounded-full bg-emerald-500 transition-all"
                                            :style="{
                                                width: `${Math.min(100, Math.round(((r.preventive_progress?.completed ?? 0) / Math.max(1, r.monthly_visit_quota)) * 100))}%`,
                                            }"
                                        ></div>
                                    </div>
                                </button>
                                <span v-else class="text-muted-foreground">-</span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="
                                        r.status === 'Aktif'
                                            ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                            : 'bg-slate-500/15 text-slate-600 dark:text-slate-400'
                                    "
                                >
                                    {{ r.status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button
                                        class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2 py-1 text-xs font-medium transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00] disabled:opacity-40"
                                        :disabled="!canManage"
                                        @click="openEdit(r)"
                                    >
                                        <Pencil class="size-3" /> Edit
                                    </button>
                                    <button
                                        class="inline-flex items-center gap-1 rounded-lg border border-destructive/20 bg-background px-2 py-1 text-xs font-medium text-destructive transition-colors hover:bg-destructive/10 disabled:opacity-40"
                                        :disabled="!canManage"
                                        @click="destroy(r)"
                                    >
                                        <Trash2 class="size-3" /> Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filtered.length">
                            <td
                                :colspan="canSchedulePreventive ? 7 : 6"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                Tidak ada data BTS/BSC yang sesuai.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                class="border-t border-border/70 px-4 py-2.5 text-xs text-muted-foreground"
            >
                Total {{ filtered.length }} data BTS/BSC<template v-if="canSchedulePreventive"> · Total jatah preventive {{ formatMonthLabel(preventiveSummary.month) }}: <strong class="text-foreground">{{ preventiveSummary.monthly_total_quota }} visit</strong> ({{ preventiveSummary.monthly_completed }} selesai)</template>.
            </div>
        </div>

        <!-- Jadwal Preventive Mingguan BTS/BSC (Khusus SPV & Manager) -->
        <div
            v-if="canSchedulePreventive"
            id="jadwal-preventive-section"
            class="rounded-2xl border border-border/80 bg-card shadow-2xs"
        >
            <div
                class="flex flex-col gap-3 border-b border-border/70 p-4 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex items-center gap-2.5">
                    <div class="rounded-xl bg-emerald-500/10 p-2 text-emerald-600 dark:text-emerald-400">
                        <CalendarCheck2 class="size-4" />
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-foreground">
                            Jadwal Preventive Mingguan — {{ preventiveSummary.selected_week_meta?.label ?? `Minggu ${preventiveSummary.selected_week}` }} ({{ formatMonthLabel(preventiveSummary.month) }})
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Dijadwalkan hari kerja <strong>Senin – Jumat</strong>
                            <template v-if="preventiveSummary.selected_week_meta">
                                ({{ preventiveSummary.selected_week_meta.range_label }})
                            </template>.
                            Jadwal yang belum selesai otomatis lanjut ke minggu berikutnya.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="selectedMonth"
                        type="month"
                        class="rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground outline-hidden focus:border-[#fb4f00]"
                        @change="changeMonth"
                    />
                    <select
                        v-model="filterScheduleBts"
                        class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                    >
                        <option value="">Semua BTS/BSC</option>
                        <option v-for="b in btsList" :key="b.id" :value="String(b.id)">
                            {{ b.nama }} ({{ b.monthly_visit_quota }}x)
                        </option>
                    </select>
                    <select
                        v-model="filterScheduleStatus"
                        class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                    >
                        <option value="">Semua Status</option>
                        <option value="PENDING_SCHEDULE">Menunggu Jadwal SPV</option>
                        <option value="SCHEDULED">Terjadwal</option>
                        <option value="IN_PROGRESS">Sedang Dikerjakan</option>
                        <option value="COMPLETED">Selesai</option>
                    </select>
                </div>
            </div>

            <!-- Tab Minggu 1 - Minggu 4 (Senin - Jumat) -->
            <div
                v-if="weeklyTabs && weeklyTabs.length > 0"
                class="grid grid-cols-2 gap-2 border-b border-border/60 bg-muted/15 p-3 lg:grid-cols-4"
            >
                <button
                    v-for="tab in weeklyTabs"
                    :key="tab.week"
                    type="button"
                    class="flex flex-col rounded-xl border p-3 text-left transition-all"
                    :class="
                        preventiveSummary.selected_week === tab.week
                            ? 'border-[#fb4f00] bg-[#fb4f00]/10 ring-1 ring-[#fb4f00]'
                            : 'border-border/80 bg-background hover:border-[#fb4f00]/40'
                    "
                    @click="selectWeek(tab.week)"
                >
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-xs font-bold text-foreground">
                            {{ tab.label }}
                            <span
                                v-if="tab.is_current"
                                class="ml-1 rounded bg-[#fb4f00] px-1.5 py-0.5 text-[9px] font-bold text-white"
                            >
                                Aktif
                            </span>
                        </span>
                        <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-foreground">
                            {{ tab.total }} jadwal
                        </span>
                    </div>
                    <span class="mt-1 text-[11px] text-muted-foreground">
                        {{ tab.range_label }}
                    </span>
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                        <span class="font-semibold text-emerald-600 dark:text-emerald-400">
                            {{ tab.completed }}/{{ tab.own_total }} selesai
                        </span>
                        <span
                            v-if="tab.carry_over_count > 0"
                            class="rounded-full bg-amber-500/15 px-1.5 py-0.5 font-bold text-amber-700 dark:text-amber-300"
                        >
                            +{{ tab.carry_over_count }} lanjutan
                        </span>
                    </div>
                </button>
            </div>

            <!-- Summary Strip -->
            <div class="flex flex-wrap items-center gap-2 border-b border-border/60 bg-muted/20 px-4 py-2.5 text-xs">
                <span class="rounded-full border border-border bg-background px-2.5 py-0.5 font-semibold text-foreground">
                    Jadwal Minggu Ini: {{ preventiveSummary.total_quota }}
                </span>
                <span
                    v-if="preventiveSummary.carry_over_count > 0"
                    class="rounded-full bg-rose-500/15 px-2.5 py-0.5 font-bold text-rose-600 dark:text-rose-400"
                >
                    Lanjutan Minggu Sebelumnya: {{ preventiveSummary.carry_over_count }}
                </span>
                <span class="rounded-full bg-slate-500/15 px-2.5 py-0.5 font-semibold text-slate-600 dark:text-slate-300">
                    Menunggu Jadwal: {{ preventiveSummary.pending_schedule }}
                </span>
                <span class="rounded-full bg-sky-500/15 px-2.5 py-0.5 font-semibold text-sky-600 dark:text-sky-400">
                    Terjadwal: {{ preventiveSummary.scheduled }}
                </span>
                <span class="rounded-full bg-amber-500/15 px-2.5 py-0.5 font-semibold text-amber-600 dark:text-amber-400">
                    Dikerjakan: {{ preventiveSummary.in_progress }}
                </span>
                <span class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 font-bold text-emerald-600 dark:text-emerald-400">
                    Selesai: {{ preventiveSummary.completed }}
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead
                        class="border-b border-border/60 bg-muted/40 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Kode &amp; Visit</th>
                            <th class="px-4 py-3">Site BTS/BSC</th>
                            <th class="px-4 py-3">Tanggal Jadwal</th>
                            <th class="px-4 py-3">Tim Teknisi</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Catatan / Hasil Kegiatan</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/50">
                        <tr
                            v-for="s in filteredSchedules"
                            :key="s.id"
                            class="transition-colors hover:bg-muted/20"
                            :class="s.is_carry_over ? 'bg-amber-500/[0.04]' : ''"
                        >
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-1.5 font-mono font-bold text-foreground">
                                    <span>{{ s.reference_code }}</span>
                                    <span
                                        v-if="s.is_carry_over"
                                        class="rounded-full bg-amber-500/15 px-1.5 py-0.5 font-sans text-[9px] font-bold text-amber-700 dark:text-amber-300"
                                    >
                                        Lanjutan Minggu {{ s.target_week }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-muted-foreground">
                                    Visit #{{ s.visit_sequence }} dari {{ s.bts_quota }} · Jatah Minggu {{ s.target_week }}
                                </div>
                            </td>
                            <td class="px-4 py-3 font-semibold text-foreground whitespace-nowrap">
                                {{ s.bts_nama }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="s.scheduled_date"
                                    class="inline-flex items-center gap-1 font-mono font-semibold text-foreground"
                                >
                                    <Calendar class="size-3.5 text-[#fb4f00]" />
                                    {{ s.scheduled_date }}
                                </span>
                                <span v-else class="italic text-muted-foreground">
                                    Belum dijadwalkan
                                </span>
                            </td>
                            <td class="min-w-[170px] px-4 py-3">
                                <div v-if="s.assigned_technician" class="space-y-0.5">
                                    <div class="font-semibold text-foreground">
                                        {{ s.assigned_technician.name }}
                                        <span class="ml-1 rounded bg-[#fb4f00]/10 px-1 py-0.5 text-[9px] font-bold text-[#fb4f00]">LEAD</span>
                                    </div>
                                    <div
                                        v-if="s.team_technicians.length > 0"
                                        class="flex flex-wrap gap-1 text-[10px] text-muted-foreground"
                                    >
                                        <span
                                            v-for="m in s.team_technicians"
                                            :key="m.id"
                                            class="rounded bg-muted px-1.5 py-0.5"
                                        >
                                            {{ m.name }}
                                        </span>
                                    </div>
                                </div>
                                <span v-else class="italic text-muted-foreground">
                                    Belum ditentukan
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="s.badge_class"
                                >
                                    {{ s.status_label }}
                                </span>
                                <div
                                    v-if="s.completed_at"
                                    class="mt-0.5 text-[10px] text-muted-foreground"
                                >
                                    {{ s.completed_at }}
                                </div>
                            </td>
                            <td class="max-w-[260px] px-4 py-3 text-muted-foreground">
                                <div v-if="s.result_summary" class="text-foreground">
                                    <span class="font-semibold text-emerald-600 dark:text-emerald-400">Hasil:</span>
                                    {{ s.result_summary }}
                                </div>
                                <div v-if="s.notes" class="mt-0.5 text-[11px]">
                                    <span class="font-medium">Instruksi:</span> {{ s.notes }}
                                </div>
                                <span v-if="!s.result_summary && !s.notes">-</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <button
                                        v-if="canSchedulePreventive && s.status !== 'COMPLETED'"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-2.5 py-1 text-[11px] font-semibold text-[#fb4f00] transition-colors hover:bg-[#fb4f00] hover:text-white"
                                        @click="openScheduleModal(s)"
                                    >
                                        <Users class="size-3" />
                                        {{ s.status === 'PENDING_SCHEDULE' ? 'Atur Jadwal' : 'Ubah Jadwal' }}
                                    </button>

                                    <button
                                        v-if="s.status === 'SCHEDULED' && canExecuteSchedule(s)"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg border border-amber-500/30 bg-amber-500/10 px-2.5 py-1 text-[11px] font-semibold text-amber-600 dark:text-amber-400 transition-colors hover:bg-amber-500 hover:text-white"
                                        @click="startPreventive(s)"
                                    >
                                        <Play class="size-3" />
                                        Mulai
                                    </button>

                                    <button
                                        v-if="(s.status === 'SCHEDULED' || s.status === 'IN_PROGRESS') && canExecuteSchedule(s)"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white transition-colors hover:bg-emerald-700"
                                        @click="openCompleteModal(s)"
                                    >
                                        <CheckCircle2 class="size-3" />
                                        Selesai
                                    </button>

                                    <span
                                        v-if="s.status === 'COMPLETED'"
                                        class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600 dark:text-emerald-400"
                                    >
                                        <CheckCircle2 class="size-3.5" />
                                        Tercatat
                                    </span>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filteredSchedules.length">
                            <td colspan="7" class="px-4 py-8 text-center text-muted-foreground">
                                Tidak ada jadwal preventive untuk filter yang dipilih.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit BTS/BSC -->
    <Teleport to="body">
        <div
            v-if="showForm"
            class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
        >
            <div class="absolute inset-0 bg-black/50" @click="closeForm"></div>
            <div
                class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border bg-card shadow-xl sm:max-w-lg sm:rounded-xl"
            >
                <div
                    class="flex items-center justify-between border-b px-4 py-3"
                >
                    <div>
                        <h2 class="font-medium">
                            {{ editingId ? 'Edit BTS/BSC' : 'Tambah BTS/BSC' }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Hanya Admin, SPV, dan Manager yang dapat menambah atau mengubah data.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 hover:bg-muted"
                        @click="closeForm"
                        aria-label="Tutup"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <form class="overflow-y-auto p-4" @submit.prevent="submit">
                    <div class="grid gap-3">
                        <div class="grid gap-1">
                            <label
                                class="text-xs font-medium text-muted-foreground"
                                >ID</label
                            >
                            <input
                                :value="editingId ?? 'Otomatis'"
                                type="text"
                                readonly
                                class="rounded-md border bg-muted/40 px-3 py-2 text-sm"
                            />
                        </div>
                        <div class="grid gap-1">
                            <label
                                class="text-xs font-medium text-muted-foreground"
                                >Nama BTS/BSC
                                <span class="text-destructive">*</span></label
                            >
                            <input
                                v-model="form.nama"
                                type="text"
                                required
                                placeholder="Contoh: POP Nutana"
                                class="rounded-md border bg-background px-3 py-2 text-sm"
                            />
                            <p
                                v-if="form.errors.nama"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.nama }}
                            </p>
                        </div>
                        <div class="grid gap-1">
                            <label
                                class="text-xs font-medium text-muted-foreground"
                                >Alamat
                                <span class="text-destructive">*</span></label
                            >
                            <textarea
                                v-model="form.alamat"
                                rows="3"
                                required
                                placeholder="Alamat lokasi BTS/BSC"
                                class="rounded-md border bg-background px-3 py-2 text-sm"
                            ></textarea>
                            <p
                                v-if="form.errors.alamat"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.alamat }}
                            </p>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid gap-1">
                                <label
                                    class="text-xs font-medium text-muted-foreground"
                                    >Status
                                    <span class="text-destructive">*</span></label
                                >
                                <select
                                    v-model="form.status"
                                    required
                                    class="rounded-md border bg-background px-3 py-2 text-sm"
                                >
                                    <option
                                        v-for="status in statuses"
                                        :key="status"
                                        :value="status"
                                    >
                                        {{ status }}
                                    </option>
                                </select>
                                <p
                                    v-if="form.errors.status"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.status }}
                                </p>
                            </div>
                            <div class="grid gap-1">
                                <label
                                    class="text-xs font-medium text-muted-foreground"
                                    >Jatah Preventive / Bulan</label
                                >
                                <input
                                    v-model.number="form.monthly_visit_quota"
                                    type="number"
                                    min="0"
                                    max="31"
                                    placeholder="0"
                                    class="rounded-md border bg-background px-3 py-2 text-sm"
                                />
                                <p
                                    v-if="form.errors.monthly_visit_quota"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.monthly_visit_quota }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div
                        class="mt-4 flex flex-col-reverse gap-2 border-t pt-4 sm:flex-row sm:justify-end"
                    >
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-muted"
                            @click="closeForm"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:opacity-50"
                        >
                            {{
                                form.processing
                                    ? 'Menyimpan...'
                                    : editingId
                                      ? 'Simpan Perubahan'
                                      : 'Simpan'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Atur Jadwal & Tim Preventive (SPV/Manager) -->
        <div
            v-if="showScheduleModal && activeSchedule"
            class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
        >
            <div class="absolute inset-0 bg-black/50" @click="closeScheduleModal"></div>
            <div
                class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border bg-card shadow-xl sm:max-w-lg sm:rounded-xl"
            >
                <div class="flex items-center justify-between border-b px-4 py-3">
                    <div>
                        <h2 class="font-semibold text-foreground">
                            Atur Jadwal Preventive — {{ activeSchedule.bts_nama }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ activeSchedule.reference_code }} · Visit #{{ activeSchedule.visit_sequence }} dari {{ activeSchedule.bts_quota }} ({{ formatMonthLabel(activeSchedule.period_month) }})
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 hover:bg-muted"
                        @click="closeScheduleModal"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <form class="overflow-y-auto p-4 space-y-3" @submit.prevent="submitSchedule">
                    <div class="grid gap-1">
                        <label class="text-xs font-medium text-muted-foreground">
                            Tanggal Jadwal (Senin – Jumat) <span class="text-destructive">*</span>
                        </label>
                        <input
                            v-model="scheduleForm.scheduled_date"
                            type="date"
                            required
                            class="rounded-md border bg-background px-3 py-2 text-sm"
                        />
                        <p class="text-[11px] text-muted-foreground">
                            Pilih hari kerja (Senin–Jumat)<template v-if="preventiveSummary.selected_week_meta"> · Rentang {{ preventiveSummary.selected_week_meta.label }}: {{ preventiveSummary.selected_week_meta.range_label }}</template>.
                        </p>
                        <p v-if="scheduleForm.errors.scheduled_date" class="text-xs text-destructive">
                            {{ scheduleForm.errors.scheduled_date }}
                        </p>
                    </div>

                    <div class="grid gap-1">
                        <label class="text-xs font-medium text-muted-foreground">
                            Lead Teknisi <span class="text-destructive">*</span>
                        </label>
                        <select
                            v-model="scheduleForm.assigned_technician_id"
                            required
                            class="rounded-md border bg-background px-3 py-2 text-sm"
                        >
                            <option value="">-- Pilih Lead Teknisi --</option>
                            <option v-for="t in technicians" :key="t.id" :value="t.id">
                                {{ t.name }} ({{ t.role_label }})
                            </option>
                        </select>
                        <p v-if="scheduleForm.errors.assigned_technician_id" class="text-xs text-destructive">
                            {{ scheduleForm.errors.assigned_technician_id }}
                        </p>
                    </div>

                    <div v-if="technicians.length > 1" class="grid gap-1.5">
                        <label class="text-xs font-medium text-muted-foreground">
                            Anggota Tim Tambahan (Opsional)
                        </label>
                        <div class="grid max-h-36 gap-1.5 overflow-y-auto rounded-md border bg-muted/20 p-2.5">
                            <label
                                v-for="t in technicians.filter((u) => u.id !== Number(scheduleForm.assigned_technician_id))"
                                :key="t.id"
                                class="flex cursor-pointer items-center gap-2 text-xs"
                            >
                                <input
                                    type="checkbox"
                                    :checked="scheduleForm.team_technician_ids.includes(t.id)"
                                    class="rounded border-border"
                                    @change="toggleTeamMember(t.id)"
                                />
                                <span class="font-medium text-foreground">{{ t.name }}</span>
                                <span class="text-[10px] text-muted-foreground">({{ t.role_label }})</span>
                            </label>
                        </div>
                    </div>

                    <div class="grid gap-1">
                        <label class="text-xs font-medium text-muted-foreground">
                            Catatan / Instruksi Preventive
                        </label>
                        <textarea
                            v-model="scheduleForm.notes"
                            rows="3"
                            placeholder="Contoh: Cek power, baterai backup, kebersihan rak, suhu ruangan, redaman optik..."
                            class="rounded-md border bg-background px-3 py-2 text-sm"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-2 border-t pt-3">
                        <button
                            type="button"
                            class="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-muted"
                            @click="closeScheduleModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="scheduleForm.processing"
                            class="rounded-md bg-[#fb4f00] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e04600] disabled:opacity-50"
                        >
                            {{ scheduleForm.processing ? 'Menyimpan...' : 'Simpan Jadwal' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Selesai & Hasil Kegiatan Preventive -->
        <div
            v-if="showCompleteModal && activeCompleteSchedule"
            class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
        >
            <div class="absolute inset-0 bg-black/50" @click="closeCompleteModal"></div>
            <div
                class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border bg-card shadow-xl sm:max-w-lg sm:rounded-xl"
            >
                <div class="flex items-center justify-between border-b px-4 py-3">
                    <div>
                        <h2 class="font-semibold text-foreground">
                            Laporan Hasil Preventive — {{ activeCompleteSchedule.bts_nama }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ activeCompleteSchedule.reference_code }} · Visit #{{ activeCompleteSchedule.visit_sequence }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 hover:bg-muted"
                        @click="closeCompleteModal"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <form class="overflow-y-auto p-4 space-y-3" @submit.prevent="submitComplete">
                    <div class="rounded-lg border border-emerald-500/20 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-700 dark:text-emerald-300">
                        Setelah disimpan, hasil kegiatan preventive ini akan otomatis tercatat pada menu <strong>Rekap Kegiatan</strong>.
                    </div>

                    <div class="grid gap-1">
                        <label class="text-xs font-medium text-muted-foreground">
                            Hasil Kegiatan / Kondisi Site <span class="text-destructive">*</span>
                        </label>
                        <textarea
                            v-model="completeForm.result_summary"
                            rows="4"
                            required
                            placeholder="Tuliskan hasil pengecekan perangkat, suhu, kelistrikan/UPS, redaman, pembersihan, atau temuan di lapangan..."
                            class="rounded-md border bg-background px-3 py-2 text-sm"
                        ></textarea>
                        <p v-if="completeForm.errors.result_summary" class="text-xs text-destructive">
                            {{ completeForm.errors.result_summary }}
                        </p>
                    </div>

                    <div class="flex justify-end gap-2 border-t pt-3">
                        <button
                            type="button"
                            class="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-muted"
                            @click="closeCompleteModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="completeForm.processing"
                            class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                            {{ completeForm.processing ? 'Menyimpan...' : 'Simpan & Tandai Selesai' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
