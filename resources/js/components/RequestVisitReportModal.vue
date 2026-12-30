<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Camera,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Eye,
    FileDown,
    FileText,
    Package,
    PenTool,
    Plus,
    RefreshCw,
    Trash2,
    Upload,
    UserCheck,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import ConotaCameraModal from '@/components/ConotaCameraModal.vue';
import SignaturePad from '@/components/SignaturePad.vue';
import {
    generateRequestVisitWordBlob,
    generateRequestVisitWordDoc,
    type RequestVisitDeviceRow,
    type RequestVisitPhotoItem,
} from '@/lib/requestVisitWordDoc';

export type WarehouseItemOption = {
    id: number;
    sku?: string;
    name: string;
    type: 'serial' | 'non_serial';
    remaining: number;
    unit: string;
    available_serial_numbers?: { id: number; serial_number: string }[];
};

export type WarehouseOutgoingItem = {
    transaction_id: number;
    reference: string;
    item_id: number;
    item_name: string;
    item_type: 'serial' | 'non_serial';
    quantity: number;
    serial_numbers: string[];
};

export type RequestVisitWorkOrder = {
    id: number;
    wo_number: string;
    type?: string;
    notes: string | null;
    started_at: string | null;
    customer: {
        id: number;
        nama_pelanggan: string;
        cid: string | null;
        alamat: string | null;
        koordinat?: string | null;
        lastmile?: string | null;
        kontak?: string | null;
    } | null;
    assigned_technician?: { id: number; name: string; email: string } | null;
    team_technicians?: { id: number; name: string; email: string }[];
    warehouse_outgoing_items?: WarehouseOutgoingItem[];
    latest_installation_report?: {
        actual_finished_at?: string | null;
        technical_summary?: string | null;
        network_details?: Record<string, any> | null;
    } | null;
};

const props = defineProps<{
    open: boolean;
    workOrder: RequestVisitWorkOrder | null;
    warehouseItems?: WarehouseItemOption[];
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'submitted'): void;
}>();

const activeStep = ref<1 | 2 | 3 | 4 | 5>(1);
const isGeneratingDoc = ref(false);
const isSubmitting = ref(false);
const errorMessage = ref('');
const hasDownloadedDoc = ref(false);

function toLocalDatetimeInput(raw?: string | null): string {
    const d = raw ? new Date(raw) : new Date();
    const valid = Number.isNaN(d.getTime()) ? new Date() : d;
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${valid.getFullYear()}-${pad(valid.getMonth() + 1)}-${pad(valid.getDate())}T${pad(valid.getHours())}:${pad(valid.getMinutes())}`;
}

type EditableDeviceRow = RequestVisitDeviceRow & { item_id?: number | '' };

function emptyDeviceRow(): EditableDeviceRow {
    return {
        item_id: '',
        nama_perangkat: '',
        brand: '',
        lokasi: '',
        ip: '',
        mac_address: '',
        serial_number: '',
        keterangan: '',
        status: 'Terpasang',
    };
}

function guessBrandFromName(name: string): string {
    const brands = [
        'MikroTik', 'Mikrotik', 'Ruijie', 'Reyee', 'Ubiquiti', 'UBNT', 'TP-Link',
        'ZTE', 'Huawei', 'Fiberhome', 'Cisco', 'Tenda', 'Totolink', 'D-Link',
        'Cambium', 'BDCOM', 'Hioso', 'Netis', 'DJTN', 'Raisecom', 'Grandstream',
    ];
    const lower = name.toLowerCase();
    for (const b of brands) {
        if (lower.includes(b.toLowerCase())) {
            return b === 'Mikrotik' ? 'MikroTik' : b;
        }
    }
    return '';
}

function getWarehouseItemById(id: number | '' | undefined): WarehouseItemOption | undefined {
    if (!id) return undefined;
    return (props.warehouseItems ?? []).find((i) => i.id === Number(id));
}

function onSelectWarehouseItem(dev: EditableDeviceRow, rawId: string) {
    if (!rawId) {
        dev.item_id = '';
        return;
    }
    const item = getWarehouseItemById(Number(rawId));
    if (!item) return;
    dev.item_id = item.id;
    dev.nama_perangkat = item.name;
    if (!dev.brand.trim()) {
        dev.brand = guessBrandFromName(item.name);
    }
    if (item.available_serial_numbers && item.available_serial_numbers.length === 1 && !dev.serial_number) {
        dev.serial_number = item.available_serial_numbers[0].serial_number;
    }
}

function syncFromWoOutgoingStock() {
    const outgoing = props.workOrder?.warehouse_outgoing_items ?? [];
    if (outgoing.length === 0) return;

    const syncedRows: EditableDeviceRow[] = [];
    for (const out of outgoing) {
        const brand = guessBrandFromName(out.item_name);
        if (out.serial_numbers && out.serial_numbers.length > 0) {
            for (const sn of out.serial_numbers) {
                syncedRows.push({
                    item_id: out.item_id,
                    nama_perangkat: out.item_name,
                    brand,
                    lokasi: '',
                    ip: '',
                    mac_address: '',
                    serial_number: sn,
                    keterangan: `Gudang (${out.reference})`,
                    status: 'Terpasang',
                });
            }
        } else {
            syncedRows.push({
                item_id: out.item_id,
                nama_perangkat: out.item_name,
                brand,
                lokasi: '',
                ip: '',
                mac_address: '',
                serial_number: '',
                keterangan: `Qty ${out.quantity} · Gudang (${out.reference})`,
                status: 'Terpasang',
            });
        }
    }

    if (syncedRows.length > 0) {
        form.hasDeviceReplacement = true;
        // Ganti baris kosong pertama jika belum diisi
        const hasOnlyEmptyRow =
            form.replacedDevices.length === 1 &&
            !form.replacedDevices[0].nama_perangkat.trim() &&
            !form.replacedDevices[0].serial_number.trim();
        form.replacedDevices = hasOnlyEmptyRow ? syncedRows : [...form.replacedDevices, ...syncedRows];
    }
}

const form = reactive({
    // I. Supervisi BLiP
    supervisiPerusahaan: 'PT Blip Integrator Provider',
    supervisiNama: '',
    supervisiJabatan: 'Technical Support',
    // II. Vendor Pelaksana (opsional)
    hasVendor: false,
    vendorPerusahaan: '',
    vendorNama: '',
    vendorJabatan: '',
    vendorEmail: '',
    vendorNoTelp: '',
    // Data Site & Pekerjaan
    namaSite: '',
    alamatSite: '',
    koordinatSite: '',
    ket: '',
    kegiatan: '',
    tanggalMulai: '',
    tanggalSelesai: '',
    lastmile: '',
    // Form Visit Customer
    permasalahan: '',
    indikasi: '',
    penyelesaian: '',
    perubahanKonfigurasi: '',
    // Penggantian Perangkat
    hasDeviceReplacement: false,
    replacedDevices: [] as EditableDeviceRow[],
    // Tanda Tangan Digital
    teknisiSignerName: '',
    teknisiSignatureDataUrl: null as string | null,
    pelangganSignerName: '',
    pelangganSignatureDataUrl: null as string | null,
});

// Foto Dokumentasi (hanya di memori -> masuk Word .docx, tidak disimpan ke DB)
type PhotoEntry = RequestVisitPhotoItem & { previewUrl: string | null };
const visitPhotos = ref<PhotoEntry[]>([]);
const captureKonfigurasiFile = ref<File | null>(null);
const captureKonfigurasiPreview = ref<string | null>(null);
const captureKonfigurasiCaption = ref('Capture Konfigurasi');

const titikPenempatanApFile = ref<File | null>(null);
const titikPenempatanApPreview = ref<string | null>(null);
const titikPenempatanApCaption = ref('Titik Penempatan AP');

// Camera modal state
const cameraOpen = ref(false);
const cameraTarget = ref<{ kind: 'visit'; index: number } | { kind: 'konfig' } | { kind: 'ap' } | null>(null);
const cameraTitle = ref('');

function revokeAllPreviews() {
    for (const p of visitPhotos.value) {
        if (p.previewUrl) URL.revokeObjectURL(p.previewUrl);
    }
    if (captureKonfigurasiPreview.value) URL.revokeObjectURL(captureKonfigurasiPreview.value);
    if (titikPenempatanApPreview.value) URL.revokeObjectURL(titikPenempatanApPreview.value);
}

onBeforeUnmount(() => revokeAllPreviews());

watch(
    () => [props.open, props.workOrder?.id],
    ([isOpen]) => {
        if (!isOpen || !props.workOrder) return;
        const wo = props.workOrder;
        const saved = wo.latest_installation_report?.network_details?.request_visit ?? null;

        activeStep.value = 1;
        errorMessage.value = '';
        hasDownloadedDoc.value = false;

        // Sinkron nama teknisi (Lead + Tim Pendamping)
        const techNames: string[] = [];
        if (wo.assigned_technician?.name) techNames.push(wo.assigned_technician.name);
        if (Array.isArray(wo.team_technicians)) {
            for (const t of wo.team_technicians) {
                if (t.name && !techNames.includes(t.name)) techNames.push(t.name);
            }
        }

        form.supervisiPerusahaan = saved?.supervisiPerusahaan || 'PT Blip Integrator Provider';
        form.supervisiNama = saved?.supervisiNama || techNames.join(', ');
        form.supervisiJabatan = saved?.supervisiJabatan || 'Technical Support';

        form.hasVendor = Boolean(saved?.hasVendor ?? false);
        form.vendorPerusahaan = saved?.vendorPerusahaan || '';
        form.vendorNama = saved?.vendorNama || '';
        form.vendorJabatan = saved?.vendorJabatan || '';
        form.vendorEmail = saved?.vendorEmail || '';
        form.vendorNoTelp = saved?.vendorNoTelp || '';

        const woTypeLabel =
            wo.type === 'DISMANTLE'
                ? 'Dismantle'
                : wo.type === 'INSTALASI'
                  ? 'Instalasi Baru'
                  : 'Request Visit';

        form.namaSite = saved?.namaSite || wo.customer?.nama_pelanggan || '';
        form.alamatSite = saved?.alamatSite || wo.customer?.alamat || '';
        form.koordinatSite = saved?.koordinatSite || wo.customer?.koordinat || '';
        form.lastmile = saved?.lastmile || wo.customer?.lastmile || 'FO';
        form.ket = saved?.ket || wo.notes || '';
        form.kegiatan = saved?.kegiatan || woTypeLabel;
        form.tanggalMulai = saved?.tanggalMulai || toLocalDatetimeInput(wo.started_at);
        // Jam selesai diisi otomatis ketika pelanggan sudah menginput nama dan TTD
        form.tanggalSelesai = saved?.tanggalSelesai || '';

        form.permasalahan = saved?.permasalahan || '';
        form.indikasi = saved?.indikasi || '';
        form.penyelesaian = saved?.penyelesaian || '';
        form.perubahanKonfigurasi = saved?.perubahanKonfigurasi || '';

        form.hasDeviceReplacement = Boolean(saved?.hasDeviceReplacement ?? false);
        form.replacedDevices = Array.isArray(saved?.replacedDevices) && saved.replacedDevices.length > 0
            ? saved.replacedDevices.map((r: any) => ({ ...emptyDeviceRow(), ...r }))
            : [];

        form.teknisiSignerName = saved?.teknisiSignerName || form.supervisiNama || '';
        form.teknisiSignatureDataUrl = null;
        form.pelangganSignerName = saved?.pelangganSignerName || '';
        form.pelangganSignatureDataUrl = null;

        revokeAllPreviews();
        visitPhotos.value = [];
        captureKonfigurasiFile.value = null;
        captureKonfigurasiPreview.value = null;
        captureKonfigurasiCaption.value = 'Capture Konfigurasi';
        titikPenempatanApFile.value = null;
        titikPenempatanApPreview.value = null;
        titikPenempatanApCaption.value = 'Titik Penempatan AP';
    },
    { immediate: true },
);

function addVisitPhotoSlot() {
    const idx = visitPhotos.value.length + 1;
    visitPhotos.value.push({
        id: `vp-${Date.now()}-${idx}`,
        caption: `Dokumentasi Visit ${idx}`,
        file: null,
        previewUrl: null,
    });
}

function onVisitMultipleFilesPicked(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    if (files.length === 0) return;

    for (const file of files) {
        const idx = visitPhotos.value.length + 1;
        visitPhotos.value.push({
            id: `vp-${Date.now()}-${idx}-${Math.random().toString(36).slice(2, 6)}`,
            caption: `Dokumentasi Visit ${idx}`,
            file,
            previewUrl: URL.createObjectURL(file),
        });
    }
    input.value = '';
}

function onSingleVisitFilePicked(index: number, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    const slot = visitPhotos.value[index];
    if (slot) {
        if (slot.previewUrl) URL.revokeObjectURL(slot.previewUrl);
        slot.file = file;
        slot.previewUrl = URL.createObjectURL(file);
    }
    input.value = '';
}

function removeVisitPhotoSlot(index: number) {
    const item = visitPhotos.value[index];
    if (item?.previewUrl) URL.revokeObjectURL(item.previewUrl);
    visitPhotos.value.splice(index, 1);
}

function openCameraForVisit(index: number) {
    cameraTarget.value = { kind: 'visit', index };
    cameraTitle.value = visitPhotos.value[index]?.caption || `Dokumentasi Visit ${index + 1}`;
    cameraOpen.value = true;
}

function openCameraForKonfig() {
    cameraTarget.value = { kind: 'konfig' };
    cameraTitle.value = captureKonfigurasiCaption.value || 'Capture Konfigurasi';
    cameraOpen.value = true;
}

function openCameraForAp() {
    cameraTarget.value = { kind: 'ap' };
    cameraTitle.value = titikPenempatanApCaption.value || 'Titik Penempatan AP';
    cameraOpen.value = true;
}

function handleCameraCaptured(file: File) {
    const target = cameraTarget.value;
    if (!target) return;

    if (target.kind === 'visit') {
        const slot = visitPhotos.value[target.index];
        if (slot) {
            if (slot.previewUrl) URL.revokeObjectURL(slot.previewUrl);
            slot.file = file;
            slot.previewUrl = URL.createObjectURL(file);
        }
    } else if (target.kind === 'konfig') {
        if (captureKonfigurasiPreview.value) URL.revokeObjectURL(captureKonfigurasiPreview.value);
        captureKonfigurasiFile.value = file;
        captureKonfigurasiPreview.value = URL.createObjectURL(file);
    } else if (target.kind === 'ap') {
        if (titikPenempatanApPreview.value) URL.revokeObjectURL(titikPenempatanApPreview.value);
        titikPenempatanApFile.value = file;
        titikPenempatanApPreview.value = URL.createObjectURL(file);
    }
    cameraOpen.value = false;
}

function addDeviceRow() {
    form.replacedDevices.push(emptyDeviceRow());
}

function removeDeviceRow(idx: number) {
    form.replacedDevices.splice(idx, 1);
}

watch(
    () => form.hasDeviceReplacement,
    (enabled) => {
        if (enabled && form.replacedDevices.length === 0) {
            form.replacedDevices.push(emptyDeviceRow());
        }
    },
);

// Jam selesai otomatis tercatat ketika pelanggan sudah mengisi Nama DAN Tanda Tangan
const isCustomerSignedComplete = computed(
    () => form.pelangganSignerName.trim().length > 0 && Boolean(form.pelangganSignatureDataUrl),
);

watch(isCustomerSignedComplete, (signed) => {
    if (signed) {
        if (!form.tanggalSelesai) {
            form.tanggalSelesai = toLocalDatetimeInput();
        }
    } else {
        form.tanggalSelesai = '';
    }
});

const HARI_ID = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const BULAN_ID = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

function formatDateTimeDisplay(raw: string): string {
    if (!raw) return 'Menunggu Nama & TTD Pelanggan';
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) return raw;
    return `${String(d.getDate()).padStart(2, '0')} ${BULAN_ID[d.getMonth()]} ${d.getFullYear()}, ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

function formatDateOnlyDisplay(raw: string): string {
    if (!raw) return '-';
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) return raw;
    return `${String(d.getDate()).padStart(2, '0')} ${BULAN_ID[d.getMonth()]} ${d.getFullYear()}`;
}

function formatTimeOnlyDisplay(raw: string): string {
    if (!raw) return '-';
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) return raw;
    return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

const previewDateParts = computed(() => {
    const raw = form.tanggalSelesai || form.tanggalMulai;
    const d = raw ? new Date(raw) : new Date();
    const valid = Number.isNaN(d.getTime()) ? new Date() : d;
    return {
        hari: HARI_ID[valid.getDay()],
        tgl: String(valid.getDate()),
        bulan: BULAN_ID[valid.getMonth()],
        tahun: String(valid.getFullYear()),
    };
});

const totalUploadedPhotos = computed(() => {
    let count = visitPhotos.value.filter((p) => p.file !== null).length;
    if (captureKonfigurasiFile.value) count++;
    if (titikPenempatanApFile.value) count++;
    return count;
});

function buildDocPayload() {
    return {
        woNumber: props.workOrder?.wo_number || '',
        supervisiPerusahaan: form.supervisiPerusahaan,
        supervisiNama: form.supervisiNama,
        supervisiJabatan: form.supervisiJabatan,
        hasVendor: form.hasVendor,
        vendorPerusahaan: form.vendorPerusahaan,
        vendorNama: form.vendorNama,
        vendorJabatan: form.vendorJabatan,
        vendorEmail: form.vendorEmail,
        vendorNoTelp: form.vendorNoTelp,
        namaSite: form.namaSite,
        alamatSite: form.alamatSite,
        koordinatSite: form.koordinatSite,
        ket: form.ket,
        kegiatan: form.kegiatan,
        tanggalMulai: form.tanggalMulai,
        tanggalSelesai: form.tanggalSelesai,
        lastmile: form.lastmile,
        permasalahan: form.permasalahan,
        indikasi: form.indikasi,
        penyelesaian: form.penyelesaian,
        perubahanKonfigurasi: form.perubahanKonfigurasi,
        visitPhotos: visitPhotos.value.map((p) => ({ id: p.id, caption: p.caption, file: p.file })),
        captureKonfigurasiFile: captureKonfigurasiFile.value,
        captureKonfigurasiCaption: captureKonfigurasiCaption.value,
        titikPenempatanApFile: titikPenempatanApFile.value,
        titikPenempatanApCaption: titikPenempatanApCaption.value,
        hasDeviceReplacement: form.hasDeviceReplacement,
        replacedDevices: form.replacedDevices,
        teknisiSignerName: form.teknisiSignerName || form.supervisiNama,
        teknisiSignatureDataUrl: form.teknisiSignatureDataUrl,
        pelangganSignerName: form.pelangganSignerName,
        pelangganSignatureDataUrl: form.pelangganSignatureDataUrl,
    };
}

async function downloadWordDoc() {
    errorMessage.value = '';
    isGeneratingDoc.value = true;
    try {
        await generateRequestVisitWordDoc(buildDocPayload());
        hasDownloadedDoc.value = true;
    } catch (err: any) {
        errorMessage.value = err?.message || 'Gagal membuat dokumen Word Request Visit.';
    } finally {
        isGeneratingDoc.value = false;
    }
}

async function submitReport() {
    if (!props.workOrder) return;
    errorMessage.value = '';

    if (!form.kegiatan.trim()) {
        errorMessage.value = 'Field Kegiatan pada Berita Acara wajib diisi.';
        activeStep.value = 1;
        return;
    }
    if (!form.penyelesaian.trim() && !form.permasalahan.trim()) {
        errorMessage.value = 'Minimal isi Permasalahan atau Penyelesaian pada Form Visit Customer.';
        activeStep.value = 2;
        return;
    }
    if (!form.pelangganSignerName.trim() || !form.pelangganSignatureDataUrl) {
        errorMessage.value = 'Nama & Tanda Tangan Pelanggan wajib diisi agar jam selesai pekerjaan tercatat otomatis.';
        activeStep.value = 5;
        return;
    }
    if (!form.teknisiSignatureDataUrl) {
        errorMessage.value = 'Tanda Tangan Teknisi wajib diisi sebelum mengirim laporan.';
        activeStep.value = 5;
        return;
    }

    const summaryParts = [
        `Kegiatan: ${form.kegiatan.trim()}`,
        form.permasalahan.trim() ? `Permasalahan: ${form.permasalahan.trim()}` : '',
        form.indikasi.trim() ? `Indikasi: ${form.indikasi.trim()}` : '',
        form.penyelesaian.trim() ? `Penyelesaian: ${form.penyelesaian.trim()}` : '',
        form.perubahanKonfigurasi.trim() ? `Perubahan/Ket: ${form.perubahanKonfigurasi.trim()}` : '',
    ].filter(Boolean);

    const warehouseMaterials = form.hasDeviceReplacement
        ? form.replacedDevices
              .filter((d) => Boolean(d.item_id))
              .map((d) => ({
                  item_id: Number(d.item_id),
                  item_name: d.nama_perangkat || getWarehouseItemById(d.item_id)?.name || 'Perangkat',
                  quantity: 1,
                  serial_numbers: d.serial_number.trim() ? [d.serial_number.trim()] : [],
              }))
        : [];

    isSubmitting.value = true;

    let docxFile: File | null = null;
    try {
        const { blob, filename } = await generateRequestVisitWordBlob(buildDocPayload());
        docxFile = new File([blob], filename, {
            type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        });
    } catch {
        docxFile = null;
    }

    router.post(
        `/work-orders/${props.workOrder.id}/report`,
        {
            actual_finished_at: form.tanggalSelesai || toLocalDatetimeInput(),
            technical_summary: summaryParts.join(' | ').slice(0, 1950),
            attachments: [],
            materials: warehouseMaterials,
            docx_file: docxFile,
            network_details: {
                request_visit: {
                    supervisiPerusahaan: form.supervisiPerusahaan,
                    supervisiNama: form.supervisiNama,
                    supervisiJabatan: form.supervisiJabatan,
                    hasVendor: form.hasVendor,
                    vendorPerusahaan: form.hasVendor ? form.vendorPerusahaan : null,
                    vendorNama: form.hasVendor ? form.vendorNama : null,
                    vendorJabatan: form.hasVendor ? form.vendorJabatan : null,
                    vendorEmail: form.hasVendor ? form.vendorEmail : null,
                    vendorNoTelp: form.hasVendor ? form.vendorNoTelp : null,
                    namaSite: form.namaSite,
                    alamatSite: form.alamatSite,
                    koordinatSite: form.koordinatSite,
                    ket: form.ket,
                    kegiatan: form.kegiatan,
                    tanggalMulai: form.tanggalMulai,
                    tanggalSelesai: form.tanggalSelesai,
                    lastmile: form.lastmile,
                    permasalahan: form.permasalahan,
                    indikasi: form.indikasi,
                    penyelesaian: form.penyelesaian,
                    perubahanKonfigurasi: form.perubahanKonfigurasi,
                    hasDeviceReplacement: form.hasDeviceReplacement,
                    replacedDevices: form.hasDeviceReplacement ? form.replacedDevices : [],
                    teknisiSignerName: form.teknisiSignerName || form.supervisiNama,
                    pelangganSignerName: form.pelangganSignerName,
                },
            },
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                emit('submitted');
                emit('close');
            },
            onError: (errors) => {
                isSubmitting.value = false;
                const firstErr = Object.values(errors)[0];
                errorMessage.value = typeof firstErr === 'string' ? firstErr : 'Gagal mengirim laporan Request Visit.';
            },
        },
    );
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open && workOrder"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-3 sm:p-4 backdrop-blur-xs"
        >
            <div class="relative flex max-h-[94vh] w-full max-w-3xl flex-col overflow-hidden rounded-3xl border border-border/80 bg-card shadow-2xl">
                <!-- Header -->
                <div class="flex items-center justify-between border-b border-border/70 px-5 py-4">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-9 items-center justify-center rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400">
                            <UserCheck class="size-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-foreground">
                                Berita Acara & Dokumentasi Request Visit
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                {{ workOrder.wo_number }} · {{ workOrder.customer?.nama_pelanggan }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-xl p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="emit('close')"
                    >
                        <X class="size-5" />
                    </button>
                </div>

                <!-- Step Indicator -->
                <div class="flex flex-wrap items-center gap-1.5 border-b border-border/60 bg-muted/30 px-5 py-2.5 text-[11px] font-bold">
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 transition-all"
                        :class="activeStep === 1 ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-background text-muted-foreground hover:text-foreground'"
                        @click="activeStep = 1"
                    >
                        1. Berita Acara & Site
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 transition-all"
                        :class="activeStep === 2 ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-background text-muted-foreground hover:text-foreground'"
                        @click="activeStep = 2"
                    >
                        2. Form Visit Customer
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 transition-all"
                        :class="activeStep === 3 ? 'bg-[#fb4f00] text-white shadow-2xs' : 'bg-background text-muted-foreground hover:text-foreground'"
                        @click="activeStep = 3"
                    >
                        3. Dokumentasi &amp; Perangkat
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 transition-all"
                        :class="activeStep === 4 ? 'bg-sky-600 text-white shadow-2xs' : 'bg-background text-muted-foreground hover:text-foreground'"
                        @click="activeStep = 4"
                    >
                        4. Preview Dokumen
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-1.5 transition-all"
                        :class="activeStep === 5 ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-background text-muted-foreground hover:text-foreground'"
                        @click="activeStep = 5"
                    >
                        5. Tanda Tangan &amp; Kirim
                    </button>
                </div>

                <!-- Body -->
                <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4 text-xs">
                    <div
                        v-if="errorMessage"
                        class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs font-semibold text-rose-700 dark:text-rose-300"
                    >
                        {{ errorMessage }}
                    </div>

                    <!-- STEP 1: BERITA ACARA & DATA SITE -->
                    <div v-if="activeStep === 1" class="space-y-4">
                        <!-- I. Supervisi BLiP -->
                        <div class="rounded-2xl border border-border/70 bg-muted/20 p-4 space-y-3">
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-foreground">
                                I. Supervisi BLiP
                            </h4>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Perusahaan</label>
                                    <input
                                        v-model="form.supervisiPerusahaan"
                                        type="text"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Nama Teknisi (Sinkron)</label>
                                    <input
                                        v-model="form.supervisiNama"
                                        type="text"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs font-semibold focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Jabatan</label>
                                    <input
                                        v-model="form.supervisiJabatan"
                                        type="text"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- II. Vendor Pelaksana (Opsional) -->
                        <div class="rounded-2xl border border-border/70 bg-muted/20 p-4 space-y-3">
                            <label class="flex cursor-pointer items-center justify-between">
                                <span class="text-xs font-extrabold uppercase tracking-wider text-foreground">
                                    II. Vendor Pelaksana (Opsional)
                                </span>
                                <span class="inline-flex items-center gap-2 text-xs font-semibold text-foreground">
                                    <input
                                        v-model="form.hasVendor"
                                        type="checkbox"
                                        class="size-4 rounded border-border accent-[#fb4f00]"
                                    />
                                    <span>Ada Vendor Pelaksana</span>
                                </span>
                            </label>

                            <div v-if="form.hasVendor" class="grid gap-3 sm:grid-cols-2 pt-1">
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Perusahaan Vendor</label>
                                    <input
                                        v-model="form.vendorPerusahaan"
                                        type="text"
                                        placeholder="Nama perusahaan vendor..."
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Nama</label>
                                    <input
                                        v-model="form.vendorNama"
                                        type="text"
                                        placeholder="Nama PIC vendor..."
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Jabatan</label>
                                    <input
                                        v-model="form.vendorJabatan"
                                        type="text"
                                        placeholder="Jabatan..."
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Email</label>
                                    <input
                                        v-model="form.vendorEmail"
                                        type="email"
                                        placeholder="email@vendor.com"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="text-[11px] font-semibold text-muted-foreground">No Telp</label>
                                    <input
                                        v-model="form.vendorNoTelp"
                                        type="text"
                                        placeholder="08xxxxxxxxxx"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Data Site & Pekerjaan -->
                        <div class="rounded-2xl border border-border/70 bg-background p-4 space-y-3">
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-foreground">
                                Informasi Site & Pekerjaan
                            </h4>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Nama Site (Sinkron Pelanggan)</label>
                                    <input
                                        v-model="form.namaSite"
                                        type="text"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-muted/30 px-3 text-xs font-semibold focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Lastmile (Sinkron Pelanggan)</label>
                                    <input
                                        v-model="form.lastmile"
                                        type="text"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-muted/30 px-3 text-xs font-semibold focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="text-[11px] font-semibold text-muted-foreground">Alamat Site (Sinkron Pelanggan)</label>
                                    <input
                                        v-model="form.alamatSite"
                                        type="text"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-muted/30 px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Koordinat Site (Sinkron Pelanggan)</label>
                                    <input
                                        v-model="form.koordinatSite"
                                        type="text"
                                        placeholder="-8.5833, 116.1167"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-muted/30 px-3 font-mono text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Ket (Input Manual)</label>
                                    <input
                                        v-model="form.ket"
                                        type="text"
                                        placeholder="Keterangan singkat..."
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="text-[11px] font-bold text-foreground">
                                        Kegiatan * <span class="font-normal text-muted-foreground">(otomatis dicetak tebal / bold di Berita Acara)</span>
                                    </label>
                                    <input
                                        v-model="form.kegiatan"
                                        type="text"
                                        placeholder="Contoh: Request Visit Rekonfigurasi Jaringan & Penambahan Access Point"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs font-bold focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Tanggal Mulai Pekerjaan (s/d Jam & Menit)</label>
                                    <input
                                        v-model="form.tanggalMulai"
                                        type="datetime-local"
                                        class="mt-1 h-9 w-full rounded-xl border border-border bg-background px-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-muted-foreground">Tanggal Selesai Pekerjaan (Otomatis saat TTD Pelanggan)</label>
                                    <div
                                        class="mt-1 flex h-9 w-full items-center gap-1.5 rounded-xl border px-3 text-xs font-semibold"
                                        :class="
                                            form.tanggalSelesai
                                                ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                : 'border-amber-500/40 bg-amber-500/5 text-amber-700 dark:text-amber-300'
                                        "
                                    >
                                        <Clock class="size-3.5 shrink-0" />
                                        <span class="truncate">{{ formatDateTimeDisplay(form.tanggalSelesai) }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: FORM VISIT CUSTOMER -->
                    <div v-if="activeStep === 2" class="space-y-4">
                        <div class="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-3.5 text-xs">
                            <p class="font-extrabold text-amber-800 dark:text-amber-300">DATA PELAKSANA (Otomatis Sinkron)</p>
                            <div class="mt-1.5 grid gap-1 sm:grid-cols-3 text-[11px] text-muted-foreground">
                                <span>Pelaksana: <strong class="text-foreground">{{ form.supervisiNama || '-' }}</strong></span>
                                <span>Mulai: <strong class="text-foreground">{{ formatDateTimeDisplay(form.tanggalMulai) }}</strong></span>
                                <span>Selesai: <strong class="text-foreground">{{ formatDateTimeDisplay(form.tanggalSelesai) }}</strong></span>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-border/70 bg-background p-4 space-y-3">
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-foreground">
                                Kegiatan Maintenance / Visit
                            </h4>
                            <div>
                                <label class="text-[11px] font-bold text-foreground">Permasalahan *</label>
                                <textarea
                                    v-model="form.permasalahan"
                                    rows="2"
                                    placeholder="Jelaskan permasalahan atau kebutuhan kunjungan dari pelanggan..."
                                    class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                ></textarea>
                            </div>
                            <div>
                                <label class="text-[11px] font-bold text-foreground">Indikasi</label>
                                <textarea
                                    v-model="form.indikasi"
                                    rows="2"
                                    placeholder="Hasil pengecekan awal / indikasi penyebab..."
                                    class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                ></textarea>
                            </div>
                            <div>
                                <label class="text-[11px] font-bold text-foreground">Penyelesaian *</label>
                                <textarea
                                    v-model="form.penyelesaian"
                                    rows="3"
                                    placeholder="Langkah penanganan dan hasil akhir pengujian..."
                                    class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                ></textarea>
                            </div>
                            <div>
                                <label class="text-[11px] font-bold text-foreground">Perubahan Konfigurasi / Keterangan Tambahan</label>
                                <textarea
                                    v-model="form.perubahanKonfigurasi"
                                    rows="2"
                                    placeholder="Catat perubahan IP, VLAN, SSID, routing, atau keterangan tambahan lainnya..."
                                    class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs focus:border-[#fb4f00] focus:outline-none"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 3: DOKUMENTASI VISIT & PENGGANTIAN PERANGKAT -->
                    <div v-if="activeStep === 3" class="space-y-4">
                        <!-- Grid Foto Dokumentasi Visit -->
                        <div class="rounded-2xl border border-border/70 bg-background p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-foreground">
                                        Dokumentasi Visit (Masuk ke Word .docx)
                                    </h4>
                                    <p class="text-[11px] text-muted-foreground">
                                        Upload banyak foto sekaligus atau ambil lewat Kamera Conota. Foto langsung disisipkan ke dokumen Word (tanpa membebani database).
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-sky-600 px-3 py-1.5 text-[11px] font-bold text-white shadow-xs hover:bg-sky-500">
                                        <Upload class="size-3.5" />
                                        <span>Upload Multiple Foto</span>
                                        <input
                                            type="file"
                                            accept="image/*"
                                            multiple
                                            class="hidden"
                                            @change="onVisitMultipleFilesPicked($event)"
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-xl bg-[#fb4f00] px-3 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04700]"
                                        @click="addVisitPhotoSlot"
                                    >
                                        <Plus class="size-3.5" />
                                        <span>Tambah Foto</span>
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="visitPhotos.length === 0"
                                class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border bg-muted/15 p-8 text-center"
                            >
                                <p class="text-xs text-muted-foreground">
                                    Belum ada dokumentasi foto visit. Pilih beberapa foto sekaligus atau tambahkan item satu per satu.
                                </p>
                                <div class="flex flex-wrap items-center justify-center gap-2">
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-sky-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-500">
                                        <Upload class="size-3.5" />
                                        <span>Upload Multiple Foto</span>
                                        <input
                                            type="file"
                                            accept="image/*"
                                            multiple
                                            class="hidden"
                                            @change="onVisitMultipleFilesPicked($event)"
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                        @click="addVisitPhotoSlot"
                                    >
                                        <Plus class="size-3.5" />
                                        <span>Tambah Foto Manual</span>
                                    </button>
                                </div>
                            </div>

                            <div v-else class="grid gap-3 sm:grid-cols-2">
                                <div
                                    v-for="(slot, idx) in visitPhotos"
                                    :key="slot.id"
                                    class="rounded-xl border border-border/80 bg-muted/20 p-3 space-y-2"
                                >
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-muted-foreground">Foto #{{ idx + 1 }}</span>
                                        <button
                                            type="button"
                                            class="text-rose-500 hover:text-rose-600"
                                            title="Hapus foto"
                                            @click="removeVisitPhotoSlot(idx)"
                                        >
                                            <Trash2 class="size-3.5" />
                                        </button>
                                    </div>

                                    <div
                                        v-if="slot.previewUrl"
                                        class="relative overflow-hidden rounded-lg border border-border bg-black/5"
                                    >
                                        <img :src="slot.previewUrl" alt="Preview" class="h-36 w-full object-contain bg-black/5" />
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                            @click="openCameraForVisit(idx)"
                                        >
                                            <Camera class="size-3.5" />
                                            <span>Kamera Conota</span>
                                        </button>
                                        <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted">
                                            <Upload class="size-3.5" />
                                            <span>Galeri / File</span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                class="hidden"
                                                @change="onSingleVisitFilePicked(idx, $event)"
                                            />
                                        </label>
                                    </div>

                                    <input
                                        v-model="slot.caption"
                                        type="text"
                                        placeholder="Keterangan Gambar..."
                                        class="h-8 w-full rounded-lg border border-border bg-background px-2.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                            </div>

                            <!-- Capture Konfigurasi & Titik Penempatan AP -->
                            <div class="grid gap-3 sm:grid-cols-2 pt-2 border-t border-border/60">
                                <div class="rounded-xl border border-border/80 bg-muted/20 p-3 space-y-2">
                                    <span class="text-[11px] font-bold text-foreground block">Capture Konfigurasi</span>
                                    <div v-if="captureKonfigurasiPreview" class="relative overflow-hidden rounded-lg border border-border">
                                        <img :src="captureKonfigurasiPreview" alt="Capture Konfigurasi" class="h-32 w-full object-cover" />
                                        <button
                                            type="button"
                                            class="absolute right-2 bottom-2 inline-flex items-center gap-1 rounded-lg bg-black/70 px-2 py-1 text-[10px] font-bold text-white"
                                            @click="openCameraForKonfig"
                                        >
                                            <Camera class="size-3" /> Ganti
                                        </button>
                                    </div>
                                    <button
                                        v-else
                                        type="button"
                                        class="flex h-24 w-full flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-border bg-background text-muted-foreground hover:border-[#fb4f00] hover:text-[#fb4f00]"
                                        @click="openCameraForKonfig"
                                    >
                                        <Camera class="size-5" />
                                        <span class="text-[11px] font-semibold">Upload Capture Konfigurasi</span>
                                    </button>
                                    <input
                                        v-model="captureKonfigurasiCaption"
                                        type="text"
                                        class="h-8 w-full rounded-lg border border-border bg-background px-2.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>

                                <div class="rounded-xl border border-border/80 bg-muted/20 p-3 space-y-2">
                                    <span class="text-[11px] font-bold text-foreground block">Titik Penempatan AP</span>
                                    <div v-if="titikPenempatanApPreview" class="relative overflow-hidden rounded-lg border border-border">
                                        <img :src="titikPenempatanApPreview" alt="Titik Penempatan AP" class="h-32 w-full object-cover" />
                                        <button
                                            type="button"
                                            class="absolute right-2 bottom-2 inline-flex items-center gap-1 rounded-lg bg-black/70 px-2 py-1 text-[10px] font-bold text-white"
                                            @click="openCameraForAp"
                                        >
                                            <Camera class="size-3" /> Ganti
                                        </button>
                                    </div>
                                    <button
                                        v-else
                                        type="button"
                                        class="flex h-24 w-full flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-border bg-background text-muted-foreground hover:border-[#fb4f00] hover:text-[#fb4f00]"
                                        @click="openCameraForAp"
                                    >
                                        <Camera class="size-5" />
                                        <span class="text-[11px] font-semibold">Upload Titik Penempatan AP</span>
                                    </button>
                                    <input
                                        v-model="titikPenempatanApCaption"
                                        type="text"
                                        class="h-8 w-full rounded-lg border border-border bg-background px-2.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Penggantian Perangkat (Opsional) -->
                        <div class="rounded-2xl border border-border/70 bg-background p-4 space-y-3">
                            <label class="flex cursor-pointer items-center justify-between">
                                <span class="text-xs font-extrabold uppercase tracking-wider text-foreground flex items-center gap-1.5">
                                    <Wrench class="size-4 text-[#fb4f00]" />
                                    Penggantian Perangkat (Opsional)
                                </span>
                                <span class="inline-flex items-center gap-2 text-xs font-semibold text-foreground">
                                    <input
                                        v-model="form.hasDeviceReplacement"
                                        type="checkbox"
                                        class="size-4 rounded border-border accent-[#fb4f00]"
                                    />
                                    <span>Ada Penggantian Perangkat</span>
                                </span>
                            </label>

                            <div v-if="form.hasDeviceReplacement" class="space-y-3 pt-1">
                                <!-- Banner Sinkron Barang Keluar Gudang untuk WO ini -->
                                <div
                                    v-if="workOrder?.warehouse_outgoing_items && workOrder.warehouse_outgoing_items.length > 0"
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/5 px-3 py-2 text-[11px]"
                                >
                                    <span class="flex items-center gap-1.5 font-semibold text-emerald-700 dark:text-emerald-300">
                                        <Package class="size-3.5 shrink-0" />
                                        Tersedia {{ workOrder.warehouse_outgoing_items.length }} item Barang Keluar Gudang untuk WO ini.
                                    </span>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-emerald-500"
                                        @click="syncFromWoOutgoingStock"
                                    >
                                        <RefreshCw class="size-3" />
                                        <span>Sinkron dari Barang Keluar</span>
                                    </button>
                                </div>

                                <div
                                    v-for="(dev, dIdx) in form.replacedDevices"
                                    :key="dIdx"
                                    class="rounded-xl border border-border/80 bg-muted/20 p-3 space-y-2.5"
                                >
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-extrabold text-foreground">Perangkat #{{ dIdx + 1 }}</span>
                                        <button
                                            v-if="form.replacedDevices.length > 1"
                                            type="button"
                                            class="text-rose-500 hover:text-rose-600"
                                            @click="removeDeviceRow(dIdx)"
                                        >
                                            <Trash2 class="size-3.5" />
                                        </button>
                                    </div>

                                    <!-- Opsi Sinkron Stok Gudang -->
                                    <div
                                        v-if="warehouseItems && warehouseItems.length > 0"
                                        class="grid gap-2 rounded-lg border border-sky-500/25 bg-sky-500/5 p-2 sm:grid-cols-2"
                                    >
                                        <div>
                                            <label class="text-[10px] font-bold text-sky-700 dark:text-sky-300 flex items-center gap-1">
                                                <Package class="size-3" />
                                                Sinkron dari Stok Gudang (Opsional)
                                            </label>
                                            <select
                                                :value="dev.item_id || ''"
                                                class="mt-1 h-8 w-full rounded-lg border border-border bg-background px-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                                                @change="onSelectWarehouseItem(dev, ($event.target as HTMLSelectElement).value)"
                                            >
                                                <option value="">-- Input Manual / Pilih dari Gudang --</option>
                                                <option v-for="item in warehouseItems" :key="item.id" :value="item.id">
                                                    {{ item.name }} (Stok: {{ item.remaining }} {{ item.unit }})
                                                </option>
                                            </select>
                                        </div>

                                        <div v-if="getWarehouseItemById(dev.item_id)?.available_serial_numbers?.length">
                                            <label class="text-[10px] font-bold text-sky-700 dark:text-sky-300">
                                                Pilih Serial Number Tersedia di Gudang
                                            </label>
                                            <select
                                                v-model="dev.serial_number"
                                                class="mt-1 h-8 w-full rounded-lg border border-border bg-background px-2 font-mono text-xs focus:border-[#fb4f00] focus:outline-none"
                                            >
                                                <option value="">-- Pilih SN Gudang --</option>
                                                <option
                                                    v-for="sn in getWarehouseItemById(dev.item_id)?.available_serial_numbers"
                                                    :key="sn.id"
                                                    :value="sn.serial_number"
                                                >
                                                    {{ sn.serial_number }}
                                                </option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="grid gap-2 sm:grid-cols-4">
                                        <input v-model="dev.nama_perangkat" type="text" placeholder="Nama Perangkat" class="h-8 rounded-lg border border-border bg-background px-2 text-xs" />
                                        <input v-model="dev.brand" type="text" placeholder="Brand" class="h-8 rounded-lg border border-border bg-background px-2 text-xs" />
                                        <input v-model="dev.lokasi" type="text" placeholder="Lokasi" class="h-8 rounded-lg border border-border bg-background px-2 text-xs" />
                                        <input v-model="dev.ip" type="text" placeholder="IP Address" class="h-8 rounded-lg border border-border bg-background px-2 font-mono text-xs" />
                                        <input v-model="dev.mac_address" type="text" placeholder="MAC Address" class="h-8 rounded-lg border border-border bg-background px-2 font-mono text-xs" />
                                        <input v-model="dev.serial_number" type="text" placeholder="Serial Number" class="h-8 rounded-lg border border-border bg-background px-2 font-mono text-xs" />
                                        <input v-model="dev.keterangan" type="text" placeholder="Keterangan" class="h-8 rounded-lg border border-border bg-background px-2 text-xs" />
                                        <input v-model="dev.status" type="text" placeholder="Status (Terpasang/Rusak)" class="h-8 rounded-lg border border-border bg-background px-2 text-xs" />
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-xl border border-dashed border-[#fb4f00] px-3 py-1.5 text-xs font-bold text-[#fb4f00] hover:bg-[#fb4f00]/5"
                                    @click="addDeviceRow"
                                >
                                    <Plus class="size-3.5" />
                                    <span>Tambah Baris Perangkat</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 4: PREVIEW DOKUMEN -->
                    <div v-if="activeStep === 4" class="space-y-4">
                        <div class="rounded-2xl border border-sky-500/30 bg-sky-500/5 p-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-xs font-extrabold text-sky-700 dark:text-sky-300">
                                    Unduh Berita Acara Dokumentasi Request Visit (.docx)
                                </p>
                                <p class="text-[11px] text-muted-foreground mt-0.5">
                                    Menggunakan kop resmi header & footer BLiP beserta {{ totalUploadedPhotos }} foto & tanda tangan digital.
                                </p>
                            </div>
                            <button
                                type="button"
                                :disabled="isGeneratingDoc"
                                class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-sky-500 disabled:opacity-50"
                                @click="downloadWordDoc"
                            >
                                <FileDown class="size-4" />
                                <span>{{ isGeneratingDoc ? 'Membuat Word...' : hasDownloadedDoc ? 'Unduh Ulang Word (.docx)' : 'Unduh Word (.docx)' }}</span>
                            </button>
                        </div>

                        <!-- Live Preview Dokumen (Format A4) -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-1.5 text-xs font-extrabold uppercase tracking-wider text-foreground">
                                <Eye class="size-4 text-[#fb4f00]" />
                                <span>Preview Dokumen Berita Acara</span>
                            </div>

                            <div class="space-y-4 rounded-2xl border border-border bg-muted/40 p-3 sm:p-4 max-h-[52vh] overflow-y-auto">
                                <!-- PREVIEW HALAMAN 1 -->
                                <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-5 sm:p-6 text-slate-900 shadow-xs space-y-3 text-[11px] leading-relaxed">
                                    <img src="/images/docx-template/image2.png" alt="" class="pointer-events-none absolute top-0 right-0 h-16 object-contain opacity-90" />
                                    <div class="relative flex items-center justify-between pb-2">
                                        <img src="/images/docx-template/image1.png" alt="BLiP" class="h-8 object-contain" />
                                        <span class="rounded bg-white/80 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500">Halaman 1 · Berita Acara</span>
                                    </div>

                                    <div class="text-center font-extrabold text-xs tracking-wide pt-1">
                                        <p>BERITA ACARA</p>
                                        <p>DOKUMENTASI REQUEST VISIT</p>
                                    </div>

                                    <p class="text-justify indent-6">
                                        Pada hari ini <strong>{{ previewDateParts.hari }}</strong> tanggal <strong>{{ previewDateParts.tgl }}</strong> bulan <strong>{{ previewDateParts.bulan }}</strong> tahun <strong>{{ previewDateParts.tahun }}</strong>, kami memberikan informasi dibawah ini mewakili <strong>PT Blip Integrator Provider</strong> disebut <strong>PIHAK PERTAMA</strong> dan <strong>{{ form.namaSite || '-' }}</strong> disebut <strong>PIHAK KEDUA</strong>, dengan informasi sebagai berikut:
                                    </p>

                                    <div class="pl-4 space-y-1">
                                        <p class="font-semibold">I. Supervisi BLiP</p>
                                        <div class="grid grid-cols-[130px_10px_1fr] pl-5">
                                            <span>Perusahaan</span><span>:</span><span>{{ form.supervisiPerusahaan || '-' }}</span>
                                            <span>Nama</span><span>:</span><span>{{ form.supervisiNama || '-' }}</span>
                                            <span>Jabatan</span><span>:</span><span>{{ form.supervisiJabatan || '-' }}</span>
                                        </div>

                                        <template v-if="form.hasVendor">
                                            <p class="font-semibold pt-1">II. Vendor Pelaksana</p>
                                            <div class="grid grid-cols-[130px_10px_1fr] pl-5">
                                                <span>Perusahaan</span><span>:</span><span>{{ form.vendorPerusahaan || '-' }}</span>
                                                <span>Nama</span><span>:</span><span>{{ form.vendorNama || '-' }}</span>
                                                <span>Jabatan</span><span>:</span><span>{{ form.vendorJabatan || '-' }}</span>
                                                <span>Email</span><span>:</span><span>{{ form.vendorEmail || '-' }}</span>
                                                <span>No Telp</span><span>:</span><span>{{ form.vendorNoTelp || '-' }}</span>
                                            </div>
                                        </template>
                                    </div>

                                    <p class="pt-1">Telah melakukan instalasi/maintenance sebagai berikut :</p>
                                    <div class="grid grid-cols-[155px_10px_1fr] gap-y-0.5">
                                        <span>Nama Site</span><span>:</span><span>{{ form.namaSite || '-' }}</span>
                                        <span>Alamat Site</span><span>:</span><span>{{ form.alamatSite || '-' }}</span>
                                        <span>Koordinat Site</span><span>:</span><span>{{ form.koordinatSite || '-' }}</span>
                                        <span>Ket</span><span>:</span><span>{{ form.ket || '-' }}</span>
                                        <span>Kegiatan</span><span>:</span><span class="font-bold">{{ form.kegiatan || '-' }}</span>
                                        <span>Tanggal Mulai Pekerjaan</span><span>:</span><span>{{ formatDateTimeDisplay(form.tanggalMulai) }}</span>
                                        <span>Tanggal Selesai Pekerjaan</span><span>:</span><span>{{ formatDateTimeDisplay(form.tanggalSelesai) }}</span>
                                        <span>Lastmile</span><span>:</span><span>{{ form.lastmile || '-' }}</span>
                                    </div>

                                    <p class="text-justify indent-6 pt-1">
                                        Data dokumentasi ini selanjutnya akan digunakan sebagai acuan oleh pihak PT Blip Integrator Provider untuk mengevaluasi secara teknis maupun administrasi atas site yang telah dikerjakan, berikut kami lampirkan dokumentasi pekerjaannya.
                                    </p>

                                    <!-- Preview Tanda Tangan -->
                                    <div class="grid grid-cols-2 gap-4 pt-3 text-center">
                                        <div class="space-y-1">
                                            <p class="font-bold">PIHAK PERTAMA (Teknisi)</p>
                                            <p class="text-[10px] text-slate-500">{{ form.supervisiPerusahaan || 'PT Blip Integrator Provider' }}</p>
                                            <div class="flex h-16 items-center justify-center">
                                                <img v-if="form.teknisiSignatureDataUrl" :src="form.teknisiSignatureDataUrl" alt="TTD Teknisi" class="max-h-14 object-contain" />
                                                <span v-else class="text-[10px] italic text-slate-400">(Belum TTD)</span>
                                            </div>
                                            <p class="font-bold">( {{ form.teknisiSignerName || form.supervisiNama || '........................' }} )</p>
                                        </div>
                                        <div class="space-y-1">
                                            <p class="font-bold">PIHAK KEDUA (Pelanggan)</p>
                                            <p class="text-[10px] text-slate-500">{{ form.namaSite || 'Pelanggan' }}</p>
                                            <div class="flex h-16 items-center justify-center">
                                                <img v-if="form.pelangganSignatureDataUrl" :src="form.pelangganSignatureDataUrl" alt="TTD Pelanggan" class="max-h-14 object-contain" />
                                                <span v-else class="text-[10px] italic text-slate-400">(Belum TTD)</span>
                                            </div>
                                            <p class="font-bold">( {{ form.pelangganSignerName || '........................' }} )</p>
                                        </div>
                                    </div>
                                    <!-- Footer Kop BLiP -->
                                    <div class="relative pt-4 text-[9px] leading-tight">
                                        <p class="font-bold text-[#66A825]">HEAD QUARTERS NTB</p>
                                        <p class="text-slate-700">JL. Angsoka No.10, Mataram Barat, Kec. Selaparang, Kota Mataram, Provinsi Nusa Tenggara Barat 83126</p>
                                        <p class="text-slate-700">
                                            <strong class="text-[#66A825]">Phone</strong> +62370 7508629 | <strong class="text-[#66A825]">Email.</strong> <span class="text-[#0563C1] underline">domore@blip.co.id</span> | <strong class="text-[#66A825]">Website.</strong> Blip.net.id | <strong class="text-[#66A825]">Instagram</strong> @myblip.id
                                        </p>
                                    </div>
                                </div>

                                <!-- PREVIEW HALAMAN 2 -->
                                <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-5 sm:p-6 text-slate-900 shadow-xs space-y-3 text-[11px]">
                                    <img src="/images/docx-template/image2.png" alt="" class="pointer-events-none absolute top-0 right-0 h-16 object-contain opacity-90" />
                                    <div class="relative flex items-center justify-between pb-2">
                                        <img src="/images/docx-template/image1.png" alt="BLiP" class="h-8 object-contain" />
                                        <span class="rounded bg-white/80 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500">Halaman 2 · Form Visit & Dokumentasi</span>
                                    </div>

                                    <p class="text-center font-extrabold text-xs">FORM VISIT CUSTOMER</p>

                                    <table class="w-full border-collapse border border-slate-700 text-[10px]">
                                        <thead>
                                            <tr class="bg-[#FFC000] font-bold">
                                                <th colspan="3" class="border border-slate-700 px-2 py-1 text-left">DATA PELAKSANA</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td class="border border-slate-700 px-2 py-1 font-medium w-1/3">Nama Pelaksana</td>
                                                <td colspan="2" class="border border-slate-700 px-2 py-1">{{ form.supervisiNama || '-' }}</td>
                                            </tr>
                                            <tr class="bg-slate-50 font-medium">
                                                <td class="border border-slate-700 px-2 py-1">Tanggal Visit</td>
                                                <td class="border border-slate-700 px-2 py-1">Waktu Datang</td>
                                                <td class="border border-slate-700 px-2 py-1">Waktu Selesai</td>
                                            </tr>
                                            <tr>
                                                <td class="border border-slate-700 px-2 py-1">{{ formatDateOnlyDisplay(form.tanggalMulai) }}</td>
                                                <td class="border border-slate-700 px-2 py-1">Pkl {{ formatTimeOnlyDisplay(form.tanggalMulai) }}</td>
                                                <td class="border border-slate-700 px-2 py-1">Pkl {{ formatTimeOnlyDisplay(form.tanggalSelesai) }}</td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <table class="w-full border-collapse border border-slate-700 text-[10px]">
                                        <thead>
                                            <tr class="bg-[#FFC000] font-bold">
                                                <th colspan="2" class="border border-slate-700 px-2 py-1 text-left">KEGIATAN MAINTENANCE</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td class="border border-slate-700 px-2 py-1 font-medium w-1/3">Permasalahan</td>
                                                <td class="border border-slate-700 px-2 py-1 whitespace-pre-line">{{ form.permasalahan || '-' }}</td>
                                            </tr>
                                            <tr>
                                                <td class="border border-slate-700 px-2 py-1 font-medium">Indikasi</td>
                                                <td class="border border-slate-700 px-2 py-1 whitespace-pre-line">{{ form.indikasi || '-' }}</td>
                                            </tr>
                                            <tr>
                                                <td class="border border-slate-700 px-2 py-1 font-medium">Penyelesaian</td>
                                                <td class="border border-slate-700 px-2 py-1 whitespace-pre-line">{{ form.penyelesaian || '-' }}</td>
                                            </tr>
                                            <tr>
                                                <td class="border border-slate-700 px-2 py-1 font-medium">Perubahan Konfigurasi / Keterangan tambahan</td>
                                                <td class="border border-slate-700 px-2 py-1 whitespace-pre-line">{{ form.perubahanKonfigurasi || '-' }}</td>
                                            </tr>
                                            <tr class="bg-[#FFC000] font-bold text-center">
                                                <td colspan="2" class="border border-slate-700 px-2 py-1">DOKUMENTASI VISIT</td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <!-- Preview Foto Grid -->
                                    <div class="grid grid-cols-2 gap-2">
                                        <div
                                            v-for="slot in visitPhotos"
                                            :key="slot.id"
                                            class="border border-slate-700 overflow-hidden"
                                        >
                                            <div class="flex h-24 items-center justify-center bg-slate-50">
                                                <img v-if="slot.previewUrl" :src="slot.previewUrl" :alt="slot.caption" class="h-full w-full object-cover" />
                                                <span v-else class="text-[10px] italic text-slate-400">(Belum ada foto)</span>
                                            </div>
                                            <div class="border-t border-slate-700 px-2 py-1 text-center text-[10px]">
                                                {{ slot.caption || 'Keterangan Gambar' }}
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Preview Capture Konfigurasi & Titik AP -->
                                    <div class="grid grid-cols-2 gap-2">
                                        <div class="border border-slate-700">
                                            <div class="flex h-20 items-center justify-center bg-slate-50">
                                                <img v-if="captureKonfigurasiPreview" :src="captureKonfigurasiPreview" alt="Capture Konfigurasi" class="h-full w-full object-cover" />
                                                <span v-else class="text-[10px] italic text-slate-400">(Belum ada foto)</span>
                                            </div>
                                            <div class="border-t border-slate-700 px-2 py-1 text-center text-[10px] font-bold">
                                                {{ captureKonfigurasiCaption || 'Capture Konfigurasi' }}
                                            </div>
                                        </div>
                                        <div class="border border-slate-700">
                                            <div class="flex h-20 items-center justify-center bg-slate-50">
                                                <img v-if="titikPenempatanApPreview" :src="titikPenempatanApPreview" alt="Titik Penempatan AP" class="h-full w-full object-cover" />
                                                <span v-else class="text-[10px] italic text-slate-400">(Belum ada foto)</span>
                                            </div>
                                            <div class="border-t border-slate-700 px-2 py-1 text-center text-[10px] font-bold">
                                                {{ titikPenempatanApCaption || 'Titik Penempatan AP' }}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- PREVIEW HALAMAN 3 (OPSIONAL) -->
                                <div
                                    v-if="form.hasDeviceReplacement"
                                    class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6 text-slate-900 shadow-xs space-y-2 text-[10px]"
                                >
                                    <div class="flex items-center justify-between border-b-2 border-[#fb4f00] pb-2">
                                        <span class="font-black tracking-tight text-[#fb4f00] text-sm">BLiP</span>
                                        <span class="text-[10px] text-slate-400">Halaman 3 · Penggantian Perangkat</span>
                                    </div>
                                    <p class="font-bold text-[11px]">Apabila terdapat penggantian perangkat</p>
                                    <div class="overflow-x-auto">
                                        <table class="w-full border-collapse border border-slate-700">
                                            <thead>
                                                <tr class="bg-slate-100 font-bold text-center">
                                                    <th class="border border-slate-700 px-1.5 py-1">No</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">Nama Perangkat</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">Brand</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">Lokasi</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">IP</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">MAC</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">SN</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">Ket</th>
                                                    <th class="border border-slate-700 px-1.5 py-1">Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="(d, idx) in form.replacedDevices" :key="idx">
                                                    <td class="border border-slate-700 px-1.5 py-1 text-center">{{ idx + 1 }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1">{{ d.nama_perangkat || '-' }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1">{{ d.brand || '-' }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1">{{ d.lokasi || '-' }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1 font-mono">{{ d.ip || '-' }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1 font-mono">{{ d.mac_address || '-' }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1 font-mono">{{ d.serial_number || '-' }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1">{{ d.keterangan || '-' }}</td>
                                                    <td class="border border-slate-700 px-1.5 py-1">{{ d.status || '-' }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 5 (TERAKHIR): TANDA TANGAN DIGITAL, UNDUH WORD & KIRIM -->
                    <div v-if="activeStep === 5" class="space-y-4">
                        <div class="rounded-2xl border border-border/70 bg-background p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-foreground flex items-center gap-1.5">
                                        <PenTool class="size-4 text-[#fb4f00]" />
                                        Tanda Tangan Teknisi &amp; Pelanggan
                                    </h4>
                                    <p class="text-[11px] text-muted-foreground mt-0.5">
                                        Jam selesai pekerjaan otomatis tercatat saat Pelanggan selesai mengisi Nama &amp; Tanda Tangan.
                                    </p>
                                </div>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[10px] font-bold"
                                    :class="
                                        form.tanggalSelesai
                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30'
                                            : 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30'
                                    "
                                >
                                    <Clock class="size-3" />
                                    <span v-if="form.tanggalSelesai">Selesai: {{ formatDateTimeDisplay(form.tanggalSelesai) }}</span>
                                    <span v-else>Menunggu Nama &amp; TTD Pelanggan</span>
                                </span>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <SignaturePad
                                    v-model="form.teknisiSignatureDataUrl"
                                    v-model:signer-name="form.teknisiSignerName"
                                    title="Tanda Tangan Teknisi (PIHAK PERTAMA)"
                                    :subtitle="form.supervisiPerusahaan || 'PT Blip Integrator Provider'"
                                    signer-placeholder="Nama teknisi pelaksana..."
                                />
                                <SignaturePad
                                    v-model="form.pelangganSignatureDataUrl"
                                    v-model:signer-name="form.pelangganSignerName"
                                    title="Tanda Tangan Pelanggan (PIHAK KEDUA)"
                                    :subtitle="form.namaSite || 'Pelanggan'"
                                    signer-placeholder="Nama PIC / Pelanggan..."
                                />
                            </div>
                        </div>

                        <div class="rounded-2xl border border-sky-500/30 bg-sky-500/5 p-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-xs font-extrabold text-sky-700 dark:text-sky-300">
                                    Unduh Berita Acara Dokumentasi Request Visit (.docx)
                                </p>
                                <p class="text-[11px] text-muted-foreground mt-0.5">
                                    Menggunakan kop resmi BLiP beserta {{ totalUploadedPhotos }} foto, jam selesai otomatis, dan tanda tangan digital.
                                </p>
                            </div>
                            <button
                                type="button"
                                :disabled="isGeneratingDoc"
                                class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-sky-500 disabled:opacity-50"
                                @click="downloadWordDoc"
                            >
                                <FileDown class="size-4" />
                                <span>{{ isGeneratingDoc ? 'Membuat Word...' : hasDownloadedDoc ? 'Unduh Ulang Word (.docx)' : 'Unduh Word (.docx)' }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer Navigation (Previous / Next / Submit) -->
                <div class="flex items-center justify-between gap-2 border-t border-border/70 bg-muted/20 px-5 py-3.5">
                    <button
                        v-if="activeStep > 1"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-xl border border-border bg-background px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                        @click="activeStep = (activeStep - 1) as 1 | 2 | 3 | 4 | 5"
                    >
                        <ChevronLeft class="size-4" />
                        <span>Sebelumnya</span>
                    </button>
                    <button
                        v-else
                        type="button"
                        class="rounded-xl border border-border bg-background px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                        @click="emit('close')"
                    >
                        Batal
                    </button>

                    <div class="flex items-center gap-2">
                        <button
                            v-if="activeStep < 5"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-xl bg-[#fb4f00] px-5 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#e04700]"
                            @click="activeStep = (activeStep + 1) as 1 | 2 | 3 | 4 | 5"
                        >
                            <span>Selanjutnya</span>
                            <ChevronRight class="size-4" />
                        </button>
                        <button
                            v-else
                            type="button"
                            :disabled="isSubmitting"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-500 disabled:opacity-50"
                            @click="submitReport"
                        >
                            <CheckCircle2 class="size-4" />
                            <span>{{ isSubmitting ? 'Mengirim...' : 'Kirim Laporan Request Visit' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kamera Geo Otomatis BLiP -->
        <ConotaCameraModal
            :open="cameraOpen"
            :site-name="form.namaSite || workOrder?.customer?.nama_pelanggan || ''"
            :site-address="form.alamatSite || workOrder?.customer?.alamat || ''"
            :item-label="cameraTitle"
            :officers="form.supervisiNama || ''"
            :reference-code="workOrder?.wo_number || ''"
            @close="cameraOpen = false"
            @captured="handleCameraCaptured"
        />
    </Teleport>
</template>
