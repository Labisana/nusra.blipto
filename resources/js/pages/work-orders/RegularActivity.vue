<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Calendar,
    CalendarCheck2,
    CheckCircle2,
    Clock,
    Filter,
    MapPin,
    Play,
    RadioTower,
    RotateCcw,
    Search,
    User,
    Users,
    X,
} from '@lucide/vue';
import { ref } from 'vue';
import { useRole } from '@/composables/useRole';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Work Order', href: '/work-orders' },
            { title: 'Reguler Activity', href: '/work-orders/reguler-activity' },
        ],
    },
});

type ScheduleRow = {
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
    team_technicians: { id: number; name: string; email: string }[];
    status: string;
    status_label: string;
    badge_class: string;
    started_at: string | null;
    completed_at: string | null;
    notes: string | null;
    result_summary: string | null;
    assigner_name: string;
    completer_name: string | null;
    can_execute: boolean;
};

const props = defineProps<{
    schedules: ScheduleRow[];
    summary: {
        month: string;
        total: number;
        scheduled: number;
        in_progress: number;
        completed: number;
    };
    btsOptions: { id: number; nama: string }[];
    technicians: { id: number; name: string }[];
    isTeknisi: boolean;
    filters: {
        month: string;
        status: string;
        bts_bsc_id: number | null;
        technician_id: number | null;
        q: string;
    };
}>();

const { isSpv, isManager } = useRole();

const month = ref(props.filters.month);
const status = ref(props.filters.status || 'semua');
const btsId = ref(props.filters.bts_bsc_id ? String(props.filters.bts_bsc_id) : '');
const techId = ref(props.filters.technician_id ? String(props.filters.technician_id) : '');
const search = ref(props.filters.q || '');

const showCompleteModal = ref(false);
const activeSchedule = ref<ScheduleRow | null>(null);
const completeForm = useForm({
    result_summary: '',
});

function applyFilters() {
    router.get(
        '/work-orders/reguler-activity',
        {
            month: month.value,
            status: status.value,
            bts_bsc_id: btsId.value || undefined,
            technician_id: techId.value || undefined,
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
    status.value = 'semua';
    btsId.value = '';
    techId.value = '';
    search.value = '';
    applyFilters();
}

function startActivity(s: ScheduleRow) {
    router.post(
        `/bts-bsc/preventive/${s.id}/start`,
        {},
        { preserveScroll: true },
    );
}

function openCompleteModal(s: ScheduleRow) {
    activeSchedule.value = s;
    completeForm.clearErrors();
    completeForm.result_summary = s.result_summary ?? '';
    showCompleteModal.value = true;
}

function closeCompleteModal() {
    showCompleteModal.value = false;
    activeSchedule.value = null;
}

function submitComplete() {
    if (!activeSchedule.value) return;
    completeForm.post(
        `/bts-bsc/preventive/${activeSchedule.value.id}/complete`,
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
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    return `${months[(m ?? 1) - 1] ?? m} ${y}`;
}
</script>

<template>
    <Head title="Reguler Activity" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6 pb-20">
        <!-- Header -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <div class="flex size-9 items-center justify-center rounded-xl bg-[#fb4f00]/10 text-[#fb4f00]">
                        <CalendarCheck2 class="size-5" />
                    </div>
                    <h1 class="text-2xl font-bold tracking-tight text-foreground">
                        Reguler Activity
                    </h1>
                    <span class="rounded-full bg-[#fb4f00]/10 px-2.5 py-0.5 text-xs font-semibold text-[#fb4f00]">
                        {{ formatMonthLabel(summary.month) }}
                    </span>
                </div>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{
                        isTeknisi
                            ? 'Daftar jadwal preventive / visit rutin yang diberikan oleh SPV untuk Anda kerjakan.'
                            : 'Daftar seluruh jadwal preventive / visit rutin yang telah ditetapkan oleh SPV / Manager ke tim teknisi.'
                    }}
                </p>
            </div>

            <div v-if="isSpv || isManager" class="flex flex-wrap items-center gap-2">
                <Link
                    href="/bts-bsc"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-[#fb4f00]/25 transition-all hover:brightness-105 active:scale-95"
                >
                    <RadioTower class="size-4" />
                    <span>Atur Jadwal di BTS/BSC</span>
                </Link>
            </div>
        </div>

        <!-- KPI Cards -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <span class="text-xs font-medium text-muted-foreground">Total Jadwal SPV</span>
                <p class="mt-1.5 text-2xl font-bold text-foreground">{{ summary.total }}</p>
            </div>
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <span class="text-xs font-medium text-sky-600 dark:text-sky-400">Terjadwal</span>
                <p class="mt-1.5 text-2xl font-bold text-foreground">{{ summary.scheduled }}</p>
            </div>
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <span class="text-xs font-medium text-amber-600 dark:text-amber-400">Sedang Dikerjakan</span>
                <p class="mt-1.5 text-2xl font-bold text-foreground">{{ summary.in_progress }}</p>
            </div>
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <span class="text-xs font-medium text-emerald-600 dark:text-emerald-400">Selesai</span>
                <p class="mt-1.5 text-2xl font-bold text-foreground">{{ summary.completed }}</p>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
            <form class="flex flex-wrap items-center gap-2.5" @submit.prevent="applyFilters">
                <div class="relative min-w-[200px] flex-1">
                    <Search class="pointer-events-none absolute top-2.5 left-3 size-3.5 text-muted-foreground" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari site BTS/BSC, teknisi, catatan..."
                        class="w-full rounded-xl border border-border bg-background py-1.5 pr-3 pl-8.5 text-xs outline-hidden focus:border-[#fb4f00]"
                    />
                </div>

                <input
                    v-model="month"
                    type="month"
                    class="rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-semibold outline-hidden focus:border-[#fb4f00]"
                    @change="applyFilters"
                />

                <select
                    v-model="btsId"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                    @change="applyFilters"
                >
                    <option value="">Semua BTS/BSC</option>
                    <option v-for="b in btsOptions" :key="b.id" :value="String(b.id)">
                        {{ b.nama }}
                    </option>
                </select>

                <select
                    v-if="!isTeknisi && technicians.length > 0"
                    v-model="techId"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                    @change="applyFilters"
                >
                    <option value="">Semua Teknisi</option>
                    <option v-for="t in technicians" :key="t.id" :value="String(t.id)">
                        {{ t.name }}
                    </option>
                </select>

                <select
                    v-model="status"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                    @change="applyFilters"
                >
                    <option value="semua">Semua Status</option>
                    <option value="SCHEDULED">Terjadwal</option>
                    <option value="IN_PROGRESS">Sedang Dikerjakan</option>
                    <option value="COMPLETED">Selesai</option>
                </select>

                <button
                    type="submit"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-[#fb4f00] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-[#e04600]"
                >
                    <Filter class="size-3.5" />
                    Terapkan
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
                    @click="resetFilters"
                >
                    <RotateCcw class="size-3.5" />
                    Reset
                </button>
            </form>
        </div>

        <!-- Daftar Jadwal Reguler Activity -->
        <div class="grid gap-3">
            <div
                v-for="s in schedules"
                :key="s.id"
                class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs transition-all hover:border-[#fb4f00]/30"
                :class="s.is_carry_over ? 'border-amber-500/40 bg-amber-500/[0.02]' : ''"
            >
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-[#fb4f00]">
                                {{ s.reference_code }}
                            </span>
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="s.badge_class"
                            >
                                {{ s.status_label }}
                            </span>
                            <span class="rounded-full border border-border bg-muted/40 px-2 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                Visit #{{ s.visit_sequence }} / {{ s.bts_quota }} · Minggu {{ s.target_week }}
                            </span>
                            <span
                                v-if="s.is_carry_over"
                                class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300"
                            >
                                Lanjutan Minggu {{ s.target_week }}
                            </span>
                        </div>

                        <h2 class="text-sm font-bold text-foreground">
                            {{ s.bts_nama }}
                        </h2>

                        <p class="flex items-start gap-1.5 text-xs text-muted-foreground">
                            <MapPin class="mt-0.5 size-3.5 shrink-0" />
                            <span>{{ s.bts_alamat }}</span>
                        </p>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-1 text-xs text-muted-foreground">
                            <span class="inline-flex items-center gap-1 font-semibold text-foreground">
                                <Calendar class="size-3.5 text-[#fb4f00]" />
                                Jadwal: {{ s.scheduled_date }}
                            </span>
                            <span v-if="s.assigned_technician" class="inline-flex items-center gap-1">
                                <User class="size-3.5 text-[#fb4f00]" />
                                Lead: <strong class="text-foreground">{{ s.assigned_technician.name }}</strong>
                            </span>
                            <span v-if="s.team_technicians.length > 0" class="inline-flex items-center gap-1">
                                <Users class="size-3.5 text-sky-500" />
                                Tim: {{ s.team_technicians.map((m) => m.name).join(', ') }}
                            </span>
                            <span class="inline-flex items-center gap-1 text-[11px]">
                                <Clock class="size-3" />
                                Dijadwalkan oleh: {{ s.assigner_name }}
                            </span>
                        </div>

                        <div
                            v-if="s.notes"
                            class="mt-2 rounded-xl border border-border/60 bg-muted/25 px-3 py-2 text-xs text-foreground"
                        >
                            <span class="font-semibold text-muted-foreground">Instruksi SPV:</span>
                            {{ s.notes }}
                        </div>

                        <div
                            v-if="s.result_summary"
                            class="mt-2 rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-800 dark:text-emerald-200"
                        >
                            <span class="font-bold">Hasil Kegiatan ({{ s.completed_at }}):</span>
                            {{ s.result_summary }}
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                        <button
                            v-if="s.status === 'SCHEDULED' && s.can_execute"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2 text-xs font-semibold text-amber-700 transition-colors hover:bg-amber-500 hover:text-white dark:text-amber-300"
                            @click="startActivity(s)"
                        >
                            <Play class="size-3.5" />
                            Mulai Kegiatan
                        </button>

                        <button
                            v-if="(s.status === 'SCHEDULED' || s.status === 'IN_PROGRESS') && s.can_execute"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-emerald-700"
                            @click="openCompleteModal(s)"
                        >
                            <CheckCircle2 class="size-3.5" />
                            Selesai &amp; Isi Hasil
                        </button>

                        <span
                            v-if="s.status === 'COMPLETED'"
                            class="inline-flex items-center gap-1 rounded-xl bg-emerald-500/10 px-3 py-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                        >
                            <CheckCircle2 class="size-4" />
                            Tercatat di Rekap Kegiatan
                        </span>
                    </div>
                </div>
            </div>

            <div
                v-if="schedules.length === 0"
                class="rounded-2xl border border-border bg-card p-10 text-center text-xs text-muted-foreground"
            >
                <CalendarCheck2 class="mx-auto mb-2 size-8 text-muted-foreground/40" />
                <p class="font-semibold text-foreground">
                    Belum ada jadwal Reguler Activity yang diberikan oleh SPV untuk periode ini.
                </p>
                <p class="mt-1">
                    Jadwal akan muncul otomatis di sini setelah SPV / Manager menentukan tanggal dan tim teknisi pada menu Data BTS/BSC.
                </p>
            </div>
        </div>
    </div>

    <!-- Modal Input Hasil Kegiatan -->
    <Teleport to="body">
        <div
            v-if="showCompleteModal && activeSchedule"
            class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
        >
            <div class="absolute inset-0 bg-black/50" @click="closeCompleteModal"></div>
            <div class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border bg-card shadow-xl sm:max-w-lg sm:rounded-xl">
                <div class="flex items-center justify-between border-b px-4 py-3">
                    <div>
                        <h2 class="font-semibold text-foreground">
                            Laporan Hasil Reguler Activity — {{ activeSchedule.bts_nama }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ activeSchedule.reference_code }} · Visit #{{ activeSchedule.visit_sequence }}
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
                        Setelah disimpan, hasil kegiatan ini akan otomatis tercatat pada menu <strong>Rekap Kegiatan</strong>.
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
