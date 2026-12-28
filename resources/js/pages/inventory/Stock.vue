<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, ScanBarcode, Search, Trash2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import BarcodeScannerModal from '@/components/BarcodeScannerModal.vue';
import GudangTabs from '@/components/inventory/GudangTabs.vue';
import { useRole } from '@/composables/useRole';
import type { ItemOption, SelectOption, SerialRow } from '@/types/inventory';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Stock', href: '/stok' },
        ],
    },
});

const props = defineProps<{
    items: ItemOption[];
    serials: SerialRow[];
    itemTypes: SelectOption[];
    filters: { q: string; type: string };
}>();

const { roleLabel, canManage } = useRole();
const showForm = ref(false);
const editingId = ref<number | null>(null);
const search = ref(props.filters.q ?? '');
const typeFilter = ref(props.filters.type ?? '');

type ItemDraftRow = {
    uid: string;
    sku: string;
    skuManual: boolean;
    name: string;
    type: string;
    unit: string;
    location: string;
    min_stock: number;
    initial_qty: number;
    serial_numbers: string[];
};

function generateNextSku(type: string, extraUsed: Set<string> = new Set()): string {
    const prefix = type === 'serial' ? 'SN' : 'MAT';
    const used = new Set<string>(
        props.items.map((it) => String(it.sku || '').trim().toUpperCase()),
    );
    extraUsed.forEach((s) => used.add(s.toUpperCase()));

    let seq = 1;
    let candidate = '';
    do {
        candidate = `${prefix}-${String(seq).padStart(3, '0')}`;
        seq++;
    } while (used.has(candidate));

    return candidate;
}

function makeEmptyItemDraft(type = 'serial', existingDrafts: ItemDraftRow[] = []): ItemDraftRow {
    const usedInDrafts = new Set(existingDrafts.map((d) => d.sku.trim().toUpperCase()).filter(Boolean));
    return {
        uid: `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
        sku: generateNextSku(type, usedInDrafts),
        skuManual: false,
        name: '',
        type,
        unit: type === 'serial' ? 'unit' : 'pcs',
        location: '',
        min_stock: 0,
        initial_qty: 0,
        serial_numbers: [''],
    };
}

const form = useForm({
    sku: '',
    name: '',
    type: 'non-serial',
    unit: 'unit',
    location: '',
    min_stock: 0,
});

const itemDrafts = ref<ItemDraftRow[]>([makeEmptyItemDraft('serial')]);
const batchSubmitting = ref(false);
const batchError = ref('');

function onDraftTypeChange(draft: ItemDraftRow) {
    if (!draft.skuManual) {
        const others = new Set(
            itemDrafts.value
                .filter((d) => d.uid !== draft.uid)
                .map((d) => d.sku.trim().toUpperCase())
                .filter(Boolean),
        );
        draft.sku = generateNextSku(draft.type, others);
    }
    if (draft.type === 'serial') {
        if (!draft.unit || draft.unit === 'pcs') draft.unit = 'unit';
        if (draft.serial_numbers.length === 0) draft.serial_numbers.push('');
    }
}

function addSerialToDraft(draft: ItemDraftRow) {
    draft.serial_numbers.push('');
}

function removeSerialFromDraft(draft: ItemDraftRow, idx: number) {
    if (draft.serial_numbers.length <= 1) {
        draft.serial_numbers[0] = '';
        return;
    }
    draft.serial_numbers.splice(idx, 1);
}

function addItemDraft() {
    itemDrafts.value.push(makeEmptyItemDraft('serial', itemDrafts.value));
}

function removeItemDraft(uid: string) {
    if (itemDrafts.value.length <= 1) return;
    itemDrafts.value = itemDrafts.value.filter((r) => r.uid !== uid);
}

// Barcode Scanner HP untuk input Serial Number cepat
const showBarcodeScanner = ref(false);
const barcodeTargetDraftUid = ref<string | null>(null);

function openBarcodeScannerForDraft(draft: ItemDraftRow) {
    barcodeTargetDraftUid.value = draft.uid;
    showBarcodeScanner.value = true;
}

function onBarcodeScanned(code: string) {
    const clean = code.trim();
    if (!clean) return;
    const draft = itemDrafts.value.find((d) => d.uid === barcodeTargetDraftUid.value);
    if (!draft) return;

    const exists = draft.serial_numbers.some(
        (s) => s.trim().toLowerCase() === clean.toLowerCase(),
    );
    if (exists) return;

    const emptyIdx = draft.serial_numbers.findIndex((s) => s.trim() === '');
    if (emptyIdx >= 0) {
        draft.serial_numbers[emptyIdx] = clean;
    } else {
        draft.serial_numbers.push(clean);
    }
}

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.items.filter((item) => {
        const matchesType = !typeFilter.value || item.type === typeFilter.value;
        const matchesTerm =
            !term ||
            item.sku.toLowerCase().includes(term) ||
            item.name.toLowerCase().includes(term);

        return matchesType && matchesTerm;
    });
});

const lowStockCount = computed(
    () =>
        props.items.filter(
            (item) => item.min_stock > 0 && item.remaining <= item.min_stock,
        ).length,
);

const totalRemaining = computed(() =>
    props.items.reduce((total, item) => total + item.remaining, 0),
);

function openAdd() {
    if (!canManage.value) return;
    editingId.value = null;
    batchError.value = '';
    itemDrafts.value = [makeEmptyItemDraft('serial')];
    form.reset();
    form.clearErrors();
    showForm.value = true;
}

function openEdit(item: ItemOption) {
    if (!canManage.value) return;
    editingId.value = item.id;
    batchError.value = '';
    form.clearErrors();
    form.sku = item.sku;
    form.name = item.name;
    form.type = item.type;
    form.unit = item.unit;
    form.location = item.location ?? '';
    form.min_stock = item.min_stock;
    showForm.value = true;
}

function closeForm() {
    showForm.value = false;
    batchError.value = '';
}

function submit() {
    if (editingId.value) {
        form.put(`/stok/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => {
                showForm.value = false;
                form.reset();
            },
        });
        return;
    }

    if (batchSubmitting.value) return;
    batchError.value = '';
    batchSubmitting.value = true;

    const payload = itemDrafts.value.map((d) => ({
        sku: d.sku.trim() || null,
        name: d.name.trim(),
        type: d.type,
        unit: d.unit.trim() || 'unit',
        location: d.location.trim() || null,
        min_stock: Number(d.min_stock) || 0,
        initial_qty: d.type === 'serial' ? 0 : Math.max(0, Number(d.initial_qty) || 0),
        serial_numbers:
            d.type === 'serial'
                ? d.serial_numbers.map((s) => s.trim()).filter(Boolean)
                : [],
    }));

    router.post(
        '/stok',
        { items: payload },
        {
            preserveScroll: true,
            onSuccess: () => {
                batchSubmitting.value = false;
                showForm.value = false;
                itemDrafts.value = [makeEmptyItemDraft()];
            },
            onError: (errors: Record<string, string>) => {
                batchSubmitting.value = false;
                batchError.value = Object.values(errors)[0] || 'Gagal menyimpan data barang.';
            },
        },
    );
}

function destroy(item: ItemOption) {
    if (!canManage.value) return;

    if (confirm(`Hapus barang ${item.name}?`)) {
        router.delete(`/stok/${item.id}`, { preserveScroll: true });
    }
}

function statusLabel(item: ItemOption): string {
    return item.remaining <= 5 ? 'Menipis' : 'Aman';
}
</script>

<template>
    <Head title="Stock Barang" />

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
                        Master Stock Barang
                    </h1>
                    <span
                        class="rounded-full bg-[#fb4f00]/10 px-2.5 py-0.5 text-xs font-semibold text-[#fb4f00]"
                    >
                        {{ items.length }} Item
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Monitoring ketersediaan perangkat, kuota minimum, dan
                    pelacakan unit serial number.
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
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-[#fb4f00]/25 transition-all hover:brightness-105 active:scale-95 disabled:pointer-events-none disabled:opacity-50"
                    :disabled="!canManage"
                    @click="openAdd"
                >
                    <Plus class="size-4" /> Tambah Barang
                </button>
            </div>
        </div>

        <GudangTabs active="stock" />

        <!-- Quick Summary Stats -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div
                class="flex items-center gap-3 rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs"
            >
                <div class="rounded-xl bg-sky-500/10 p-2 text-sky-500">
                    <Boxes class="size-4" />
                </div>
                <div>
                    <p class="text-[11px] text-muted-foreground">Total SKU</p>
                    <p class="text-lg font-bold text-foreground">
                        {{ items.length }}
                    </p>
                </div>
            </div>
            <div
                class="flex items-center gap-3 rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs"
            >
                <div class="rounded-xl bg-emerald-500/10 p-2 text-emerald-500">
                    <Boxes class="size-4" />
                </div>
                <div>
                    <p class="text-[11px] text-muted-foreground">
                        Total Unit Sisa
                    </p>
                    <p class="text-lg font-bold text-foreground">
                        {{ totalRemaining.toLocaleString('id-ID') }}
                    </p>
                </div>
            </div>
            <div
                class="flex items-center gap-3 rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs"
            >
                <div class="rounded-xl bg-amber-500/10 p-2 text-amber-500">
                    <Boxes class="size-4" />
                </div>
                <div>
                    <p class="text-[11px] text-muted-foreground">
                        Stok Menipis
                    </p>
                    <p
                        class="text-lg font-bold text-amber-600 dark:text-amber-400"
                    >
                        {{ lowStockCount }}
                    </p>
                </div>
            </div>
            <div
                class="flex items-center gap-3 rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs"
            >
                <div class="rounded-xl bg-[#fb4f00]/10 p-2 text-[#fb4f00]">
                    <Boxes class="size-4" />
                </div>
                <div>
                    <p class="text-[11px] text-muted-foreground">
                        Serial Terdata
                    </p>
                    <p class="text-lg font-bold text-foreground">
                        {{ serials.length }}
                    </p>
                </div>
            </div>
        </div>

        <div
            v-if="!canManage"
            class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-xs text-amber-700 dark:text-amber-300"
        >
            Peran Teknisi memiliki izin pantau stock. Penambahan & edit item
            hanya dapat dilakukan oleh Admin dan SPV.
        </div>

        <!-- Stock per Item Table Card -->
        <div class="rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div
                class="flex flex-col gap-3 border-b border-border/70 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <h2 class="text-sm font-semibold text-foreground">
                        Daftar Stok per Barang
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Pergerakan unit masuk, keluar, serta sisa kuota gudang
                    </p>
                </div>
                <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                    <select
                        v-model="typeFilter"
                        class="rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-medium text-foreground transition-colors hover:border-[#fb4f00]/40"
                    >
                        <option value="">Semua Jenis Item</option>
                        <option
                            v-for="option in itemTypes"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                    <div class="relative sm:w-64">
                        <Search
                            class="pointer-events-none absolute top-2 left-3 size-3.5 text-muted-foreground"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari SKU / nama barang..."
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
            </div>
            <!-- Desktop Table View -->
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-border/60 bg-muted/40 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">SKU</th>
                            <th class="px-4 py-3">Nama Barang</th>
                            <th class="px-4 py-3">Jenis</th>
                            <th class="px-4 py-3 text-right">Masuk</th>
                            <th class="px-4 py-3 text-right">Keluar</th>
                            <th class="px-4 py-3 text-right">Sisa Stok</th>
                            <th class="px-4 py-3">Satuan</th>
                            <th class="px-4 py-3">Lokasi</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/50 text-xs">
                        <tr
                            v-for="s in filtered"
                            :key="s.id"
                            class="transition-colors hover:bg-[#fb4f00]/[0.02] dark:hover:bg-[#fb4f00]/[0.05]"
                        >
                            <td
                                class="px-4 py-3 font-mono font-medium whitespace-nowrap text-muted-foreground"
                            >
                                {{ s.sku }}
                            </td>
                            <td
                                class="min-w-[200px] px-4 py-3 font-semibold text-foreground"
                            >
                                {{ s.name }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-full border border-border bg-background px-2 py-0.5 text-[10px] font-medium"
                                >
                                    {{ s.type_label }}
                                </span>
                            </td>
                            <td
                                class="px-4 py-3 text-right font-medium whitespace-nowrap text-emerald-600 dark:text-emerald-400"
                            >
                                +{{ s.stock_in }}
                            </td>
                            <td
                                class="px-4 py-3 text-right font-medium whitespace-nowrap text-[#fb4f00]"
                            >
                                -{{ s.stock_out }}
                            </td>
                            <td
                                class="px-4 py-3 text-right text-sm font-bold whitespace-nowrap text-foreground"
                            >
                                {{ s.remaining }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                            >
                                {{ s.unit }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                            >
                                {{ s.location ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="
                                        s.remaining <= 5
                                            ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                            : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                    "
                                >
                                    {{ statusLabel(s) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button
                                        class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2 py-1 text-xs font-medium transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00] disabled:opacity-40"
                                        :disabled="!canManage"
                                        @click="openEdit(s)"
                                    >
                                        <Pencil class="size-3" /> Edit
                                    </button>
                                    <button
                                        class="inline-flex items-center gap-1 rounded-lg border border-destructive/20 bg-background px-2 py-1 text-xs font-medium text-destructive transition-colors hover:bg-destructive/10 disabled:opacity-40"
                                        :disabled="!canManage"
                                        @click="destroy(s)"
                                    >
                                        <Trash2 class="size-3" /> Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filtered.length">
                            <td
                                colspan="10"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                Tidak ada data stock yang sesuai.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Card View -->
            <div class="block divide-y divide-border/60 md:hidden">
                <div
                    v-for="s in filtered"
                    :key="s.id"
                    class="space-y-3 p-4 transition-colors active:bg-muted/30"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="inline-flex rounded-full border border-border bg-background px-2 py-0.5 text-[10px] font-medium"
                                >
                                    {{ s.type_label }}
                                </span>
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ s.sku }}</span
                                >
                            </div>
                            <h3
                                class="mt-1 truncate text-sm font-semibold text-foreground"
                            >
                                {{ s.name }}
                            </h3>
                            <p
                                v-if="s.location"
                                class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground"
                            >
                                <span>📍 Lokasi: {{ s.location }}</span>
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold"
                            :class="
                                s.remaining <= 5
                                    ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                    : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                            "
                        >
                            {{ statusLabel(s) }}
                        </span>
                    </div>

                    <!-- Metrics Grid -->
                    <div
                        class="grid grid-cols-3 gap-2 rounded-xl border border-border/50 bg-muted/40 p-2.5 text-center"
                    >
                        <div>
                            <span
                                class="block text-[10px] text-muted-foreground"
                                >Sisa Stok</span
                            >
                            <span
                                class="text-base font-extrabold text-foreground"
                                >{{ s.remaining }}
                                <span
                                    class="text-[10px] font-normal text-muted-foreground"
                                    >{{ s.unit }}</span
                                ></span
                            >
                        </div>
                        <div>
                            <span
                                class="block text-[10px] text-muted-foreground"
                                >Masuk</span
                            >
                            <span
                                class="text-sm font-semibold text-emerald-600 dark:text-emerald-400"
                                >+{{ s.stock_in }}</span
                            >
                        </div>
                        <div>
                            <span
                                class="block text-[10px] text-muted-foreground"
                                >Keluar</span
                            >
                            <span class="text-sm font-semibold text-[#fb4f00]"
                                >-{{ s.stock_out }}</span
                            >
                        </div>
                    </div>

                    <!-- Actions for Mobile with comfortable 42px touch targets -->
                    <div v-if="canManage" class="flex items-center gap-2 pt-1">
                        <button
                            type="button"
                            class="inline-flex min-h-[42px] flex-1 items-center justify-center gap-1.5 rounded-xl border border-border bg-background px-3 py-2 text-xs font-semibold text-foreground transition-all hover:border-[#fb4f00]/40 hover:text-[#fb4f00] active:scale-95"
                            @click="openEdit(s)"
                        >
                            <Pencil class="size-3.5" /> Edit Barang
                        </button>
                        <button
                            type="button"
                            class="inline-flex min-h-[42px] items-center justify-center rounded-xl border border-destructive/20 bg-destructive/5 px-3.5 text-destructive transition-all hover:bg-destructive/15 active:scale-95"
                            @click="destroy(s)"
                            aria-label="Hapus"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </div>
                </div>
                <div
                    v-if="!filtered.length"
                    class="p-8 text-center text-xs text-muted-foreground"
                >
                    Belum ada data stock yang sesuai.
                </div>
            </div>
        </div>

        <!-- Serial Number Tracking Card -->
        <div class="rounded-2xl border border-border/80 bg-card shadow-2xs">
            <div class="border-b border-border/70 p-4">
                <h2 class="text-sm font-semibold text-foreground">
                    Pelacakan Serial Number
                </h2>
                <p class="text-xs text-muted-foreground">
                    Detail status unit berserial (Tersedia di gudang / Telah
                    terpasang di pelanggan)
                </p>
            </div>
            <!-- Desktop Table View -->
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-border/60 bg-muted/40 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-4 py-3">Serial Number</th>
                            <th class="px-4 py-3">Nama Barang</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Tgl Diterima</th>
                            <th class="px-4 py-3">
                                Posisi / Pelanggan Terpasang
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/50 text-xs">
                        <tr
                            v-for="sn in serials"
                            :key="sn.id"
                            class="transition-colors hover:bg-[#fb4f00]/[0.02] dark:hover:bg-[#fb4f00]/[0.05]"
                        >
                            <td
                                class="px-4 py-3 font-mono font-semibold whitespace-nowrap text-foreground"
                            >
                                {{ sn.sn }}
                            </td>
                            <td
                                class="min-w-[200px] px-4 py-3 text-muted-foreground"
                            >
                                {{ sn.item_name ?? '-' }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="
                                        sn.status_value === 'available'
                                            ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                            : 'bg-slate-500/15 text-slate-600 dark:text-slate-400'
                                    "
                                >
                                    {{ sn.status }}
                                </span>
                            </td>
                            <td
                                class="px-4 py-3 font-mono whitespace-nowrap text-muted-foreground"
                            >
                                {{ sn.received_at ?? '-' }}
                            </td>
                            <td class="min-w-[200px] px-4 py-3">
                                <span
                                    v-if="sn.status_value === 'issued'"
                                    class="font-medium text-foreground"
                                >
                                    {{ sn.customer_name ?? '-' }}
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded bg-muted/60 px-2 py-0.5 font-medium text-muted-foreground"
                                >
                                    Gudang Utama
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!serials.length">
                            <td
                                colspan="5"
                                class="px-4 py-8 text-center text-muted-foreground"
                            >
                                Belum ada serial number tercatat.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Serial Cards View -->
            <div class="block divide-y divide-border/60 md:hidden">
                <div
                    v-for="sn in serials"
                    :key="sn.id"
                    class="space-y-2 p-4 transition-colors active:bg-muted/30"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="font-mono text-sm font-bold text-foreground"
                            >{{ sn.sn }}</span
                        >
                        <span
                            class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-bold"
                            :class="
                                sn.status_value === 'available'
                                    ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                    : 'bg-slate-500/15 text-slate-600 dark:text-slate-400'
                            "
                        >
                            {{ sn.status }}
                        </span>
                    </div>
                    <p class="text-xs font-medium text-foreground">
                        {{ sn.item_name ?? '-' }}
                    </p>
                    <div
                        class="flex items-center justify-between border-t border-border/40 pt-1 text-[11px] text-muted-foreground"
                    >
                        <span>Tgl: {{ sn.received_at ?? '-' }}</span>
                        <span class="font-medium text-foreground">
                            {{
                                sn.status_value === 'issued'
                                    ? (sn.customer_name ?? '-')
                                    : '🏢 Gudang Utama'
                            }}
                        </span>
                    </div>
                </div>
                <div
                    v-if="!serials.length"
                    class="p-8 text-center text-xs text-muted-foreground"
                >
                    Belum ada serial number tercatat.
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Form -->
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
                class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border border-border bg-card shadow-2xl sm:max-w-xl sm:rounded-2xl"
            >
                <!-- Header with BLiP Accent -->
                <div
                    class="relative flex items-center justify-between border-b border-border/80 px-5 py-4"
                >
                    <div
                        class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[#fb4f00] via-orange-400 to-[#fb4f00]"
                    ></div>
                    <div>
                        <h2 class="text-base font-bold text-foreground">
                            {{
                                editingId
                                    ? 'Edit Data Barang'
                                    : 'Tambah Barang Baru'
                            }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Lengkapi atribut SKU, kategori barang, dan batas
                            minimum stok gudang.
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
                    <!-- MODE EDIT (1 Barang) -->
                    <div v-if="editingId" class="grid gap-4">
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid gap-1.5">
                                <label class="text-xs font-semibold text-foreground">
                                    Kode SKU <span class="text-destructive">*</span>
                                </label>
                                <input
                                    v-model="form.sku"
                                    type="text"
                                    required
                                    placeholder="Contoh: RTR-001"
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                />
                                <p v-if="form.errors.sku" class="text-xs text-destructive">
                                    {{ form.errors.sku }}
                                </p>
                            </div>
                            <div class="grid gap-1.5">
                                <label class="text-xs font-semibold text-foreground">
                                    Jenis Item <span class="text-destructive">*</span>
                                </label>
                                <select
                                    v-model="form.type"
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                >
                                    <option
                                        v-for="option in itemTypes"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </option>
                                </select>
                                <p v-if="form.errors.type" class="text-xs text-destructive">
                                    {{ form.errors.type }}
                                </p>
                            </div>
                        </div>
                        <div class="grid gap-1.5">
                            <label class="text-xs font-semibold text-foreground">
                                Nama Barang / Perangkat <span class="text-destructive">*</span>
                            </label>
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                placeholder="Contoh: Router Mikrotik RB4011"
                                class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                            />
                            <p v-if="form.errors.name" class="text-xs text-destructive">
                                {{ form.errors.name }}
                            </p>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="grid gap-1.5">
                                <label class="text-xs font-semibold text-foreground">Satuan</label>
                                <input
                                    v-model="form.unit"
                                    type="text"
                                    placeholder="unit / pcs / meter"
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <label class="text-xs font-semibold text-foreground">Lokasi Rak</label>
                                <input
                                    v-model="form.location"
                                    type="text"
                                    placeholder="Rak A1 / Gudang"
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <label class="text-xs font-semibold text-foreground">Min. Stok</label>
                                <input
                                    v-model.number="form.min_stock"
                                    type="number"
                                    min="0"
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                />
                            </div>
                        </div>
                        <div class="rounded-xl border border-dashed border-border/80 bg-muted/30 p-3 text-xs text-muted-foreground">
                            Jumlah stok masuk, keluar, dan sisa dihitung secara otomatis oleh sistem dari riwayat transaksi.
                        </div>
                    </div>

                    <!-- MODE TAMBAH BARU (Multi Barang / Perangkat) -->
                    <div v-else class="space-y-4">
                        <div
                            v-if="batchError"
                            class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
                        >
                            {{ batchError }}
                        </div>

                        <div
                            v-for="(draft, idx) in itemDrafts"
                            :key="draft.uid"
                            class="rounded-2xl border border-border/80 bg-muted/15 p-4 space-y-3"
                        >
                            <div class="flex items-center justify-between gap-2 border-b border-border/60 pb-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-foreground">
                                    <span class="flex size-5 items-center justify-center rounded-full bg-[#fb4f00] text-[10px] font-extrabold text-white">
                                        {{ idx + 1 }}
                                    </span>
                                    <span>Barang / Perangkat #{{ idx + 1 }}</span>
                                </span>
                                <button
                                    v-if="itemDrafts.length > 1"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-rose-500/30 bg-rose-500/10 px-2 py-1 text-[11px] font-semibold text-rose-600 hover:bg-rose-600 hover:text-white"
                                    @click="removeItemDraft(draft.uid)"
                                >
                                    <Trash2 class="size-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div class="grid gap-1">
                                    <label class="flex items-center justify-between text-xs font-semibold text-foreground">
                                        <span>Kode SKU</span>
                                        <span class="text-[10px] font-semibold text-emerald-600">(Otomatis)</span>
                                    </label>
                                    <input
                                        v-model="draft.sku"
                                        type="text"
                                        placeholder="Otomatis: SN-001"
                                        class="rounded-xl border border-border bg-muted/40 px-3 py-2 font-mono text-xs font-semibold text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:bg-background focus:ring-1 focus:ring-[#fb4f00]/40"
                                        @input="draft.skuManual = true"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label class="text-xs font-semibold text-foreground">
                                        Jenis Item <span class="text-destructive">*</span>
                                    </label>
                                    <select
                                        v-model="draft.type"
                                        class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                        @change="onDraftTypeChange(draft)"
                                    >
                                        <option
                                            v-for="option in itemTypes"
                                            :key="option.value"
                                            :value="option.value"
                                        >
                                            {{ option.label }}
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid gap-1">
                                <label class="text-xs font-semibold text-foreground">
                                    Nama Barang / Perangkat <span class="text-destructive">*</span>
                                </label>
                                <input
                                    v-model="draft.name"
                                    type="text"
                                    required
                                    placeholder="Contoh: Router Mikrotik RB4011 / Kabel Drop Core"
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                />
                            </div>

                            <div
                                class="grid gap-3"
                                :class="draft.type === 'serial' ? 'grid-cols-3' : 'grid-cols-2 sm:grid-cols-4'"
                            >
                                <div class="grid gap-1">
                                    <label class="text-xs font-semibold text-foreground">Satuan</label>
                                    <input
                                        v-model="draft.unit"
                                        type="text"
                                        placeholder="unit / pcs / meter"
                                        class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label class="text-xs font-semibold text-foreground">Lokasi Rak</label>
                                    <input
                                        v-model="draft.location"
                                        type="text"
                                        placeholder="Rak A1 / Gudang"
                                        class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label class="text-xs font-semibold text-foreground">Min. Stok</label>
                                    <input
                                        v-model.number="draft.min_stock"
                                        type="number"
                                        min="0"
                                        class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                    />
                                </div>
                                <div v-if="draft.type !== 'serial'" class="grid gap-1">
                                    <label class="text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                        Total Qty (Stok)
                                    </label>
                                    <input
                                        v-model.number="draft.initial_qty"
                                        type="number"
                                        min="0"
                                        placeholder="0"
                                        class="rounded-xl border border-emerald-500/40 bg-background px-3 py-2 text-xs font-bold text-foreground outline-hidden transition-colors focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                    />
                                </div>
                            </div>

                            <!-- Input Serial Number (bisa lebih dari 1 untuk unit yang sama) -->
                            <div
                                v-if="draft.type === 'serial'"
                                class="rounded-xl border border-[#fb4f00]/25 bg-[#fb4f00]/[0.03] p-3 space-y-2"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="text-xs font-bold text-foreground">
                                        Serial Number (SN) Unit
                                        <span class="ml-1 rounded-full bg-[#fb4f00]/15 px-2 py-0.5 text-[10px] font-bold text-[#fb4f00]">
                                            {{ draft.serial_numbers.filter((s) => s.trim() !== '').length }} SN
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-[#fb4f00]/40 bg-background px-2.5 py-1 text-[11px] font-bold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white transition-colors"
                                            @click="openBarcodeScannerForDraft(draft)"
                                        >
                                            <ScanBarcode class="size-3.5" />
                                            <span>Scan Barcode HP</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                            @click="addSerialToDraft(draft)"
                                        >
                                            <Plus class="size-3" />
                                            <span>Tambah SN</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <div
                                        v-for="(_, snIdx) in draft.serial_numbers"
                                        :key="snIdx"
                                        class="flex items-center gap-1.5"
                                    >
                                        <span class="w-6 shrink-0 text-center font-mono text-[10px] font-bold text-muted-foreground">
                                            #{{ snIdx + 1 }}
                                        </span>
                                        <input
                                            v-model="draft.serial_numbers[snIdx]"
                                            type="text"
                                            placeholder="Masukkan / scan SN..."
                                            class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 font-mono text-xs text-foreground outline-hidden focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                                            @keydown.enter.prevent="addSerialToDraft(draft)"
                                        />
                                        <button
                                            v-if="draft.serial_numbers.length > 1"
                                            type="button"
                                            title="Hapus baris SN"
                                            class="shrink-0 rounded-md p-1 text-rose-500 hover:bg-rose-500/10"
                                            @click="removeSerialFromDraft(draft, snIdx)"
                                        >
                                            <Trash2 class="size-3.5" />
                                        </button>
                                    </div>
                                </div>
                                <p class="text-[10px] text-muted-foreground">
                                    Opsional: kosongkan jika belum ada stok awal. Setiap SN yang diisi otomatis tercatat sebagai stok tersedia (1 SN = 1 unit).
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="flex w-full items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-[#fb4f00]/40 bg-[#fb4f00]/[0.04] px-4 py-2.5 text-xs font-bold text-[#fb4f00] transition-colors hover:border-[#fb4f00] hover:bg-[#fb4f00]/10"
                            @click="addItemDraft"
                        >
                            <Plus class="size-4" />
                            <span>Tambah Barang / Perangkat Lain ({{ itemDrafts.length }} item)</span>
                        </button>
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
                            :disabled="form.processing || batchSubmitting"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-5 py-2 text-xs font-semibold text-white shadow-sm shadow-[#fb4f00]/25 transition-all hover:brightness-105 disabled:opacity-50"
                        >
                            {{
                                form.processing || batchSubmitting
                                    ? 'Menyimpan...'
                                    : editingId
                                      ? 'Simpan Perubahan'
                                      : itemDrafts.length > 1
                                        ? `Simpan ${itemDrafts.length} Barang`
                                        : 'Simpan Barang'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <BarcodeScannerModal
        v-model="showBarcodeScanner"
        title="Scan Barcode Serial Number (SN)"
        description="Scan barcode / QR Code pada perangkat atau dus menggunakan kamera HP"
        :continuous="true"
        @scan="onBarcodeScanned"
    />
</template>
