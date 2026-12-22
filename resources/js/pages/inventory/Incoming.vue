<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Camera,
    Check,
    CheckCheck,
    CheckCircle2,
    Clock,
    MessageCircle,
    Plus,
    ScanBarcode,
    Search,
    Sparkles,
    Trash2,
    X,
    XCircle,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import BarcodeScannerModal from '@/components/BarcodeScannerModal.vue';
import GudangTabs from '@/components/inventory/GudangTabs.vue';
import WhatsAppReportModal from '@/components/WhatsAppReportModal.vue';
import { useRole } from '@/composables/useRole';
import type {
    CustomerOption,
    ItemOption,
    SelectOption,
    StockTransaction,
    WhatsAppReport,
} from '@/types/inventory';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Barang Masuk', href: '/barang-masuk' },
        ],
    },
});

const props = defineProps<{
    transactions: StockTransaction[];
    customers: CustomerOption[];
    items: ItemOption[];
    activities: SelectOption[];
    workOrders?: any[];
}>();

const { roleLabel, canManage, canApprove } = useRole();
const showForm = ref(false);
const editingId = ref<number | null>(null);
const search = ref('');
const showWhatsAppModal = ref(false);
const activeWhatsAppReport = ref<WhatsAppReport | null>(null);

const page = usePage();
watch(
    () => (page.props.flash as any)?.whatsapp_report,
    (report) => {
        if (report) {
            activeWhatsAppReport.value = report;
            showWhatsAppModal.value = true;
        }
    },
    { immediate: true },
);

function openWhatsAppReport(transaction: StockTransaction) {
    activeWhatsAppReport.value = {
        id: transaction.id,
        reference: transaction.reference,
        direction: 'in',
        direction_label: 'BARANG MASUK',
        activity: transaction.activity,
        date: transaction.transaction_date,
        user_name: transaction.user?.name ?? 'Teknisi',
        customer_name: transaction.customer?.nama_pelanggan ?? null,
        customer_type: transaction.customer?.tipe_pelanggan ?? null,
        status: transaction.status,
        status_label:
            transaction.status_label ??
            (transaction.status === 'pending'
                ? 'Menunggu Approval'
                : transaction.status === 'approved'
                  ? 'Disetujui'
                  : 'Ditolak'),
        note: transaction.note,
        items: transaction.items.map((line) => ({
            name: line.item_name,
            quantity: line.quantity,
            unit: 'unit',
            serials: line.serials,
        })),
    };
    showWhatsAppModal.value = true;
}

function approveTransaction(transactionId: number) {
    if (!canApprove.value) return;
    if (
        !confirm(
            'Setujui permintaan barang masuk ini? Stok gudang akan resmi bertambah.',
        )
    ) {
        return;
    }
    router.post(
        `/transaksi/${transactionId}/setujui`,
        {},
        { preserveScroll: true },
    );
}

function rejectTransaction(transactionId: number) {
    if (!canApprove.value) return;
    const reason = prompt('Masukkan alasan penolakan permintaan ini:');
    if (reason === null) return;
    router.post(
        `/transaksi/${transactionId}/tolak`,
        { reason },
        { preserveScroll: true },
    );
}

type Line = {
    item_id: number | '';
    quantity: number;
    serials: string;
};

function createLine(): Line {
    return { item_id: '', quantity: 1, serials: '' };
}

const form = useForm({
    activity: '',
    customer_id: '' as number | '',
    work_order_id: '' as number | '',
    transaction_date: new Date().toISOString().slice(0, 10),
    reference: '',
    note: '',
    items: [createLine()] as Line[],
});

function onWorkOrderSelect() {
    if (!form.work_order_id) return;
    const wo = props.workOrders?.find((w: any) => w.id === form.work_order_id);
    if (wo) {
        form.customer_id = wo.customer_id;
        if (wo.type === 'DISMANTLE' || wo.is_dismantle) {
            form.activity = 'Dismantle';
        }
    }
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const woId = params.get('work_order_id');
    const act = params.get('activity');
    const custId = params.get('customer_id');
    if (woId || act || custId) {
        openForm();
        if (woId) {
            form.work_order_id = Number(woId);
            onWorkOrderSelect();
        }
        if (custId && !form.customer_id) {
            form.customer_id = Number(custId);
        }
        if (act) {
            form.activity = act;
        }
    }
});

const selectedCustomer = computed(
    () =>
        props.customers.find((customer) => customer.id === form.customer_id) ??
        null,
);
const isDismantle = computed(() => form.activity === 'Dismantle');

const selectedWorkOrder = computed(() => {
    if (!form.work_order_id) return null;
    return props.workOrders?.find((w: any) => w.id === form.work_order_id) ?? null;
});

const targetCustomerForDismantle = computed(() => {
    return selectedWorkOrder.value?.customer ?? selectedCustomer.value ?? null;
});

type RecommendedDevice = {
    id: string;
    source: 'device' | 'serial' | 'network';
    category: 'aktif' | 'pasif';
    jenis: string;
    name: string;
    serial_number: string | null;
    quantity: number;
    matched_item_id: number | null;
    matched_item_name: string | null;
};

const recommendedDevices = computed<RecommendedDevice[]>(() => {
    const cust = targetCustomerForDismantle.value;
    if (!cust) return [];

    const list: RecommendedDevice[] = [];
    const seenSerials = new Set<string>();

    // 1. Dari data rekap perangkat pelanggan (customer_devices)
    const devices = cust.devices ?? [];
    const hasActiveSerialized = devices.some(
        (d) => d.category === 'aktif' && d.serial_number && d.serial_number !== '-' && d.serial_number.trim() !== ''
    );

    for (const d of devices) {
        if (d.status === 'Dismantle') continue;
        const sn = d.serial_number && d.serial_number !== '-' && d.serial_number.trim() !== ''
            ? d.serial_number.trim()
            : null;

        // Abaikan perangkat aktif dummy tanpa serial number jika sudah ada perangkat aktif ber-serial number riil
        if (d.category === 'aktif' && !sn && hasActiveSerialized) {
            continue;
        }

        if (sn) {
            seenSerials.add(sn.toUpperCase());
        }

        // Cocokkan ke master items
        let matched: ItemOption | null = null;
        if (sn) {
            matched = props.items.find((i) =>
                i.serials_available?.some((s) => s.toUpperCase() === sn.toUpperCase())
            ) ?? null;
        }
        if (!matched && d.tipe_model) {
            matched = props.items.find((i) =>
                i.sku?.toLowerCase() === d.tipe_model.toLowerCase() ||
                i.name.toLowerCase().includes(d.tipe_model.toLowerCase())
            ) ?? null;
        }
        if (!matched && d.jenis_perangkat) {
            matched = props.items.find((i) =>
                i.name.toLowerCase().includes(d.jenis_perangkat.toLowerCase())
            ) ?? null;
        }

        const displayName = [d.jenis_perangkat, d.merk, d.tipe_model].filter(Boolean).join(' ');

        list.push({
            id: `dev-${d.id}`,
            source: 'device',
            category: d.category === 'pasif' ? 'pasif' : 'aktif',
            jenis: d.jenis_perangkat || (d.category === 'aktif' ? 'Perangkat Aktif' : 'Material Pasif'),
            name: displayName || d.jenis_perangkat || 'Perangkat',
            serial_number: sn,
            quantity: d.jumlah || 1,
            matched_item_id: matched?.id ?? null,
            matched_item_name: matched?.name ?? null,
        });
    }

    // 2. Dari Serial Numbers yang terikat ke customer
    const serials = cust.serial_numbers ?? [];
    for (const s of serials) {
        const sn = s.serial_number?.trim();
        if (!sn || seenSerials.has(sn.toUpperCase())) continue;
        seenSerials.add(sn.toUpperCase());

        const matched = props.items.find((i) => i.id === s.item_id) ?? null;
        list.push({
            id: `sn-${s.id}`,
            source: 'serial',
            category: 'aktif',
            jenis: matched?.name ?? 'Perangkat Aktif',
            name: s.item_name || matched?.name || 'Perangkat Ber-Serial',
            serial_number: sn,
            quantity: 1,
            matched_item_id: s.item_id ?? matched?.id ?? null,
            matched_item_name: matched?.name ?? s.item_name ?? null,
        });
    }

    // 3. Fallback jika devices & serials kosong tapi profil router/onu/radio ada
    if (list.length === 0) {
        if (cust.jenis_router) {
            const matched = props.items.find((i) => i.name.toLowerCase().includes(cust.jenis_router.toLowerCase())) ?? null;
            list.push({
                id: 'net-router',
                source: 'network',
                category: 'aktif',
                jenis: 'Router',
                name: cust.jenis_router,
                serial_number: null,
                quantity: 1,
                matched_item_id: matched?.id ?? null,
                matched_item_name: matched?.name ?? null,
            });
        }
        if (cust.onu_ont) {
            const matched = props.items.find((i) => i.name.toLowerCase().includes(cust.onu_ont.toLowerCase())) ?? null;
            list.push({
                id: 'net-onu',
                source: 'network',
                category: 'aktif',
                jenis: 'ONT/ONU',
                name: cust.onu_ont,
                serial_number: null,
                quantity: 1,
                matched_item_id: matched?.id ?? null,
                matched_item_name: matched?.name ?? null,
            });
        }
        if (cust.radio_station) {
            const matched = props.items.find((i) => i.name.toLowerCase().includes(cust.radio_station.toLowerCase())) ?? null;
            list.push({
                id: 'net-radio',
                source: 'network',
                category: 'aktif',
                jenis: 'Radio Station',
                name: cust.radio_station,
                serial_number: null,
                quantity: 1,
                matched_item_id: matched?.id ?? null,
                matched_item_name: matched?.name ?? null,
            });
        }
    }

    return list;
});

function addRecommendedDeviceToForm(rec: RecommendedDevice) {
    let targetLine: Line | null = null;
    if (form.items.length === 1 && !form.items[0].item_id && !form.items[0].serials) {
        targetLine = form.items[0];
    } else {
        if (rec.matched_item_id) {
            const existing = form.items.find((l) => l.item_id === rec.matched_item_id);
            if (existing && rec.serial_number) {
                targetLine = existing;
            }
        }
        if (!targetLine) {
            targetLine = createLine();
            form.items.push(targetLine);
        }
    }

    if (rec.matched_item_id && !targetLine.item_id) {
        targetLine.item_id = rec.matched_item_id;
    }

    if (rec.serial_number) {
        const cur = targetLine.serials
            ? targetLine.serials.split('\n').map((s) => s.trim()).filter(Boolean)
            : [];
        if (!cur.includes(rec.serial_number)) {
            cur.push(rec.serial_number);
            targetLine.serials = cur.join('\n');
            targetLine.quantity = cur.length;
        }
    } else {
        targetLine.quantity = rec.quantity || 1;
    }
}

function addAllRecommendedDevices() {
    for (const rec of recommendedDevices.value) {
        addRecommendedDeviceToForm(rec);
    }
}

function isDeviceAlreadyAdded(rec: RecommendedDevice): boolean {
    if (rec.serial_number) {
        return form.items.some((l) =>
            l.serials &&
            l.serials
                .split('\n')
                .map((s) => s.trim().toUpperCase())
                .includes(rec.serial_number!.toUpperCase())
        );
    }
    if (rec.matched_item_id) {
        return form.items.some((l) => l.item_id === rec.matched_item_id);
    }
    return false;
}

watch(
    () => form.activity,
    (value) => {
        if (value === 'FPB') {
            form.customer_id = '';
        }
    },
);

function itemFor(itemId: number | ''): ItemOption | null {
    return props.items.find((item) => item.id === itemId) ?? null;
}

const rows = computed(() =>
    props.transactions.flatMap((transaction) =>
        transaction.items.map((line) => ({
            id: `${transaction.id}-${line.id}`,
            transaction_id: transaction.id,
            raw_transaction: transaction,
            status: transaction.status,
            status_label:
                transaction.status_label ??
                (transaction.status === 'pending'
                    ? 'Menunggu Approval'
                    : transaction.status === 'approved'
                      ? 'Disetujui'
                      : 'Ditolak'),
            approved_by: transaction.approved_by?.name ?? null,
            rejection_note: transaction.rejection_note ?? null,
            date: transaction.transaction_date,
            ref: transaction.reference,
            activity: transaction.activity,
            customer: transaction.customer?.nama_pelanggan ?? '-',
            tipe: transaction.customer?.tipe_pelanggan ?? '-',
            item: line.item_name,
            type: line.item_type_label,
            qty: line.quantity,
            serials: line.serials.length ? line.serials.join(', ') : '-',
            user: transaction.user?.name ?? '-',
        })),
    ),
);

const filteredRows = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return rows.value;
    }

    return rows.value.filter((row) =>
        [row.ref, row.item, row.customer, row.activity].some((value) =>
            value.toLowerCase().includes(term),
        ),
    );
});

function openForm() {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.work_order_id = '';
    form.transaction_date = new Date().toISOString().slice(0, 10);
    form.items = [createLine()];
    showForm.value = true;
}

function openEdit(transaction: StockTransaction) {
    if (!canManage.value) return;

    editingId.value = transaction.id;
    form.clearErrors();
    form.activity = transaction.activity;
    form.customer_id = transaction.customer_id ?? '';
    form.work_order_id = (transaction as any).work_order_id ?? '';
    form.transaction_date = transaction.transaction_date;
    form.reference = transaction.reference;
    form.note = transaction.note ?? '';
    form.items = transaction.items.map((line) => ({
        item_id: line.item_id,
        quantity: line.quantity,
        serials: line.serials.join('\n'),
    }));
    showForm.value = true;
}

function closeForm() {
    showForm.value = false;
}

function openEditById(transactionId: number) {
    const transaction = props.transactions.find(
        (item) => item.id === transactionId,
    );

    if (transaction) {
        openEdit(transaction);
    }
}

function addItem() {
    form.items.push(createLine());
}

function removeItem(index: number) {
    if (form.items.length === 1) return;
    form.items.splice(index, 1);
}

function onItemChange(line: Line) {
    const item = itemFor(line.item_id);
    line.quantity = 1;
    line.serials = '';
    if (item?.type === 'non-serial') {
        line.serials = '';
    }
}

// -------------------------------------------------------------
// Fitur Scan Barcode / Serial Number dengan Kamera (Mobile / HP)
// -------------------------------------------------------------
const showScanner = ref(false);
const activeScannerLineIndex = ref<number | null>(null);

function openScannerForIncoming(lineIdx: number | null = null) {
    activeScannerLineIndex.value = lineIdx;
    showScanner.value = true;
}

function handleIncomingScan(scannedCode: string) {
    const code = scannedCode.trim();
    if (!code) return;

    // 1. Cek apakah barcode cocok dengan SKU item di master items
    const matchedItemBySku = props.items.find(
        (i) => i.sku?.toLowerCase() === code.toLowerCase(),
    );

    // Jika scan dipicu dari baris tertentu:
    if (activeScannerLineIndex.value !== null && form.items[activeScannerLineIndex.value]) {
        const line = form.items[activeScannerLineIndex.value];
        const currentItem = itemFor(line.item_id);

        // Jika baris belum ada item dan barcode adalah SKU
        if (!line.item_id && matchedItemBySku) {
            line.item_id = matchedItemBySku.id;
            onItemChange(line);
            return;
        }

        // Jika baris adalah item ber-serial:
        if (currentItem?.type === 'serial') {
            const curSerials = line.serials
                ? line.serials.split(/[\n,]/).map((s) => s.trim()).filter(Boolean)
                : [];

            if (!curSerials.some((s) => s.toUpperCase() === code.toUpperCase())) {
                curSerials.push(code);
                line.serials = curSerials.join('\n');
                line.quantity = curSerials.length;
            }
            return;
        }
    }

    // 2. Jika scan dipicu dari tombol umum atau baris belum ditentukan:
    // A. Jika kode cocok dengan SKU item:
    if (matchedItemBySku) {
        let targetLine = form.items.find((l) => !l.item_id);
        if (!targetLine) {
            targetLine = createLine();
            form.items.push(targetLine);
        }
        targetLine.item_id = matchedItemBySku.id;
        onItemChange(targetLine);
        return;
    }

    // B. Jika kode adalah Serial Number:
    // Cek apakah ada di rekomendasi perangkat dismantle pelanggan
    let matchedItem: ItemOption | null = null;
    const rec = recommendedDevices.value.find(
        (r) => r.serial_number && r.serial_number.toUpperCase() === code.toUpperCase(),
    );
    if (rec?.matched_item_id) {
        matchedItem = props.items.find((i) => i.id === rec.matched_item_id) ?? null;
    }

    // Cari baris item yang cocok atau baris serial terakhir
    let targetLine = form.items.find((l) => {
        if (matchedItem && l.item_id === matchedItem.id) return true;
        const it = itemFor(l.item_id);
        return it?.type === 'serial';
    });

    if (!targetLine) {
        if (form.items.length === 1 && !form.items[0].item_id && !form.items[0].serials) {
            targetLine = form.items[0];
        } else {
            targetLine = createLine();
            form.items.push(targetLine);
        }
        if (matchedItem) {
            targetLine.item_id = matchedItem.id;
        }
    }

    const curSerials = targetLine.serials
        ? targetLine.serials.split(/[\n,]/).map((s) => s.trim()).filter(Boolean)
        : [];

    if (!curSerials.some((s) => s.toUpperCase() === code.toUpperCase())) {
        curSerials.push(code);
        targetLine.serials = curSerials.join('\n');
        targetLine.quantity = curSerials.length;
    }
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            form.reset();
            form.items = [createLine()];
        },
    };

    if (editingId.value) {
        form.put(`/barang-masuk/${editingId.value}`, options);
        return;
    }

    form.post('/barang-masuk', options);
}

function destroy(transactionId: number) {
    if (!canManage.value) return;

    if (confirm('Hapus transaksi barang masuk ini?')) {
        router.delete(`/barang-masuk/${transactionId}`, {
            preserveScroll: true,
        });
    }
}

function lineError(
    index: number,
    key: 'item_id' | 'quantity' | 'serials',
): string | undefined {
    return (form.errors as Record<string, string>)[`items.${index}.${key}`];
}
</script>

<template>
    <Head title="Barang Masuk" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <!-- Header -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2">
                    <h1
                        class="text-2xl font-bold tracking-tight text-foreground"
                    >
                        Barang Masuk
                    </h1>
                    <span
                        class="rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-semibold text-emerald-600 dark:text-emerald-400"
                    >
                        {{ filteredRows.length }} Baris
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Pencatatan penerimaan unit baru (FPB) maupun perangkat
                    bongkaran (Dismantle).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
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
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-emerald-600/25 transition-all hover:brightness-105 active:scale-95"
                    @click="openForm"
                >
                    <Plus class="size-4" /> Input Barang Masuk
                </button>
            </div>
        </div>

        <GudangTabs active="incoming" />

        <!-- History Table Card -->
        <div class="rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div
                class="flex flex-col gap-3 border-b border-border/70 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <h2 class="text-sm font-semibold text-foreground">
                        Riwayat Barang Masuk
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Daftar transaksi penerimaan barang dan log mutasi serial
                    </p>
                </div>
                <div class="relative w-full sm:w-72">
                    <Search
                        class="pointer-events-none absolute top-2 left-3 size-3.5 text-muted-foreground"
                    />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari ref, barang, atau pelanggan..."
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
            <!-- Desktop Table View -->
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-border/60 bg-muted/40 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Tanggal</th>
                            <th class="px-4 py-3">No. Ref</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Activity</th>
                            <th class="px-4 py-3">Pelanggan</th>
                            <th class="px-4 py-3">Tipe</th>
                            <th class="px-4 py-3">Nama Barang</th>
                            <th class="px-4 py-3">Jenis</th>
                            <th class="px-4 py-3 text-right">Qty</th>
                            <th class="px-4 py-3">Serial Number</th>
                            <th class="px-4 py-3">Petugas</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/50 text-xs">
                        <tr
                            v-for="r in filteredRows"
                            :key="r.id"
                            class="transition-colors hover:bg-emerald-500/[0.02] dark:hover:bg-emerald-500/[0.05]"
                        >
                            <td
                                class="px-4 py-3 font-mono whitespace-nowrap text-muted-foreground"
                            >
                                {{ r.date }}
                            </td>
                            <td
                                class="px-4 py-3 font-mono font-semibold whitespace-nowrap text-foreground"
                            >
                                {{ r.ref }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="r.status === 'pending'"
                                    class="inline-flex items-center gap-1 rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-bold text-amber-600 dark:text-amber-400"
                                >
                                    <Clock class="size-3" />
                                    Menunggu Approval
                                </span>
                                <span
                                    v-else-if="r.status === 'approved'"
                                    class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400"
                                    :title="
                                        r.approved_by
                                            ? 'Disetujui oleh: ' + r.approved_by
                                            : 'Disetujui'
                                    "
                                >
                                    <CheckCircle2 class="size-3" />
                                    Disetujui
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-full border border-rose-500/30 bg-rose-500/10 px-2 py-0.5 text-[10px] font-bold text-rose-600 dark:text-rose-400"
                                    :title="
                                        r.rejection_note
                                            ? 'Alasan: ' + r.rejection_note
                                            : 'Ditolak'
                                    "
                                >
                                    <XCircle class="size-3" />
                                    Ditolak
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-full border border-border bg-background px-2 py-0.5 text-[10px] font-bold text-foreground"
                                >
                                    {{ r.activity }}
                                </span>
                            </td>
                            <td
                                class="min-w-[160px] px-4 py-3 font-medium text-foreground"
                            >
                                {{ r.customer }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                            >
                                {{ r.tipe }}
                            </td>
                            <td
                                class="min-w-[180px] px-4 py-3 font-semibold text-foreground"
                            >
                                {{ r.item }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-full border border-border bg-background px-2 py-0.5 text-[10px] font-medium"
                                >
                                    {{ r.type }}
                                </span>
                            </td>
                            <td
                                class="px-4 py-3 text-right font-bold whitespace-nowrap text-emerald-600 dark:text-emerald-400"
                            >
                                +{{ r.qty }}
                            </td>
                            <td
                                class="max-w-[160px] truncate px-4 py-3 font-mono text-[11px] text-muted-foreground"
                                :title="r.serials"
                            >
                                {{ r.serials }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center gap-1 rounded bg-muted/70 px-2 py-0.5 font-medium text-foreground"
                                >
                                    {{ r.user }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2 py-1 text-xs font-semibold text-emerald-600 transition-colors hover:bg-emerald-500/20 active:scale-95 dark:text-emerald-400"
                                        title="Format Report WhatsApp"
                                        @click="
                                            openWhatsAppReport(
                                                r.raw_transaction,
                                            )
                                        "
                                    >
                                        <MessageCircle class="size-3.5" />
                                        <span>WA</span>
                                    </button>

                                    <!-- Quick Approval / Reject (Manager & SPV) -->
                                    <template
                                        v-if="
                                            canApprove && r.status === 'pending'
                                        "
                                    >
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-bold text-white shadow-2xs transition-all hover:bg-emerald-500 active:scale-95"
                                            title="Setujui Permintaan"
                                            @click="
                                                approveTransaction(
                                                    r.transaction_id,
                                                )
                                            "
                                        >
                                            <Check class="size-3.5" />
                                            <span>Setujui</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-rose-500/30 bg-rose-500/10 px-2 py-1 text-xs font-semibold text-rose-600 transition-all hover:bg-rose-500/20 active:scale-95 dark:text-rose-400"
                                            title="Tolak Permintaan"
                                            @click="
                                                rejectTransaction(
                                                    r.transaction_id,
                                                )
                                            "
                                        >
                                            <X class="size-3.5" />
                                            <span>Tolak</span>
                                        </button>
                                    </template>

                                    <button
                                        class="rounded-lg border border-border bg-background px-2 py-1 text-xs font-medium transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00] disabled:opacity-40"
                                        :disabled="!canManage"
                                        @click="openEditById(r.transaction_id)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        class="rounded-lg border border-destructive/20 bg-background px-2 py-1 text-xs font-medium text-destructive transition-colors hover:bg-destructive/10 disabled:opacity-40"
                                        :disabled="!canManage"
                                        @click="destroy(r.transaction_id)"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filteredRows.length">
                            <td
                                colspan="11"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                Belum ada transaksi barang masuk yang sesuai.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Transaction Cards View -->
            <div class="block divide-y divide-border/60 md:hidden">
                <div
                    v-for="r in filteredRows"
                    :key="r.id"
                    class="space-y-2.5 p-4 transition-colors active:bg-muted/30"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="font-mono text-xs font-bold text-foreground"
                                    >{{ r.ref }}</span
                                >
                                <span
                                    class="inline-flex rounded-full border border-border bg-background px-2 py-0.5 text-[10px] font-semibold"
                                >
                                    {{ r.activity }}
                                </span>
                                <!-- Status Badge -->
                                <span
                                    v-if="r.status === 'pending'"
                                    class="inline-flex items-center gap-1 rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-bold text-amber-600 dark:text-amber-400"
                                >
                                    <Clock class="size-3" />
                                    Menunggu Approval
                                </span>
                                <span
                                    v-else-if="r.status === 'approved'"
                                    class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400"
                                >
                                    <CheckCircle2 class="size-3" />
                                    Disetujui
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-full border border-rose-500/30 bg-rose-500/10 px-2 py-0.5 text-[10px] font-bold text-rose-600 dark:text-rose-400"
                                >
                                    <XCircle class="size-3" />
                                    Ditolak
                                </span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                {{ r.date }} · Oleh: {{ r.user }}
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 rounded-full bg-emerald-500/15 px-2.5 py-1 text-xs font-extrabold text-emerald-600 dark:text-emerald-400"
                        >
                            +{{ r.qty }}
                        </span>
                    </div>

                    <div
                        class="space-y-1 rounded-xl border border-border/50 bg-muted/40 p-3"
                    >
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-foreground">{{
                                r.item
                            }}</span>
                            <span class="text-[10px] text-muted-foreground">{{
                                r.type
                            }}</span>
                        </div>
                        <p
                            v-if="r.customer && r.customer !== '-'"
                            class="text-[11px] text-muted-foreground"
                        >
                            👤 Pelanggan:
                            <span class="font-medium text-foreground">{{
                                r.customer
                            }}</span>
                        </p>
                        <p
                            v-if="r.serials && r.serials !== '-'"
                            class="font-mono text-[11px] break-all text-muted-foreground"
                        >
                            SN: {{ r.serials }}
                        </p>
                    </div>

                    <!-- Quick Approval on Mobile (Manager & SPV) -->
                    <div
                        v-if="canApprove && r.status === 'pending'"
                        class="flex items-center gap-2 pt-1"
                    >
                        <button
                            type="button"
                            class="inline-flex min-h-[40px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white shadow-2xs transition-all hover:bg-emerald-500 active:scale-95"
                            @click="approveTransaction(r.transaction_id)"
                        >
                            <Check class="size-4" />
                            <span>Setujui Permintaan</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex min-h-[40px] items-center justify-center gap-1 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-600 transition-all hover:bg-rose-500/20 active:scale-95 dark:text-rose-400"
                            @click="rejectTransaction(r.transaction_id)"
                        >
                            <X class="size-4" />
                            <span>Tolak</span>
                        </button>
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        <button
                            type="button"
                            class="inline-flex min-h-[40px] flex-1 items-center justify-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs font-semibold text-emerald-600 transition-all hover:bg-emerald-500/20 active:scale-95 dark:text-emerald-400"
                            @click="openWhatsAppReport(r.raw_transaction)"
                        >
                            <MessageCircle class="size-4" />
                            <span>Salin Format WA</span>
                        </button>
                        <template v-if="canManage">
                            <button
                                type="button"
                                class="inline-flex min-h-[40px] items-center justify-center rounded-xl border border-border bg-background px-3 py-2 text-xs font-semibold text-foreground transition-all hover:border-[#fb4f00]/40 hover:text-[#fb4f00] active:scale-95"
                                @click="openEditById(r.transaction_id)"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                class="inline-flex min-h-[40px] items-center justify-center rounded-xl border border-destructive/20 bg-destructive/5 px-3.5 text-destructive transition-all hover:bg-destructive/15 active:scale-95"
                                @click="destroy(r.transaction_id)"
                                aria-label="Hapus"
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </template>
                    </div>
                </div>
                <div
                    v-if="!filteredRows.length"
                    class="p-8 text-center text-xs text-muted-foreground"
                >
                    Belum ada transaksi barang masuk yang sesuai.
                </div>
            </div>
            <div
                class="flex items-center justify-between border-t border-border/70 px-4 py-2.5 text-xs text-muted-foreground"
            >
                <span
                    >Menampilkan {{ filteredRows.length }} baris dari
                    {{ transactions.length }} transaksi tercatat.</span
                >
                <span
                    v-if="!canManage"
                    class="font-medium text-amber-600 dark:text-amber-400"
                    >Akses edit/hapus dikunci untuk Teknisi</span
                >
            </div>
        </div>
    </div>

    <Teleport to="body">
        <div
            v-if="showForm"
            class="fixed inset-0 z-50 flex items-end justify-center p-0 sm:items-center sm:p-4"
        >
            <div
                class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity"
                @click="closeForm"
            ></div>
            <div
                class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border border-border bg-card shadow-2xl sm:max-w-2xl sm:rounded-2xl"
            >
                <div
                    class="relative flex items-center justify-between border-b border-border/80 px-5 py-4"
                >
                    <div
                        class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-400 to-emerald-500"
                    ></div>
                    <div>
                        <h2 class="text-base font-bold text-foreground">
                            {{
                                editingId
                                    ? 'Edit Transaksi Barang Masuk'
                                    : 'Input Barang Masuk Baru'
                            }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Pilih jenis activity (FPB penerimaan baru atau
                            Dismantle eks-pelanggan).
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click="closeForm"
                        aria-label="Tutup"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <form class="overflow-y-auto p-5" @submit.prevent="submit">
                    <div class="grid gap-4">
                        <div v-if="workOrders && workOrders.length > 0" class="grid gap-1.5">
                            <label class="text-xs font-semibold text-foreground">
                                Terkait Work Order (Khusus Retur Dismantle / Lapangan)
                            </label>
                            <select
                                v-model="form.work_order_id"
                                class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                @change="onWorkOrderSelect"
                            >
                                <option :value="''">-- Tidak Terkait Work Order --</option>
                                <option
                                    v-for="wo in workOrders"
                                    :key="wo.id"
                                    :value="wo.id"
                                >
                                    {{ wo.wo_number }} - {{ wo.customer?.nama_pelanggan }} ({{ wo.type || 'INSTALASI' }})
                                </option>
                            </select>
                            <p
                                v-if="form.errors.work_order_id"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.work_order_id }}
                            </p>
                        </div>

                        <div class="grid gap-1.5">
                            <label class="text-xs font-semibold text-foreground"
                                >Jenis Activity
                                <span class="text-destructive">*</span></label
                            >
                            <select
                                v-model="form.activity"
                                required
                                class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                            >
                                <option value="">Pilih activity...</option>
                                <option
                                    v-for="activity in activities"
                                    :key="activity.value"
                                    :value="activity.value"
                                >
                                    {{ activity.label }}
                                </option>
                            </select>
                            <p
                                v-if="form.errors.activity"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.activity }}
                            </p>
                        </div>

                        <template v-if="isDismantle">
                            <div class="grid gap-1.5">
                                <label
                                    class="text-xs font-semibold text-foreground"
                                    >Pelanggan Asal (Dismantle)
                                    <span class="text-destructive"
                                        >*</span
                                    ></label
                                >
                                <select
                                    v-model="form.customer_id"
                                    required
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                >
                                    <option value="">Pilih pelanggan...</option>
                                    <option
                                        v-for="customer in customers"
                                        :key="customer.id"
                                        :value="customer.id"
                                    >
                                        {{ customer.nama_pelanggan }} (CID:
                                        {{ customer.cid ?? '-' }})
                                    </option>
                                </select>
                                <p
                                    v-if="form.errors.customer_id"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.customer_id }}
                                </p>
                            </div>
                            <div class="grid gap-1.5">
                                <label
                                    class="text-xs font-semibold text-muted-foreground"
                                    >Tipe Pelanggan</label
                                >
                                <input
                                    :value="
                                        selectedCustomer?.tipe_pelanggan ?? '-'
                                    "
                                    type="text"
                                    readonly
                                    class="rounded-xl border border-border bg-muted/40 px-3 py-2 text-xs font-medium text-foreground"
                                    placeholder="Otomatis dari data pelanggan"
                                />
                                <p class="text-[11px] text-muted-foreground">
                                    Tipe pelanggan (Busol/Broadband) sinkron
                                    otomatis.
                                </p>
                            </div>
                        </template>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-1.5">
                                <label
                                    class="text-xs font-semibold text-foreground"
                                    >Tanggal Masuk
                                    <span class="text-destructive"
                                        >*</span
                                    ></label
                                >
                                <input
                                    v-model="form.transaction_date"
                                    type="date"
                                    required
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                />
                                <p
                                    v-if="form.errors.transaction_date"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.transaction_date }}
                                </p>
                            </div>
                            <div class="grid gap-1.5">
                                <label
                                    class="text-xs font-semibold text-foreground"
                                    >No. Referensi (PO / FPB / Retur)</label
                                >
                                <input
                                    v-model="form.reference"
                                    type="text"
                                    placeholder="Otomatis jika dikosongkan"
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                />
                                <p
                                    v-if="form.errors.reference"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.reference }}
                                </p>
                            </div>
                        </div>
                        <div class="grid gap-1.5">
                            <label class="text-xs font-semibold text-foreground"
                                >Catatan Tambahan</label
                            >
                            <input
                                v-model="form.note"
                                type="text"
                                placeholder="Keterangan kondisi / lokasi barang"
                                class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                            />
                        </div>

                        <!-- ------------------------------------------------------------- -->
                        <!-- REKOMENDASI PERANGKAT DISMANTLE EKS-PELANGGAN                  -->
                        <!-- ------------------------------------------------------------- -->
                        <div
                            v-if="(isDismantle || form.work_order_id) && targetCustomerForDismantle"
                            class="rounded-2xl border border-rose-500/30 bg-gradient-to-br from-rose-500/10 via-amber-500/5 to-transparent p-4 space-y-3 shadow-xs"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-rose-500/20 pb-3">
                                <div class="flex items-center gap-2">
                                    <div class="flex size-8 items-center justify-center rounded-xl bg-rose-500/20 text-rose-600 dark:text-rose-400">
                                        <Sparkles class="size-4" />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <h4 class="text-xs font-bold text-foreground">
                                                Rekomendasi Perangkat Eks-Pelanggan
                                            </h4>
                                            <span class="rounded bg-rose-500/20 px-1.5 py-0.2 text-[9px] font-extrabold text-rose-700 dark:text-rose-300 uppercase">
                                                Dismantle
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-muted-foreground">
                                            Tercatat di pelanggan: <strong class="text-foreground">{{ targetCustomerForDismantle.nama_pelanggan }}</strong>
                                            <span v-if="targetCustomerForDismantle.cid"> (CID: {{ targetCustomerForDismantle.cid }})</span>
                                        </p>
                                    </div>
                                </div>

                                <button
                                    v-if="recommendedDevices.length > 0"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-rose-600 to-[#fb4f00] px-3 py-1.5 text-xs font-bold text-white shadow-xs transition-all hover:brightness-105 active:scale-95"
                                    @click="addAllRecommendedDevices"
                                >
                                    <CheckCheck class="size-3.5" />
                                    <span>Masukkan Semua Perangkat ({{ recommendedDevices.length }})</span>
                                </button>
                            </div>

                            <!-- List Rekomendasi -->
                            <div v-if="recommendedDevices.length > 0" class="grid gap-2 sm:grid-cols-2">
                                <div
                                    v-for="rec in recommendedDevices"
                                    :key="rec.id"
                                    class="group flex items-center justify-between gap-2 rounded-xl border p-2.5 transition-all"
                                    :class="isDeviceAlreadyAdded(rec)
                                        ? 'border-emerald-500/30 bg-emerald-500/10'
                                        : 'border-border bg-background/80 hover:border-rose-500/40 hover:bg-rose-500/5'"
                                >
                                    <div class="min-w-0 flex-1 space-y-0.5">
                                        <div class="flex items-center gap-1.5">
                                            <span class="truncate text-xs font-bold text-foreground">
                                                {{ rec.name }}
                                            </span>
                                            <span
                                                class="rounded px-1.5 py-0.2 text-[9px] font-bold uppercase"
                                                :class="rec.category === 'aktif' ? 'bg-blue-500/15 text-blue-600 dark:text-blue-400' : 'bg-muted text-muted-foreground'"
                                            >
                                                {{ rec.category }}
                                            </span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                                            <span v-if="rec.serial_number" class="font-mono font-bold text-rose-600 dark:text-rose-400">
                                                SN: {{ rec.serial_number }}
                                            </span>
                                            <span v-else>
                                                Jml: {{ rec.quantity }} unit
                                            </span>
                                            <span v-if="rec.matched_item_name" class="truncate text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">
                                                • Cocok: {{ rec.matched_item_name }}
                                            </span>
                                        </div>
                                    </div>

                                    <div>
                                        <span
                                            v-if="isDeviceAlreadyAdded(rec)"
                                            class="inline-flex items-center gap-1 rounded-lg bg-emerald-500/20 px-2 py-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-300"
                                        >
                                            <Check class="size-3" />
                                            <span>Sudah Masuk</span>
                                        </span>
                                        <button
                                            v-else
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-rose-500/30 bg-rose-500/10 px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-500/20 active:scale-95 dark:text-rose-400"
                                            @click="addRecommendedDeviceToForm(rec)"
                                        >
                                            <Plus class="size-3" />
                                            <span>+ Masukkan</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div v-else class="rounded-xl border border-dashed border-border/80 bg-background/50 p-4 text-center text-xs text-muted-foreground">
                                Belum ada riwayat perangkat aktif/pasif yang terdaftar pada profil pelanggan ini. Anda dapat menginput manual barang yang ditarik pada daftar di bawah.
                            </div>
                        </div>

                        <div
                            class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border-t border-border/70 pt-3"
                        >
                            <div>
                                <h3
                                    class="text-xs font-bold tracking-wider text-foreground uppercase"
                                >
                                    Daftar Barang Masuk
                                </h3>
                                <p class="text-[11px] text-muted-foreground">
                                    Dapat menambahkan beberapa barang sekaligus atau scan barcode via kamera HP.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/30 bg-sky-500/10 px-3 py-1.5 text-xs font-bold text-sky-600 transition-colors hover:bg-sky-500/20 active:scale-95 dark:text-sky-400"
                                    @click="openScannerForIncoming(null)"
                                >
                                    <ScanBarcode class="size-3.5" />
                                    <span>Scan Barcode / SN</span>
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1.5 text-xs font-semibold text-emerald-600 transition-colors hover:bg-emerald-500/20 dark:text-emerald-400"
                                    @click="addItem"
                                >
                                    <Plus class="size-3.5" /> Tambah Baris
                                </button>
                            </div>
                        </div>

                        <p
                            v-if="form.errors.items"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.items }}
                        </p>

                        <div class="grid gap-3">
                            <div
                                v-for="(line, idx) in form.items"
                                :key="idx"
                                class="rounded-xl border border-border/80 bg-muted/20 p-3.5 transition-all"
                            >
                                <div
                                    class="mb-2 flex items-center justify-between border-b border-border/60 pb-2"
                                >
                                    <span
                                        class="text-xs font-bold text-foreground"
                                        >Barang #{{ idx + 1 }}</span
                                    >
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium text-destructive transition-colors hover:bg-destructive/10 disabled:opacity-40"
                                        :disabled="form.items.length === 1"
                                        @click="removeItem(idx)"
                                    >
                                        <Trash2 class="size-3" /> Hapus
                                    </button>
                                </div>
                                <div class="grid gap-3">
                                    <div class="grid gap-1.5">
                                        <label
                                            class="text-xs font-semibold text-foreground"
                                            >Pilih Barang
                                            <span class="text-destructive"
                                                >*</span
                                            ></label
                                        >
                                        <select
                                            v-model="line.item_id"
                                            required
                                            class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                            @change="onItemChange(line)"
                                        >
                                            <option value="">
                                                Pilih barang...
                                            </option>
                                            <option
                                                v-for="opt in items"
                                                :key="opt.id"
                                                :value="opt.id"
                                            >
                                                {{ opt.name }} ({{
                                                    opt.type_label
                                                }})
                                            </option>
                                        </select>
                                        <p
                                            v-if="lineError(idx, 'item_id')"
                                            class="text-xs text-destructive"
                                        >
                                            {{ lineError(idx, 'item_id') }}
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-2 gap-3">
                                        <div class="grid gap-1.5">
                                            <label
                                                class="text-xs font-semibold text-muted-foreground"
                                                >Jenis Item</label
                                            >
                                            <input
                                                :value="
                                                    line.item_id
                                                        ? (itemFor(line.item_id)
                                                              ?.type_label ??
                                                          '-')
                                                        : '-'
                                                "
                                                type="text"
                                                readonly
                                                class="rounded-xl border border-border bg-muted/40 px-3 py-2 text-xs font-medium text-foreground"
                                            />
                                        </div>
                                        <div class="grid gap-1.5">
                                            <label
                                                class="text-xs font-semibold text-foreground"
                                                >Jumlah (Qty)
                                                <span class="text-destructive"
                                                    >*</span
                                                ></label
                                            >
                                            <input
                                                v-model.number="line.quantity"
                                                type="number"
                                                min="1"
                                                required
                                                class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                            />
                                            <p
                                                v-if="
                                                    lineError(idx, 'quantity')
                                                "
                                                class="text-xs text-destructive"
                                            >
                                                {{ lineError(idx, 'quantity') }}
                                            </p>
                                        </div>
                                    </div>
                                    <div
                                        v-if="
                                            itemFor(line.item_id)?.type ===
                                            'serial'
                                        "
                                        class="grid gap-1.5"
                                    >
                                        <div class="flex items-center justify-between">
                                            <label
                                                class="text-xs font-semibold text-foreground"
                                                >Daftar Serial Number</label
                                            >
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-lg border border-sky-500/30 bg-sky-500/10 px-2 py-0.5 text-[11px] font-bold text-sky-600 hover:bg-sky-500/20 active:scale-95 dark:text-sky-400"
                                                @click="openScannerForIncoming(idx)"
                                            >
                                                <Camera class="size-3" />
                                                <span>Scan Kamera</span>
                                            </button>
                                        </div>
                                        <textarea
                                            v-model="line.serials"
                                            rows="2"
                                            placeholder="Masukkan 1 SN per baris atau pisahkan dengan koma"
                                            class="rounded-xl border border-border bg-background px-3 py-2 font-mono text-xs text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                        ></textarea>
                                        <p
                                            class="text-[11px] text-muted-foreground"
                                        >
                                            Jumlah serial number harus persis
                                            sama dengan Qty.
                                        </p>
                                        <p
                                            v-if="lineError(idx, 'serials')"
                                            class="text-xs text-destructive"
                                        >
                                            {{ lineError(idx, 'serials') }}
                                        </p>
                                    </div>
                                    <div
                                        v-else-if="line.item_id"
                                        class="rounded-xl border border-dashed border-border bg-muted/30 p-2.5 text-xs text-muted-foreground"
                                    >
                                        Barang non-serial: stok bertambah sesuai
                                        Qty tanpa tracking individual serial.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div
                        class="mt-6 flex flex-col-reverse gap-2 border-t border-border/70 pt-4 sm:flex-row sm:justify-end"
                    >
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-xl border border-border bg-background px-4 py-2 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                            @click="closeForm"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-5 py-2 text-xs font-semibold text-white shadow-sm shadow-emerald-600/25 transition-all hover:brightness-105 disabled:opacity-50"
                        >
                            <Plus class="size-4" />
                            {{
                                form.processing
                                    ? 'Menyimpan...'
                                    : editingId
                                      ? 'Simpan Perubahan'
                                      : 'Simpan Barang Masuk'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- WhatsApp Report Confirmation Modal -->
    <WhatsAppReportModal
        :show="showWhatsAppModal"
        :report="activeWhatsAppReport"
        @close="showWhatsAppModal = false"
    />

    <!-- Barcode Scanner Modal with Camera (Mobile/HP) -->
    <BarcodeScannerModal
        v-model="showScanner"
        title="Scan Barcode Barang Masuk"
        description="Arahkan kamera ke barcode SKU atau Serial Number perangkat"
        :continuous="true"
        @scan="handleIncomingScan"
    />
</template>
