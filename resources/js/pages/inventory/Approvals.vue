<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowDownToLine,
    ArrowRight,
    ArrowUpFromLine,
    CalendarCheck2,
    Check,
    CheckCircle2,
    ClipboardList,
    Clock,
    Copy,
    ExternalLink,
    Eye,
    FileDown,
    MessageCircle,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    X,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import DocxPreviewModal from '@/components/DocxPreviewModal.vue';
import SignaturePad from '@/components/SignaturePad.vue';
import WhatsAppReportModal from '@/components/WhatsAppReportModal.vue';
import { useRole } from '@/composables/useRole';
import type { StockTransaction, WhatsAppReport } from '@/types/inventory';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Approval Hub', href: '/persetujuan' },
        ],
    },
});

type PendingWorkOrderItem = {
    id: number;
    wo_number: string;
    type: string;
    type_label: string;
    customer_name: string;
    customer_alamat: string;
    technician_name: string;
    submitted_at: string | null;
    technical_summary: string | null;
    docx_url: string | null;
    verify_endpoint: string;
};

type PendingRegularActivityItem = {
    uid: string;
    id: number;
    kind: 'bts' | 'infra' | 'customers' | 'maintenance';
    type_label: string;
    reference_code: string;
    title: string;
    subtitle: string;
    technician_name: string;
    submitted_at: string;
    result_summary: string | null;
    docx_url: string | null;
    needs_supervisor_signature: boolean;
    validate_endpoint: string;
    source_url: string;
};

const props = defineProps<{
    pending: StockTransaction[];
    pendingWorkOrders: PendingWorkOrderItem[];
    pendingRegularActivities: PendingRegularActivityItem[];
    history: StockTransaction[];
    initialTab?: 'all' | 'regular' | 'work_orders' | 'transactions' | 'history';
    stats: {
        pending_all: number;
        pending_total: number;
        pending_wo_total: number;
        pending_regular_total: number;
        pending_in: number;
        pending_out: number;
        approved_today: number;
        rejected_today: number;
    };
}>();

const { canApprove } = useRole();
const page = usePage();
const currentUserName = computed(() => (page.props as any)?.auth?.user?.name || '');

// Filter & Tab states
const activeTab = ref<'all' | 'regular' | 'work_orders' | 'transactions' | 'history'>(
    props.initialTab || 'all',
);
const directionFilter = ref<'all' | 'in' | 'out'>('all');
const search = ref('');

// Rejection Modal state (Transaksi Gudang)
const showRejectModal = ref(false);
const rejectingTransaction = ref<StockTransaction | null>(null);
const rejectionReason = ref('');
const isRejecting = ref(false);

// WhatsApp Report Modal state
const showWhatsAppModal = ref(false);
const activeWhatsAppReport = ref<WhatsAppReport | null>(null);

// Validation Modal state (Reguler Activity + TTD Atasan)
const showRegularValidationModal = ref(false);
const activeRegularTarget = ref<PendingRegularActivityItem | null>(null);
const regularValidationError = ref('');
const regularValidationForm = useForm({
    approved: true as boolean,
    notes: '',
    supervisor_signer_name: '',
    supervisor_signature: '',
});

// Verification Modal state (Work Order)
const showWoVerifyModal = ref(false);
const activeWoTarget = ref<PendingWorkOrderItem | null>(null);
const woVerifyError = ref('');
const woVerifyForm = useForm({
    approved: true as boolean,
    notes: '',
});

// Preview DOCX Modal state
const showDocxPreview = ref(false);
const previewDocxUrl = ref<string | null>(null);
const previewDocxTitle = ref('');
const previewDocxSubtitle = ref('');

function openDocxPreview(url: string, title: string, subtitle?: string) {
    previewDocxUrl.value = url;
    previewDocxTitle.value = title;
    previewDocxSubtitle.value = subtitle || '';
    showDocxPreview.value = true;
}

// Copy feedback state
const copiedRef = ref<string | null>(null);

function copyReference(refStr: string) {
    navigator.clipboard.writeText(refStr);
    copiedRef.value = refStr;
    setTimeout(() => {
        copiedRef.value = null;
    }, 2000);
}

// Filtered Regular Activities
const filteredRegularActivities = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return props.pendingRegularActivities;
    return props.pendingRegularActivities.filter((item) =>
        [
            item.reference_code,
            item.type_label,
            item.title,
            item.subtitle,
            item.technician_name,
            item.result_summary ?? '',
        ].some((v) => String(v).toLowerCase().includes(term)),
    );
});

// Filtered Work Orders
const filteredWorkOrders = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return props.pendingWorkOrders;
    return props.pendingWorkOrders.filter((wo) =>
        [
            wo.wo_number,
            wo.type_label,
            wo.customer_name,
            wo.customer_alamat,
            wo.technician_name,
            wo.technical_summary ?? '',
        ].some((v) => String(v).toLowerCase().includes(term)),
    );
});

// Filtered Stock Transactions
const currentTxList = computed(() => {
    return activeTab.value === 'history' ? props.history : props.pending;
});

const filteredTransactions = computed(() => {
    let list = currentTxList.value;

    if (directionFilter.value !== 'all') {
        list = list.filter((t) => t.direction === directionFilter.value);
    }

    const term = search.value.trim().toLowerCase();
    if (!term) return list;

    return list.filter((t) => {
        const matchesRef = t.reference.toLowerCase().includes(term);
        const matchesUser = (t.user?.name ?? '').toLowerCase().includes(term);
        const matchesCustomer = (t.customer?.nama_pelanggan ?? '')
            .toLowerCase()
            .includes(term);
        const matchesItem = t.items.some(
            (i) =>
                i.item_name.toLowerCase().includes(term) ||
                i.serials.some((s) => s.toLowerCase().includes(term)),
        );
        return matchesRef || matchesUser || matchesCustomer || matchesItem;
    });
});

const showRegularSection = computed(() => activeTab.value === 'all' || activeTab.value === 'regular');
const showWoSection = computed(() => activeTab.value === 'all' || activeTab.value === 'work_orders');
const showTxSection = computed(
    () => canApprove.value && (activeTab.value === 'all' || activeTab.value === 'transactions' || activeTab.value === 'history'),
);

const totalDisplayedCount = computed(() => {
    let count = 0;
    if (showRegularSection.value) count += filteredRegularActivities.value.length;
    if (showWoSection.value) count += filteredWorkOrders.value.length;
    if (showTxSection.value) count += filteredTransactions.value.length;
    return count;
});

// Actions: Transaksi Gudang
function approve(transaction: StockTransaction) {
    const isOut = transaction.direction === 'out';
    const confirmMsg = isOut
        ? `Setujui pengeluaran barang ${transaction.reference}? Stok unit dan serial number akan resmi dikeluarkan.`
        : `Setujui penerimaan barang ${transaction.reference}? Stok unit dan serial number akan resmi masuk ke sistem.`;

    if (!confirm(confirmMsg)) return;

    router.post(
        `/transaksi/${transaction.id}/setujui`,
        {},
        { preserveScroll: true },
    );
}

function openReject(transaction: StockTransaction) {
    rejectingTransaction.value = transaction;
    rejectionReason.value = '';
    showRejectModal.value = true;
}

function submitReject() {
    if (!rejectingTransaction.value) return;

    if (!rejectionReason.value.trim()) {
        alert(
            'Mohon cantumkan alasan penolakan agar tim teknis mengetahui kendalanya.',
        );
        return;
    }

    isRejecting.value = true;
    router.post(
        `/transaksi/${rejectingTransaction.value.id}/tolak`,
        { reason: rejectionReason.value },
        {
            preserveScroll: true,
            onFinish: () => {
                isRejecting.value = false;
                showRejectModal.value = false;
                rejectingTransaction.value = null;
            },
        },
    );
}

function openWhatsApp(t: StockTransaction) {
    activeWhatsAppReport.value = {
        id: t.id,
        reference: t.reference,
        direction: t.direction,
        direction_label:
            t.direction === 'in' ? 'BARANG MASUK' : 'BARANG KELUAR',
        activity: t.activity,
        date: t.transaction_date,
        user_name: t.user?.name ?? 'Teknisi',
        customer_name: t.customer?.nama_pelanggan ?? null,
        customer_type: t.customer?.tipe_pelanggan ?? null,
        status: t.status,
        status_label:
            t.status_label ??
            (t.status === 'pending'
                ? 'Menunggu Approval'
                : t.status === 'approved'
                  ? 'Disetujui'
                  : 'Ditolak'),
        note: t.note,
        items: t.items.map((line) => ({
            name: line.item_name,
            quantity: line.quantity,
            unit: 'unit',
            serials: line.serials,
        })),
    };
    showWhatsAppModal.value = true;
}

// Actions: Reguler Activity Validation + TTD Atasan
function openRegularValidation(item: PendingRegularActivityItem) {
    activeRegularTarget.value = item;
    regularValidationError.value = '';
    regularValidationForm.approved = true;
    regularValidationForm.notes = '';
    regularValidationForm.supervisor_signer_name = currentUserName.value;
    regularValidationForm.supervisor_signature = '';
    regularValidationForm.clearErrors();
    showRegularValidationModal.value = true;
}

function submitRegularValidation(approved: boolean) {
    if (!activeRegularTarget.value) return;
    regularValidationError.value = '';

    if (approved && activeRegularTarget.value.needs_supervisor_signature) {
        if (!regularValidationForm.supervisor_signer_name.trim()) {
            regularValidationError.value = 'Nama Atasan wajib diisi.';
            return;
        }
        if (!regularValidationForm.supervisor_signature) {
            regularValidationError.value =
                'Tanda Tangan Atasan wajib dibubuhkan untuk menyetujui kegiatan ini.';
            return;
        }
    }

    if (!approved && !regularValidationForm.notes.trim()) {
        regularValidationError.value =
            'Tuliskan alasan / catatan revisi untuk tim teknis.';
        return;
    }

    regularValidationForm.approved = approved;
    regularValidationForm.post(activeRegularTarget.value.validate_endpoint, {
        preserveScroll: true,
        onSuccess: () => {
            showRegularValidationModal.value = false;
            activeRegularTarget.value = null;
        },
        onError: (errors) => {
            regularValidationError.value =
                (Object.values(errors)[0] as string) ||
                'Gagal memproses validasi kegiatan.';
        },
    });
}

// Actions: Work Order Verification
function openWoVerify(wo: PendingWorkOrderItem) {
    activeWoTarget.value = wo;
    woVerifyError.value = '';
    woVerifyForm.approved = true;
    woVerifyForm.notes = '';
    woVerifyForm.clearErrors();
    showWoVerifyModal.value = true;
}

function submitWoVerify(approved: boolean) {
    if (!activeWoTarget.value) return;
    woVerifyError.value = '';

    if (!approved && !woVerifyForm.notes.trim()) {
        woVerifyError.value =
            'Tuliskan catatan revisi agar tim teknis mengetahui bagian yang perlu diperbaiki.';
        return;
    }

    woVerifyForm.approved = approved;
    woVerifyForm.post(activeWoTarget.value.verify_endpoint, {
        preserveScroll: true,
        onSuccess: () => {
            showWoVerifyModal.value = false;
            activeWoTarget.value = null;
        },
        onError: (errors) => {
            woVerifyError.value =
                (Object.values(errors)[0] as string) ||
                'Gagal memproses verifikasi Work Order.';
        },
    });
}
</script>

<template>
    <Head title="Approval Hub - Pusat Persetujuan & Validasi" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6 pb-20">
        <!-- Header Banner -->
        <div
            class="relative overflow-hidden rounded-2xl border border-border/80 bg-card p-6 shadow-xs"
        >
            <div
                class="pointer-events-none absolute -top-12 -right-12 size-56 rounded-full bg-gradient-to-br from-purple-500/20 via-[#fb4f00]/15 to-transparent blur-3xl"
            ></div>
            <div
                class="pointer-events-none absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-purple-600 via-[#fb4f00] to-transparent"
            ></div>

            <div
                class="relative z-10 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border border-purple-500/30 bg-purple-500/10 px-2.5 py-0.5 text-xs font-bold text-purple-600 dark:text-purple-400"
                        >
                            <ShieldCheck class="size-3.5" />
                            Approval Hub
                        </span>
                        <span
                            v-if="stats.pending_all > 0"
                            class="inline-flex items-center gap-1 rounded-full bg-[#fb4f00] px-2.5 py-0.5 text-[10px] font-extrabold text-white"
                        >
                            {{ stats.pending_all }} Menunggu Tindakan
                        </span>
                    </div>
                    <h1
                        class="mt-2 text-2xl font-bold tracking-tight text-foreground md:text-3xl"
                    >
                        Approval Hub Terpadu
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Pusat persetujuan transaksi gudang, verifikasi Work Order, serta validasi &amp; TTD Atasan untuk seluruh Reguler Activity tim teknis.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <Link
                        href="/persetujuan"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-semibold text-foreground transition-all hover:border-[#fb4f00]/40 hover:bg-[#fb4f00]/5 active:scale-95"
                    >
                        <RefreshCw class="size-3.5 text-muted-foreground" />
                        <span>Refresh Data</span>
                    </Link>
                </div>
            </div>
        </div>

        <!-- Metric Stat Cards -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <!-- 1. Total Pending All -->
            <button
                type="button"
                class="relative overflow-hidden rounded-2xl border bg-card p-5 text-left shadow-xs transition-all hover:border-[#fb4f00]/50"
                :class="activeTab === 'all' ? 'border-[#fb4f00] ring-1 ring-[#fb4f00]/30' : 'border-border/80'"
                @click="activeTab = 'all'"
            >
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-[#fb4f00]"></div>
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground">Total Menunggu</p>
                        <p class="mt-1.5 text-3xl font-extrabold text-[#fb4f00]">
                            {{ stats.pending_all }}
                        </p>
                    </div>
                    <div class="flex size-11 items-center justify-center rounded-xl bg-[#fb4f00]/15 text-[#fb4f00]">
                        <Clock class="size-6" />
                    </div>
                </div>
                <p class="mt-3 text-[11px] text-muted-foreground">
                    Seluruh approval &amp; validasi tertunda
                </p>
            </button>

            <!-- 2. Reguler Activity Pending -->
            <button
                type="button"
                class="relative overflow-hidden rounded-2xl border bg-card p-5 text-left shadow-xs transition-all hover:border-purple-500/50"
                :class="activeTab === 'regular' ? 'border-purple-500 ring-1 ring-purple-500/30' : 'border-border/80'"
                @click="activeTab = 'regular'"
            >
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-purple-600"></div>
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground">Reguler Activity</p>
                        <p class="mt-1.5 text-3xl font-extrabold text-purple-600 dark:text-purple-400">
                            {{ stats.pending_regular_total }}
                        </p>
                    </div>
                    <div class="flex size-11 items-center justify-center rounded-xl bg-purple-500/15 text-purple-600 dark:text-purple-400">
                        <CalendarCheck2 class="size-6" />
                    </div>
                </div>
                <p class="mt-3 text-[11px] text-muted-foreground">
                    Preventive BTS/Infra (+TTD), Visit, Maintenance
                </p>
            </button>

            <!-- 3. Work Order Pending -->
            <button
                type="button"
                class="relative overflow-hidden rounded-2xl border bg-card p-5 text-left shadow-xs transition-all hover:border-sky-500/50"
                :class="activeTab === 'work_orders' ? 'border-sky-500 ring-1 ring-sky-500/30' : 'border-border/80'"
                @click="activeTab = 'work_orders'"
            >
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-sky-600"></div>
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground">Verifikasi Work Order</p>
                        <p class="mt-1.5 text-3xl font-extrabold text-sky-600 dark:text-sky-400">
                            {{ stats.pending_wo_total }}
                        </p>
                    </div>
                    <div class="flex size-11 items-center justify-center rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400">
                        <ClipboardList class="size-6" />
                    </div>
                </div>
                <p class="mt-3 text-[11px] text-muted-foreground">
                    Instalasi Baru, Dismantle &amp; Request Visit
                </p>
            </button>

            <!-- 4. Transaksi Gudang Pending -->
            <button
                v-if="canApprove"
                type="button"
                class="relative overflow-hidden rounded-2xl border bg-card p-5 text-left shadow-xs transition-all hover:border-emerald-500/50"
                :class="activeTab === 'transactions' ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-border/80'"
                @click="activeTab = 'transactions'"
            >
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-emerald-500"></div>
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground">Transaksi Gudang</p>
                        <p class="mt-1.5 text-3xl font-extrabold text-emerald-600 dark:text-emerald-400">
                            {{ stats.pending_total }}
                        </p>
                    </div>
                    <div class="flex size-11 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                        <ArrowDownToLine class="size-6" />
                    </div>
                </div>
                <p class="mt-3 text-[11px] text-muted-foreground">
                    Masuk: {{ stats.pending_in }} · Keluar: {{ stats.pending_out }} · Hari ini: {{ stats.approved_today }} disetujui
                </p>
            </button>
            <div
                v-else
                class="relative overflow-hidden rounded-2xl border border-border/80 bg-card p-5 shadow-xs"
            >
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-emerald-500"></div>
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground">Akses Coordinator TS</p>
                        <p class="mt-1.5 text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                            Validasi &amp; TTD
                        </p>
                    </div>
                    <div class="flex size-11 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                        <ShieldCheck class="size-6" />
                    </div>
                </div>
                <p class="mt-3 text-[11px] text-muted-foreground">
                    Validasi laporan kegiatan &amp; Work Order tim teknis
                </p>
            </div>
        </div>

        <!-- Controls: Tabs, Filters, and Search -->
        <div
            class="flex flex-col gap-3 rounded-2xl border border-border/80 bg-card p-4 shadow-2xs lg:flex-row lg:items-center lg:justify-between"
        >
            <!-- Main Category Tabs -->
            <div class="flex flex-wrap items-center gap-1 rounded-xl bg-muted/60 p-1">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeTab === 'all'
                            ? 'bg-background text-[#fb4f00] shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'all'"
                >
                    <span>Semua Menunggu</span>
                    <span
                        v-if="stats.pending_all > 0"
                        class="rounded-full bg-[#fb4f00]/15 px-1.5 py-0.2 text-[10px] font-extrabold text-[#fb4f00]"
                    >
                        {{ stats.pending_all }}
                    </span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeTab === 'regular'
                            ? 'bg-background text-purple-600 shadow-xs dark:text-purple-400'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'regular'"
                >
                    <CalendarCheck2 class="size-3.5" />
                    <span>Reguler Activity</span>
                    <span
                        v-if="stats.pending_regular_total > 0"
                        class="rounded-full bg-purple-500/15 px-1.5 py-0.2 text-[10px] font-extrabold text-purple-600 dark:text-purple-400"
                    >
                        {{ stats.pending_regular_total }}
                    </span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeTab === 'work_orders'
                            ? 'bg-background text-sky-600 shadow-xs dark:text-sky-400'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'work_orders'"
                >
                    <ClipboardList class="size-3.5" />
                    <span>Work Order</span>
                    <span
                        v-if="stats.pending_wo_total > 0"
                        class="rounded-full bg-sky-500/15 px-1.5 py-0.2 text-[10px] font-extrabold text-sky-600 dark:text-sky-400"
                    >
                        {{ stats.pending_wo_total }}
                    </span>
                </button>

                <button
                    v-if="canApprove"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeTab === 'transactions'
                            ? 'bg-background text-emerald-600 shadow-xs dark:text-emerald-400'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'transactions'"
                >
                    <ArrowDownToLine class="size-3.5" />
                    <span>Transaksi Gudang</span>
                    <span
                        v-if="stats.pending_total > 0"
                        class="rounded-full bg-emerald-500/15 px-1.5 py-0.2 text-[10px] font-extrabold text-emerald-600 dark:text-emerald-400"
                    >
                        {{ stats.pending_total }}
                    </span>
                </button>

                <button
                    v-if="canApprove"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeTab === 'history'
                            ? 'bg-background text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'history'"
                >
                    <CheckCircle2 class="size-3.5" />
                    <span>Riwayat Transaksi</span>
                </button>
            </div>

            <!-- Direction Filter & Search -->
            <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                <div
                    v-if="canApprove && (activeTab === 'transactions' || activeTab === 'history')"
                    class="inline-flex rounded-xl border border-border bg-background p-0.5 text-xs"
                >
                    <button
                        type="button"
                        class="rounded-lg px-2.5 py-1 font-medium transition-colors"
                        :class="
                            directionFilter === 'all'
                                ? 'bg-muted font-bold text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="directionFilter = 'all'"
                    >
                        Semua
                    </button>
                    <button
                        type="button"
                        class="rounded-lg px-2.5 py-1 font-medium transition-colors"
                        :class="
                            directionFilter === 'in'
                                ? 'bg-emerald-500/15 font-bold text-emerald-600 dark:text-emerald-400'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="directionFilter = 'in'"
                    >
                        Masuk
                    </button>
                    <button
                        type="button"
                        class="rounded-lg px-2.5 py-1 font-medium transition-colors"
                        :class="
                            directionFilter === 'out'
                                ? 'bg-[#fb4f00]/15 font-bold text-[#fb4f00]'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="directionFilter = 'out'"
                    >
                        Keluar
                    </button>
                </div>

                <div class="relative w-full sm:w-64">
                    <Search
                        class="pointer-events-none absolute top-2 left-3 size-3.5 text-muted-foreground"
                    />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari ref, WO, pelanggan, teknisi..."
                        class="w-full rounded-xl border border-border bg-background py-1.5 pr-8 pl-8.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="absolute top-2 right-2.5 text-muted-foreground hover:text-foreground"
                        @click="search = ''"
                    >
                        <X class="size-3.5" />
                    </button>
                </div>
            </div>
        </div>

        <!-- ================================================================ -->
        <!-- SECTION 1: VALIDASI REGULER ACTIVITY (+ TTD ATASAN)              -->
        <!-- ================================================================ -->
        <div v-if="showRegularSection && filteredRegularActivities.length > 0" class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="flex items-center gap-2 text-sm font-extrabold text-foreground">
                    <CalendarCheck2 class="size-4 text-purple-600 dark:text-purple-400" />
                    <span>Validasi Reguler Activity ({{ filteredRegularActivities.length }})</span>
                </h2>
            </div>

            <div
                v-for="item in filteredRegularActivities"
                :key="item.uid"
                class="relative overflow-hidden rounded-2xl border border-purple-500/30 bg-card p-5 shadow-xs transition-all hover:border-purple-500/60"
            >
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-purple-600 to-[#fb4f00]"></div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1 rounded-full bg-purple-500/15 px-2.5 py-0.5 text-[11px] font-extrabold text-purple-700 dark:text-purple-300">
                                {{ item.type_label }}
                            </span>
                            <span class="font-mono text-xs font-bold text-[#fb4f00]">
                                {{ item.reference_code }}
                            </span>
                            <span
                                v-if="item.needs_supervisor_signature"
                                class="inline-flex items-center gap-1 rounded-full border border-amber-500/40 bg-amber-500/10 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300"
                            >
                                Wajib TTD Atasan
                            </span>
                        </div>

                        <h3 class="text-sm font-bold text-foreground">{{ item.title }}</h3>
                        <p class="text-xs text-muted-foreground">{{ item.subtitle }}</p>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-1 text-xs text-muted-foreground">
                            <span>Teknisi: <strong class="text-foreground">{{ item.technician_name }}</strong></span>
                            <span>Dikirim: <strong class="text-foreground">{{ item.submitted_at }}</strong></span>
                        </div>

                        <div
                            v-if="item.result_summary"
                            class="mt-2 rounded-xl border border-border/60 bg-muted/25 px-3 py-2 text-xs text-foreground"
                        >
                            <span class="font-semibold text-muted-foreground">Ringkasan Hasil:</span>
                            {{ item.result_summary }}
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-4 py-2 text-xs font-bold text-white shadow-xs transition-all hover:bg-purple-700 active:scale-95"
                            @click="openRegularValidation(item)"
                        >
                            <ShieldCheck class="size-4" />
                            <span>{{ item.needs_supervisor_signature ? 'Validasi & TTD Atasan' : 'Validasi Laporan' }}</span>
                        </button>

                        <button
                            v-if="item.docx_url"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3 py-1.5 text-xs font-bold text-indigo-700 transition-colors hover:bg-indigo-600 hover:text-white dark:text-indigo-300"
                            @click="openDocxPreview(item.docx_url, `Preview Report — ${item.type_label}`, `${item.reference_code} · ${item.title}`)"
                        >
                            <Eye class="size-3.5" />
                            <span>Preview Report (.docx)</span>
                        </button>

                        <a
                            v-if="item.docx_url"
                            :href="item.docx_url"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-1.5 text-xs font-bold text-sky-700 transition-colors hover:bg-sky-600 hover:text-white dark:text-sky-300"
                        >
                            <FileDown class="size-3.5" />
                            <span>Unduh Word (.docx)</span>
                        </a>

                        <Link
                            :href="item.source_url"
                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-muted-foreground hover:text-[#fb4f00]"
                        >
                            <span>Lihat di Reguler Activity</span>
                            <ExternalLink class="size-3" />
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- ================================================================ -->
        <!-- SECTION 2: VERIFIKASI WORK ORDER                                 -->
        <!-- ================================================================ -->
        <div v-if="showWoSection && filteredWorkOrders.length > 0" class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="flex items-center gap-2 text-sm font-extrabold text-foreground">
                    <ClipboardList class="size-4 text-sky-600 dark:text-sky-400" />
                    <span>Verifikasi Laporan Work Order ({{ filteredWorkOrders.length }})</span>
                </h2>
            </div>

            <div
                v-for="wo in filteredWorkOrders"
                :key="'wo-' + wo.id"
                class="relative overflow-hidden rounded-2xl border border-sky-500/30 bg-card p-5 shadow-xs transition-all hover:border-sky-500/60"
            >
                <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-sky-600 to-purple-600"></div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1 rounded-full bg-sky-500/15 px-2.5 py-0.5 text-[11px] font-extrabold text-sky-700 dark:text-sky-300">
                                WO · {{ wo.type_label }}
                            </span>
                            <span class="font-mono text-xs font-bold text-[#fb4f00]">
                                {{ wo.wo_number }}
                            </span>
                            <span class="inline-flex items-center gap-1 rounded-full border border-purple-500/30 bg-purple-500/10 px-2 py-0.5 text-[10px] font-bold text-purple-600 dark:text-purple-400">
                                Menunggu Verifikasi
                            </span>
                        </div>

                        <h3 class="text-sm font-bold text-foreground">{{ wo.customer_name }}</h3>
                        <p class="text-xs text-muted-foreground">{{ wo.customer_alamat }}</p>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-1 text-xs text-muted-foreground">
                            <span>Teknisi: <strong class="text-foreground">{{ wo.technician_name }}</strong></span>
                            <span v-if="wo.submitted_at">Dikirim: <strong class="text-foreground">{{ wo.submitted_at }}</strong></span>
                        </div>

                        <div
                            v-if="wo.technical_summary"
                            class="mt-2 rounded-xl border border-border/60 bg-muted/25 px-3 py-2 text-xs text-foreground"
                        >
                            <span class="font-semibold text-muted-foreground">Ringkasan Teknis:</span>
                            {{ wo.technical_summary }}
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white shadow-xs transition-all hover:bg-sky-700 active:scale-95"
                            @click="openWoVerify(wo)"
                        >
                            <ShieldCheck class="size-4" />
                            <span>Verifikasi Work Order</span>
                        </button>

                        <button
                            v-if="wo.docx_url"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3 py-1.5 text-xs font-bold text-indigo-700 transition-colors hover:bg-indigo-600 hover:text-white dark:text-indigo-300"
                            @click="openDocxPreview(wo.docx_url, `Preview Report — WO ${wo.type_label}`, `${wo.wo_number} · ${wo.customer_name}`)"
                        >
                            <Eye class="size-3.5" />
                            <span>Preview Report (.docx)</span>
                        </button>

                        <a
                            v-if="wo.docx_url"
                            :href="wo.docx_url"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-1.5 text-xs font-bold text-sky-700 transition-colors hover:bg-sky-600 hover:text-white dark:text-sky-300"
                        >
                            <FileDown class="size-3.5" />
                            <span>Unduh Word (.docx)</span>
                        </a>

                        <Link
                            href="/work-orders?status=WAITING_VERIFICATION"
                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-muted-foreground hover:text-[#fb4f00]"
                        >
                            <span>Detail di Work Order</span>
                            <ExternalLink class="size-3" />
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- ================================================================ -->
        <!-- SECTION 3: APPROVAL TRANSAKSI GUDANG (KHUSUS SPV & MANAGER)      -->
        <!-- ================================================================ -->
        <div v-if="showTxSection && filteredTransactions.length > 0" class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="flex items-center gap-2 text-sm font-extrabold text-foreground">
                    <ArrowDownToLine class="size-4 text-emerald-600 dark:text-emerald-400" />
                    <span>
                        {{
                            activeTab === 'history'
                                ? `Riwayat Transaksi Gudang (${filteredTransactions.length})`
                                : `Persetujuan Transaksi Gudang (${filteredTransactions.length})`
                        }}
                    </span>
                </h2>
            </div>

            <div
                v-for="t in filteredTransactions"
                :key="t.id"
                class="group relative overflow-hidden rounded-2xl border border-border/80 bg-card p-5 shadow-xs transition-all duration-200 hover:border-border hover:shadow-md"
            >
                <!-- Top Accent Line -->
                <div
                    :class="[
                        'pointer-events-none absolute inset-x-0 top-0 h-1 bg-gradient-to-r',
                        t.status === 'pending'
                            ? t.direction === 'in'
                                ? 'from-emerald-500 to-amber-500'
                                : 'from-[#fb4f00] to-amber-500'
                            : t.status === 'approved'
                              ? 'from-emerald-500 to-emerald-600'
                              : 'from-rose-500 to-rose-600',
                    ]"
                ></div>

                <!-- Card Header -->
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                :class="[
                                    'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-extrabold tracking-wide uppercase',
                                    t.direction === 'in'
                                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                        : 'bg-[#fb4f00]/15 text-[#fb4f00]',
                                ]"
                            >
                                <component
                                    :is="t.direction === 'in' ? ArrowDownToLine : ArrowUpFromLine"
                                    class="size-3.5"
                                />
                                {{ t.direction === 'in' ? 'Barang Masuk' : 'Barang Keluar' }}
                            </span>

                            <span class="inline-flex rounded-full border border-border bg-background px-2.5 py-0.5 text-xs font-semibold text-foreground">
                                {{ t.activity }}
                            </span>

                            <span
                                v-if="t.status === 'pending'"
                                class="inline-flex items-center gap-1 rounded-full border border-amber-500/30 bg-amber-500/10 px-2.5 py-0.5 text-xs font-bold text-amber-600 dark:text-amber-400"
                            >
                                <Clock class="size-3" />
                                Menunggu Approval
                            </span>
                            <span
                                v-else-if="t.status === 'approved'"
                                class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                            >
                                <CheckCircle2 class="size-3" />
                                Disetujui
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 rounded-full border border-rose-500/30 bg-rose-500/10 px-2.5 py-0.5 text-xs font-bold text-rose-600 dark:text-rose-400"
                            >
                                <XCircle class="size-3" />
                                Ditolak
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <span class="font-mono text-sm font-bold text-foreground">
                                {{ t.reference }}
                            </span>
                            <button
                                type="button"
                                class="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground active:scale-95"
                                title="Salin No. Referensi"
                                @click="copyReference(t.reference)"
                            >
                                <component
                                    :is="copiedRef === t.reference ? Check : Copy"
                                    :class="['size-3.5', copiedRef === t.reference ? 'text-emerald-500' : '']"
                                />
                            </button>
                            <span class="text-xs text-muted-foreground">·</span>
                            <span class="text-xs text-muted-foreground">{{ t.transaction_date }}</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 rounded-xl border border-border/60 bg-muted/30 px-3 py-1.5 text-xs">
                        <span class="text-muted-foreground">Petugas / Teknisi:</span>
                        <span class="font-bold text-foreground">{{ t.user?.name ?? 'Teknisi' }}</span>
                    </div>
                </div>

                <div
                    v-if="t.customer"
                    class="mt-3 flex items-center gap-2 rounded-xl bg-muted/40 px-3 py-2 text-xs"
                >
                    <span class="font-semibold text-muted-foreground">Tujuan Pelanggan / Site:</span>
                    <span class="font-bold text-foreground">{{ t.customer.nama_pelanggan }}</span>
                    <span
                        v-if="t.customer.tipe_pelanggan"
                        class="rounded bg-background px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
                    >
                        {{ t.customer.tipe_pelanggan }}
                    </span>
                </div>

                <div class="mt-4 space-y-2.5 rounded-xl border border-border/60 bg-background/50 p-4">
                    <p class="text-xs font-bold tracking-wider text-muted-foreground uppercase">
                        Rincian Perangkat &amp; Komponen ({{ t.items.length }} Item):
                    </p>
                    <div class="divide-y divide-border/40">
                        <div
                            v-for="item in t.items"
                            :key="item.id"
                            class="flex flex-col gap-2 py-2.5 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-foreground">{{ item.item_name }}</span>
                                    <span class="inline-flex rounded-full border border-border bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground">
                                        {{ item.item_type_label }}
                                    </span>
                                </div>

                                <div
                                    v-if="item.serials && item.serials.length"
                                    class="flex flex-wrap items-center gap-1.5 pt-0.5"
                                >
                                    <span class="text-[10px] font-medium text-muted-foreground">SN:</span>
                                    <span
                                        v-for="sn in item.serials"
                                        :key="sn"
                                        class="inline-flex items-center gap-1 rounded-md border border-border/80 bg-muted/60 px-1.5 py-0.5 font-mono text-[10px] text-foreground"
                                    >
                                        {{ sn }}
                                    </span>
                                </div>
                            </div>

                            <div class="shrink-0 self-start sm:self-auto">
                                <span
                                    :class="[
                                        'inline-flex rounded-lg px-2.5 py-1 text-xs font-extrabold',
                                        t.direction === 'in'
                                            ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                            : 'bg-[#fb4f00]/15 text-[#fb4f00]',
                                    ]"
                                >
                                    {{ t.direction === 'in' ? '+' : '-' }}{{ item.quantity }} Unit
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="t.note"
                    class="mt-3 rounded-xl border border-border/40 bg-muted/20 p-2.5 text-xs text-muted-foreground"
                >
                    <span class="font-semibold text-foreground">Catatan Teknisi:</span>
                    {{ t.note }}
                </div>
                <div
                    v-if="t.rejection_note"
                    class="mt-3 rounded-xl border border-rose-500/30 bg-rose-500/10 p-2.5 text-xs text-rose-700 dark:text-rose-400"
                >
                    <span class="font-bold">Alasan Penolakan:</span>
                    {{ t.rejection_note }}
                    <span v-if="t.approved_by" class="mt-0.5 block text-[11px] opacity-80">
                        Oleh: {{ t.approved_by.name }}
                    </span>
                </div>
                <div
                    v-else-if="t.status === 'approved' && t.approved_by"
                    class="mt-2 text-[11px] font-medium text-emerald-600 dark:text-emerald-400"
                >
                    ✓ Telah disetujui resmi oleh: {{ t.approved_by.name }}
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-3.5">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-600 transition-colors hover:bg-emerald-500/20 active:scale-95 dark:text-emerald-400"
                        @click="openWhatsApp(t)"
                    >
                        <MessageCircle class="size-4" />
                        <span>Format WA</span>
                    </button>

                    <div v-if="t.status === 'pending'" class="flex items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-2 text-xs font-bold text-rose-600 transition-all hover:bg-rose-500/20 active:scale-95 dark:text-rose-400"
                            @click="openReject(t)"
                        >
                            <X class="size-4" />
                            <span>Tolak</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-5 py-2 text-xs font-bold text-white shadow-sm shadow-emerald-600/30 transition-all hover:brightness-105 active:scale-95"
                            @click="approve(t)"
                        >
                            <Check class="size-4" />
                            <span>Setujui Permintaan</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-if="totalDisplayedCount === 0"
            class="flex flex-col items-center justify-center rounded-2xl border border-border/80 bg-card p-12 text-center"
        >
            <div class="mb-3 rounded-full bg-emerald-500/10 p-4 text-emerald-600 dark:text-emerald-400">
                <CheckCircle2 class="size-8" />
            </div>
            <h3 class="text-base font-bold text-foreground">
                {{
                    activeTab === 'history'
                        ? 'Tidak Ada Riwayat Transaksi'
                        : 'Semua Permintaan Selesai Diproses'
                }}
            </h3>
            <p class="mt-1 max-w-sm text-xs text-muted-foreground">
                {{
                    activeTab === 'history'
                        ? 'Belum ada transaksi yang sesuai dengan kriteria pencarian Anda.'
                        : 'Saat ini tidak ada permohonan persetujuan, validasi Reguler Activity, maupun verifikasi Work Order yang tertunda.'
                }}
            </p>
            <Link
                href="/dashboard"
                class="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-[#fb4f00] hover:underline"
            >
                <span>Kembali ke Dashboard</span>
                <ArrowRight class="size-3.5" />
            </Link>
        </div>
    </div>

    <!-- Modal Validasi Reguler Activity & TTD Atasan -->
    <Teleport to="body">
        <div
            v-if="showRegularValidationModal && activeRegularTarget"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
        >
            <div class="flex max-h-[92vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-border bg-purple-500/10 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <ShieldCheck class="size-4 shrink-0 text-purple-600 dark:text-purple-400" />
                            <h3 class="truncate text-sm font-bold text-foreground">
                                Validasi {{ activeRegularTarget.type_label }}{{ activeRegularTarget.needs_supervisor_signature ? ' & TTD Atasan' : '' }}
                            </h3>
                        </div>
                        <p class="mt-0.5 truncate text-[11px] text-muted-foreground">
                            {{ activeRegularTarget.reference_code }} · {{ activeRegularTarget.title }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="showRegularValidationModal = false"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-5 text-xs">
                    <div class="rounded-xl border border-border bg-muted/25 p-3.5 space-y-1.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-muted-foreground">
                                Teknisi Pelaksana: <strong class="text-foreground">{{ activeRegularTarget.technician_name }}</strong>
                            </span>
                            <div v-if="activeRegularTarget.docx_url" class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-500/40 bg-indigo-500/10 px-2.5 py-1 text-[11px] font-bold text-indigo-700 transition-colors hover:bg-indigo-600 hover:text-white dark:text-indigo-300"
                                    @click="openDocxPreview(activeRegularTarget.docx_url, `Preview Report — ${activeRegularTarget.type_label}`, `${activeRegularTarget.reference_code} · ${activeRegularTarget.title}`)"
                                >
                                    <Eye class="size-3.5" />
                                    <span>Preview (.docx)</span>
                                </button>
                                <a
                                    :href="activeRegularTarget.docx_url"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-sky-500/40 bg-sky-500/10 px-2.5 py-1 text-[11px] font-bold text-sky-700 transition-colors hover:bg-sky-600 hover:text-white dark:text-sky-300"
                                >
                                    <FileDown class="size-3.5" />
                                    <span>Unduh .docx</span>
                                </a>
                            </div>
                        </div>
                        <div v-if="activeRegularTarget.result_summary" class="pt-1 text-foreground">
                            <span class="font-semibold text-muted-foreground">Ringkasan Hasil Teknisi:</span>
                            {{ activeRegularTarget.result_summary }}
                        </div>
                    </div>

                    <div v-if="activeRegularTarget.needs_supervisor_signature" class="space-y-2">
                        <div class="rounded-xl border border-purple-500/30 bg-purple-500/5 px-3 py-2 text-[11px] text-purple-800 dark:text-purple-200">
                            Tanda tangan dan nama Atasan yang dibubuhkan di bawah ini akan otomatis disisipkan ke dalam dokumen Word (.docx) Berita Acara saat Anda klik <strong>Setujui &amp; Bubuhkan TTD Atasan</strong>.
                        </div>
                        <SignaturePad
                            v-model="regularValidationForm.supervisor_signature"
                            v-model:signer-name="regularValidationForm.supervisor_signer_name"
                            title="Tanda Tangan Atasan *"
                            subtitle="Coordinator TS / SPV / Manager"
                            signer-placeholder="Nama Lengkap Atasan"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block font-semibold text-foreground">
                            Catatan Validasi
                            <span class="font-normal text-muted-foreground">(opsional saat setujui, wajib saat minta revisi)</span>
                        </label>
                        <textarea
                            v-model="regularValidationForm.notes"
                            rows="3"
                            placeholder="Tuliskan catatan persetujuan atau detail bagian yang perlu direvisi..."
                            class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-purple-600"
                        ></textarea>
                    </div>

                    <div
                        v-if="regularValidationError"
                        class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
                    >
                        {{ regularValidationError }}
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-muted/20 px-5 py-3.5">
                    <button
                        type="button"
                        class="rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted"
                        @click="showRegularValidationModal = false"
                    >
                        Batal
                    </button>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            :disabled="regularValidationForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-500/40 bg-rose-500/10 px-3.5 py-2 text-xs font-bold text-rose-700 hover:bg-rose-600 hover:text-white disabled:opacity-50 dark:text-rose-300"
                            @click="submitRegularValidation(false)"
                        >
                            <RotateCcw class="size-3.5" />
                            <span>Minta Revisi</span>
                        </button>
                        <button
                            type="button"
                            :disabled="regularValidationForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-purple-700 disabled:opacity-50"
                            @click="submitRegularValidation(true)"
                        >
                            <ShieldCheck class="size-3.5" />
                            <span>
                                {{
                                    regularValidationForm.processing
                                        ? 'Memproses...'
                                        : activeRegularTarget.needs_supervisor_signature
                                          ? 'Setujui & Bubuhkan TTD Atasan'
                                          : 'Setujui & Selesaikan'
                                }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- Modal Verifikasi Work Order -->
    <Teleport to="body">
        <div
            v-if="showWoVerifyModal && activeWoTarget"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
        >
            <div class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-border bg-sky-500/10 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <ClipboardList class="size-4 shrink-0 text-sky-600 dark:text-sky-400" />
                            <h3 class="truncate text-sm font-bold text-foreground">
                                Verifikasi Work Order ({{ activeWoTarget.type_label }})
                            </h3>
                        </div>
                        <p class="mt-0.5 truncate text-[11px] text-muted-foreground">
                            {{ activeWoTarget.wo_number }} · {{ activeWoTarget.customer_name }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="showWoVerifyModal = false"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-5 text-xs">
                    <div class="rounded-xl border border-border bg-muted/25 p-3.5 space-y-1.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-muted-foreground">
                                Teknisi: <strong class="text-foreground">{{ activeWoTarget.technician_name }}</strong>
                            </span>
                            <div v-if="activeWoTarget.docx_url" class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-500/40 bg-indigo-500/10 px-2.5 py-1 text-[11px] font-bold text-indigo-700 transition-colors hover:bg-indigo-600 hover:text-white dark:text-indigo-300"
                                    @click="openDocxPreview(activeWoTarget.docx_url, `Preview Report — WO ${activeWoTarget.type_label}`, `${activeWoTarget.wo_number} · ${activeWoTarget.customer_name}`)"
                                >
                                    <Eye class="size-3.5" />
                                    <span>Preview (.docx)</span>
                                </button>
                                <a
                                    :href="activeWoTarget.docx_url"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-sky-500/40 bg-sky-500/10 px-2.5 py-1 text-[11px] font-bold text-sky-700 transition-colors hover:bg-sky-600 hover:text-white dark:text-sky-300"
                                >
                                    <FileDown class="size-3.5" />
                                    <span>Unduh .docx</span>
                                </a>
                            </div>
                        </div>
                        <p class="text-muted-foreground">{{ activeWoTarget.customer_alamat }}</p>
                        <div v-if="activeWoTarget.technical_summary" class="pt-1 text-foreground">
                            <span class="font-semibold text-muted-foreground">Ringkasan Laporan:</span>
                            {{ activeWoTarget.technical_summary }}
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block font-semibold text-foreground">
                            Catatan Verifikasi
                            <span class="font-normal text-muted-foreground">(opsional saat setujui, wajib saat minta revisi)</span>
                        </label>
                        <textarea
                            v-model="woVerifyForm.notes"
                            rows="3"
                            placeholder="Tuliskan catatan verifikasi atau alasan revisi untuk tim teknis..."
                            class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-sky-600"
                        ></textarea>
                    </div>

                    <div
                        v-if="woVerifyError"
                        class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
                    >
                        {{ woVerifyError }}
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-muted/20 px-5 py-3.5">
                    <button
                        type="button"
                        class="rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted"
                        @click="showWoVerifyModal = false"
                    >
                        Batal
                    </button>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            :disabled="woVerifyForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-500/40 bg-rose-500/10 px-3.5 py-2 text-xs font-bold text-rose-700 hover:bg-rose-600 hover:text-white disabled:opacity-50 dark:text-rose-300"
                            @click="submitWoVerify(false)"
                        >
                            <RotateCcw class="size-3.5" />
                            <span>Minta Revisi</span>
                        </button>
                        <button
                            type="button"
                            :disabled="woVerifyForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-700 disabled:opacity-50"
                            @click="submitWoVerify(true)"
                        >
                            <ShieldCheck class="size-3.5" />
                            <span>{{ woVerifyForm.processing ? 'Memproses...' : 'Setujui & Selesaikan WO' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- Rejection Reason Modal (Transaksi Gudang) -->
    <Teleport to="body">
        <div
            v-if="showRejectModal && rejectingTransaction"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
        >
            <div
                class="fixed inset-0 bg-background/80 backdrop-blur-xs"
                @click="showRejectModal = false"
            ></div>

            <div
                class="relative z-10 w-full max-w-md overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xl transition-all"
            >
                <div class="border-b border-border/70 bg-rose-500/10 px-5 py-4">
                    <div class="flex items-center gap-2.5 text-rose-600 dark:text-rose-400">
                        <AlertCircle class="size-5" />
                        <h3 class="text-sm font-bold">Tolak Permintaan Transaksi</h3>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        No. Ref:
                        <strong class="font-mono text-foreground">{{ rejectingTransaction.reference }}</strong>
                    </p>
                </div>

                <div class="space-y-4 p-5">
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-foreground">
                            Alasan Penolakan <span class="text-destructive">*</span>
                        </label>
                        <textarea
                            v-model="rejectionReason"
                            rows="3"
                            placeholder="Contoh: Serial number tidak sesuai fisik / stock barang sedang dialokasikan untuk maintenance..."
                            class="w-full rounded-xl border border-border bg-background p-3 text-xs text-foreground outline-hidden transition-colors focus:border-rose-500 focus:ring-1 focus:ring-rose-500/40"
                        ></textarea>
                        <p class="text-[11px] text-muted-foreground">
                            Alasan ini akan tersimpan dan terlihat oleh teknisi penginput.
                        </p>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-border/70 bg-muted/30 p-4">
                    <button
                        type="button"
                        class="rounded-xl border border-border bg-background px-4 py-2 text-xs font-semibold text-foreground transition-all hover:bg-muted"
                        @click="showRejectModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        :disabled="isRejecting"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-5 py-2 text-xs font-bold text-white shadow-sm transition-all hover:bg-rose-500 active:scale-95 disabled:opacity-50"
                        @click="submitReject"
                    >
                        <X class="size-4" />
                        <span>{{ isRejecting ? 'Menolak...' : 'Konfirmasi Tolak' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- WhatsApp Report Modal -->
    <WhatsAppReportModal
        :show="showWhatsAppModal"
        :report="activeWhatsAppReport"
        @close="showWhatsAppModal = false"
    />

    <!-- Live Preview Word (.docx) Modal -->
    <DocxPreviewModal
        :open="showDocxPreview"
        :url="previewDocxUrl"
        :title="previewDocxTitle"
        :subtitle="previewDocxSubtitle"
        @close="showDocxPreview = false"
    />
</template>
