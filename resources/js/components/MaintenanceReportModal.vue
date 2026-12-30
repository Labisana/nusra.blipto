<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Camera,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Cpu,
    Download,
    FileText,
    MapPin,
    PenTool,
    Plus,
    Trash2,
    Upload,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ConotaCameraModal from '@/components/ConotaCameraModal.vue';
import SignaturePad from '@/components/SignaturePad.vue';
import {
    type ExistingDeviceRow,
    type MaintenancePhotoSlot,
    type NewWarehouseDeviceRow,
    generateMaintenanceWordBlob,
} from '@/lib/maintenanceWordDoc';
import { triggerDownloadBlob } from '@/lib/preventiveWordDoc';

export type CustomerSyncOption = {
    id: number;
    nama_pelanggan: string;
    cid: string | null;
    sid: string | null;
    alamat: string | null;
    koordinat: string | null;
    pic: string | null;
    kontak: string | null;
    produk: string | null;
    bandwidth_main: string | null;
    service: string | null;
    existing_devices?: Array<{ name: string; sn_mac: string }>;
};

export type WarehouseItemOption = {
    id: number;
    sku: string;
    name: string;
    type: 'serial' | 'non_serial';
    unit: string;
    remaining: number;
    available_serials: string[];
};

export type MaintenanceTicketModalProp = {
    local_id: number | null;
    portego_ticket_id: string;
    ticket_number: string;
    subject: string;
    description: string;
    customer_name: string;
    customer_phone: string | null;
    sid: string | null;
    service_type: string | null;
    type_name: string;
    assignee_name: string | null;
    created_at: string | null;
    local_scheduled_date: string | null;
    started_at: string | null;
    started_at_iso?: string | null;
    matched_customer?: CustomerSyncOption | null;
    assigned_technician: { id: number; name: string; email: string } | null;
    team_technicians: { id: number; name: string; email: string }[];
    local_result_summary: string | null;
};

type ExistingDeviceRowState = ExistingDeviceRow & {
    preset_key: string;
};

type NewDeviceRowState = {
    item_id: number | '' | 'manual';
    perangkat: string;
    snBaru: string;
    qty: number;
    unit: string;
    keterangan: string;
};

type PhotoSlotState = MaintenancePhotoSlot & {
    preview: string | null;
};

const props = defineProps<{
    open: boolean;
    ticket: MaintenanceTicketModalProp | null;
    customerOptions?: CustomerSyncOption[];
    warehouseItems?: WarehouseItemOption[];
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const STEPS = ['info', 'keluhan', 'rfo', 'foto', 'word', 'ttd'] as const;
type StepKey = (typeof STEPS)[number];

const activeStep = ref<StepKey>('info');
const submitting = ref(false);
const generatingWord = ref(false);
const errorMessage = ref('');
const locatingGps = ref(false);
const selectedCustomerId = ref<string>('');

const currentStepIndex = computed(() => STEPS.indexOf(activeStep.value));
const canGoPrev = computed(() => currentStepIndex.value > 0);
const canGoNext = computed(() => currentStepIndex.value < STEPS.length - 1);

function prevStep() {
    if (canGoPrev.value) {
        activeStep.value = STEPS[currentStepIndex.value - 1];
    }
}

function nextStep() {
    if (canGoNext.value) {
        activeStep.value = STEPS[currentStepIndex.value + 1];
    }
}

const form = reactive({
    noTiket: '',
    namaPelanggan: '',
    tanggal: '',
    jamLaporanMasuk: '',
    jamTibaSelesai: '',
    layanan: '',
    teknisiPicTim: '',
    bandwidth: '',
    picPelangganTelp: '',
    alamat: '',
    koordinat: '',
    caseKlasifikasi: '',
    subKlasifikasi: '',
    keluhanPelanggan: '',
    kondisiAwal: '',
    tindakanDilakukan: '',
    akarMasalahRfo: '',
    pencegahanBerikutnya: '',
    status: 'Done' as 'Done' | 'Pending',
    alasanPending: '',
});

const existingDevices = ref<ExistingDeviceRowState[]>([]);
const newWarehouseDevices = ref<NewDeviceRowState[]>([]);
const photoSlots = ref<PhotoSlotState[]>([]);

const activeCustomerExistingDevices = computed(() => {
    if (selectedCustomerId.value) {
        const found = (props.customerOptions || []).find((c) => String(c.id) === selectedCustomerId.value);
        if (found?.existing_devices?.length) {
            return found.existing_devices;
        }
    }
    return props.ticket?.matched_customer?.existing_devices ?? [];
});

const teknisiSignature = ref<string | null>(null);
const teknisiSignerName = ref('');
const pelangganSignature = ref<string | null>(null);
const pelangganSignerName = ref('');

// Conota Camera State
const showCameraModal = ref(false);
const activeCameraSlotIndex = ref<number | null>(null);

const officersText = computed(() => {
    if (!props.ticket) return '';
    const names: string[] = [];
    if (props.ticket.assigned_technician?.name) {
        names.push(props.ticket.assigned_technician.name);
    }
    for (const m of props.ticket.team_technicians || []) {
        if (m.name && !names.includes(m.name)) names.push(m.name);
    }
    if (names.length === 0 && props.ticket.assignee_name) {
        names.push(props.ticket.assignee_name);
    }
    return names.join(', ');
});

const totalPhotoCount = computed(() => photoSlots.value.filter((s) => Boolean(s.file)).length);

function revokePhotoPreviews() {
    for (const s of photoSlots.value) {
        if (s.preview) URL.revokeObjectURL(s.preview);
    }
}

function formatTimeOnly(val: string | null | undefined): string {
    if (!val) return '';
    const d = new Date(val);
    if (Number.isNaN(d.getTime())) return '';
    return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
}

function computeAutoWorkTime(): string {
    const startSource = props.ticket?.started_at_iso || props.ticket?.started_at || null;
    const startTime = formatTimeOnly(startSource);
    const nowTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    return startTime ? `${startTime} – ${nowTime}` : nowTime;
}

function applyCustomerSync(cust: CustomerSyncOption | null) {
    if (!cust) return;
    form.namaPelanggan = cust.nama_pelanggan || form.namaPelanggan;
    if (cust.alamat) form.alamat = cust.alamat;
    if (cust.koordinat) form.koordinat = cust.koordinat;
    if (cust.bandwidth_main) form.bandwidth = cust.bandwidth_main;
    if (cust.produk || cust.service) {
        form.layanan = cust.produk || cust.service || form.layanan;
    }
    const picParts = [cust.pic, cust.kontak].filter(Boolean);
    if (picParts.length > 0) {
        form.picPelangganTelp = picParts.join(' / ');
    }
}

function onSelectCustomerOption() {
    if (!selectedCustomerId.value) return;
    const found = (props.customerOptions || []).find((c) => String(c.id) === selectedCustomerId.value) || null;
    applyCustomerSync(found);
}

function resetState() {
    revokePhotoPreviews();
    const t = props.ticket;
    const matched = t?.matched_customer ?? null;

    form.noTiket = t?.ticket_number || '';
    form.namaPelanggan = matched?.nama_pelanggan || t?.customer_name || '';
    form.tanggal = t?.local_scheduled_date || new Date().toISOString().slice(0, 10);
    form.jamLaporanMasuk = formatTimeOnly(t?.created_at ?? null);
    form.jamTibaSelesai = computeAutoWorkTime();
    form.layanan = matched?.produk || t?.service_type || matched?.service || '';
    form.teknisiPicTim = officersText.value;
    form.bandwidth = matched?.bandwidth_main || '';
    const matchedPic = [matched?.pic, matched?.kontak].filter(Boolean).join(' / ');
    form.picPelangganTelp = matchedPic || t?.customer_phone || '';
    form.alamat = matched?.alamat || '';
    form.koordinat = matched?.koordinat || '';
    selectedCustomerId.value = matched ? String(matched.id) : '';
    form.caseKlasifikasi = t?.type_name || '';
    form.subKlasifikasi = t?.subject || '';
    form.keluhanPelanggan = t?.description || '';
    form.kondisiAwal = '';
    form.tindakanDilakukan = t?.local_result_summary || '';
    form.akarMasalahRfo = '';
    form.pencegahanBerikutnya = '';
    form.status = 'Done';
    form.alasanPending = '';

    existingDevices.value = [
        { preset_key: '', perangkat: '', snLama: '', statusLama: '' },
    ];
    newWarehouseDevices.value = [
        { item_id: '', perangkat: '', snBaru: '', qty: 1, unit: 'pcs', keterangan: '' },
    ];

    photoSlots.value = [
        { key: 'sebelum', label: 'Kondisi sebelum perbaikan', file: null, preview: null },
        { key: 'bermasalah', label: 'Perangkat / kabel bermasalah', file: null, preview: null },
        { key: 'proses', label: 'Proses perbaikan', file: null, preview: null },
        { key: 'sesudah', label: 'Kondisi sesudah perbaikan', file: null, preview: null },
        { key: 'speedtest', label: 'Hasil speedtest / ping', file: null, preview: null },
        { key: 'bebas_1', label: 'Dokumentasi bebas', file: null, preview: null },
        { key: 'bebas_2', label: 'Dokumentasi bebas', file: null, preview: null },
        { key: 'bebas_3', label: 'Dokumentasi bebas', file: null, preview: null },
    ];

    teknisiSignature.value = null;
    teknisiSignerName.value = officersText.value;
    pelangganSignature.value = null;
    pelangganSignerName.value = '';
    activeStep.value = 'info';
    errorMessage.value = '';
}

watch(
    () => [props.open, props.ticket?.local_id],
    ([isOpen]) => {
        if (isOpen && props.ticket) {
            resetState();
        }
    },
    { immediate: true },
);

function detectGps() {
    if (!navigator.geolocation) {
        errorMessage.value = 'Browser tidak mendukung GPS.';
        return;
    }
    locatingGps.value = true;
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            form.koordinat = `${pos.coords.latitude.toFixed(6)}, ${pos.coords.longitude.toFixed(6)}`;
            locatingGps.value = false;
        },
        () => {
            locatingGps.value = false;
            errorMessage.value = 'Gagal mengambil koordinat GPS. Anda bisa mengisinya secara manual.';
        },
        { enableHighAccuracy: true, timeout: 10000 },
    );
}

function addExistingDeviceRow() {
    existingDevices.value.push({ preset_key: '', perangkat: '', snLama: '', statusLama: '' });
}

function removeExistingDeviceRow(idx: number) {
    if (existingDevices.value.length <= 1) {
        existingDevices.value[0] = { preset_key: '', perangkat: '', snLama: '', statusLama: '' };
        return;
    }
    existingDevices.value.splice(idx, 1);
}

function onSelectExistingPreset(row: ExistingDeviceRowState) {
    if (!row.preset_key || row.preset_key === 'manual') {
        if (row.preset_key === '') {
            row.perangkat = '';
            row.snLama = '';
        }
        return;
    }
    const idx = Number(row.preset_key);
    const preset = activeCustomerExistingDevices.value[idx];
    if (preset) {
        row.perangkat = preset.name;
        row.snLama = preset.sn_mac;
    }
}

function addNewDeviceRow() {
    newWarehouseDevices.value.push({ item_id: '', perangkat: '', snBaru: '', qty: 1, unit: 'pcs', keterangan: '' });
}

function removeNewDeviceRow(idx: number) {
    if (newWarehouseDevices.value.length <= 1) {
        newWarehouseDevices.value[0] = { item_id: '', perangkat: '', snBaru: '', qty: 1, unit: 'pcs', keterangan: '' };
        return;
    }
    newWarehouseDevices.value.splice(idx, 1);
}

function findWarehouseItem(itemId: number | '' | 'manual'): WarehouseItemOption | null {
    if (!itemId || itemId === 'manual') return null;
    return (props.warehouseItems || []).find((i) => i.id === Number(itemId)) || null;
}

function onSelectWarehouseItem(row: NewDeviceRowState) {
    const found = findWarehouseItem(row.item_id);
    if (found) {
        row.perangkat = found.name;
        row.unit = found.unit || 'pcs';
        row.qty = 1;
        if (found.type === 'serial' && found.available_serials.length > 0 && !found.available_serials.includes(row.snBaru)) {
            row.snBaru = '';
        }
    } else if (row.item_id === '') {
        row.perangkat = '';
    }
}

function formatNewDeviceForExport(r: NewDeviceRowState): NewWarehouseDeviceRow {
    const found = findWarehouseItem(r.item_id);
    const snBaruQty = found && found.type === 'non_serial'
        ? `${r.qty} ${r.unit}`
        : r.snBaru || (r.qty > 1 ? `${r.qty} ${r.unit}` : '');
    return {
        perangkat: r.perangkat,
        snBaruQty,
        keterangan: r.keterangan,
    };
}

function setSlotFile(idx: number, file: File) {
    const slot = photoSlots.value[idx];
    if (!slot) return;
    if (slot.preview) URL.revokeObjectURL(slot.preview);
    slot.file = file;
    slot.preview = URL.createObjectURL(file);
}

function clearSlotFile(idx: number) {
    const slot = photoSlots.value[idx];
    if (!slot) return;
    if (slot.preview) URL.revokeObjectURL(slot.preview);
    slot.file = null;
    slot.preview = null;
}

function onFileInputChange(idx: number, e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file) {
        setSlotFile(idx, file);
    }
    input.value = '';
}

function openConotaCamera(idx: number) {
    activeCameraSlotIndex.value = idx;
    showCameraModal.value = true;
}

function handleCameraCapture(file: File) {
    if (activeCameraSlotIndex.value !== null) {
        setSlotFile(activeCameraSlotIndex.value, file);
    }
    showCameraModal.value = false;
    activeCameraSlotIndex.value = null;
}

const activeCameraLabel = computed(() => {
    if (activeCameraSlotIndex.value === null) return '';
    return photoSlots.value[activeCameraSlotIndex.value]?.label || 'Dokumentasi Maintenance';
});

async function downloadWordDocument() {
    generatingWord.value = true;
    errorMessage.value = '';
    form.jamTibaSelesai = computeAutoWorkTime();
    try {
        const blob = await generateMaintenanceWordBlob({
            ...form,
            perangkatEksisting: existingDevices.value
                .filter((r) => r.perangkat.trim() || r.snLama.trim() || r.statusLama.trim())
                .map((r) => ({
                    perangkat: r.perangkat,
                    snLama: r.snLama,
                    statusLama: r.statusLama,
                })),
            perangkatBaru: newWarehouseDevices.value
                .filter((r) => r.perangkat.trim() || r.snBaru.trim() || r.keterangan.trim())
                .map(formatNewDeviceForExport),
            teknisiSignerName: teknisiSignerName.value || form.teknisiPicTim,
            teknisiSignatureDataUrl: teknisiSignature.value,
            pelangganSignerName: pelangganSignerName.value,
            pelangganSignatureDataUrl: pelangganSignature.value,
            photos: photoSlots.value.map((s) => ({
                key: s.key,
                label: s.label,
                file: s.file,
            })),
        });

        const safeTicket = (form.noTiket || 'Maintenance').replace(/[^a-zA-Z0-9_-]+/g, '_');
        const safeCust = (form.namaPelanggan || 'Pelanggan').replace(/[^a-zA-Z0-9_-]+/g, '_').slice(0, 30);
        triggerDownloadBlob(blob, `Form_Maintenance_${safeTicket}_${safeCust}.docx`);
    } catch (err) {
        console.error(err);
        errorMessage.value = 'Gagal membuat file Word Form Maintenance.';
    } finally {
        generatingWord.value = false;
    }
}

async function submitReport() {
    if (!props.ticket?.local_id) return;

    if (!form.tindakanDilakukan.trim()) {
        errorMessage.value = 'Kolom "Tindakan yang dilakukan" pada bagian D wajib diisi.';
        activeStep.value = 'rfo';
        return;
    }

    if (!form.akarMasalahRfo.trim()) {
        errorMessage.value = 'Kolom "Akar masalah (RFO)" pada bagian D wajib diisi.';
        activeStep.value = 'rfo';
        return;
    }

    if (form.status === 'Pending' && !form.alasanPending.trim()) {
        errorMessage.value = 'Harap isi "Alasan pending" jika status Pending.';
        activeStep.value = 'rfo';
        return;
    }

    submitting.value = true;
    errorMessage.value = '';
    form.jamTibaSelesai = computeAutoWorkTime();

    const summaryLines = [
        `[${form.status}] ${form.tindakanDilakukan.trim()}`,
        `RFO: ${form.akarMasalahRfo.trim()}`,
    ];
    if (form.pencegahanBerikutnya.trim()) {
        summaryLines.push(`Pencegahan: ${form.pencegahanBerikutnya.trim()}`);
    }
    if (form.status === 'Pending' && form.alasanPending.trim()) {
        summaryLines.push(`Alasan Pending: ${form.alasanPending.trim()}`);
    }

    const reportPayload = {
        tiket_pelanggan: {
            no_tiket: form.noTiket,
            nama_pelanggan: form.namaPelanggan,
            tanggal: form.tanggal,
            jam_laporan_masuk: form.jamLaporanMasuk,
            jam_tiba_selesai: form.jamTibaSelesai,
            layanan: form.layanan,
            teknisi_pic_tim: form.teknisiPicTim,
            bandwidth: form.bandwidth,
            pic_pelanggan_telp: form.picPelangganTelp,
            alamat: form.alamat,
            koordinat: form.koordinat,
        },
        keluhan_klasifikasi: {
            case_klasifikasi: form.caseKlasifikasi,
            sub_klasifikasi: form.subKlasifikasi,
            keluhan_pelanggan: form.keluhanPelanggan,
            kondisi_awal: form.kondisiAwal,
        },
        perangkat_eksisting: existingDevices.value
            .filter((r) => r.perangkat.trim() || r.snLama.trim() || r.statusLama.trim())
            .map((r) => ({
                perangkat: r.perangkat,
                sn_lama: r.snLama,
                status_lama: r.statusLama,
            })),
        perangkat_baru_gudang: newWarehouseDevices.value
            .filter((r) => r.perangkat.trim() || r.snBaru.trim() || r.keterangan.trim())
            .map((r) => ({
                item_id: typeof r.item_id === 'number' ? r.item_id : null,
                perangkat: r.perangkat,
                qty: r.qty,
                unit: r.unit,
                sn_baru: r.snBaru,
                keterangan: r.keterangan,
            })),
        tindakan_rfo: {
            tindakan_dilakukan: form.tindakanDilakukan,
            akar_masalah_rfo: form.akarMasalahRfo,
            pencegahan_berikutnya: form.pencegahanBerikutnya,
            status: form.status,
            alasan_pending: form.alasanPending,
        },
        penandatangan: {
            teknisi: teknisiSignerName.value || form.teknisiPicTim,
            pelanggan: pelangganSignerName.value,
        },
        photo_count: totalPhotoCount.value,
    };

    const resolvedCustomerId = selectedCustomerId.value
        ? Number(selectedCustomerId.value)
        : (props.ticket.matched_customer?.id ?? null);

    let docxFile: File | null = null;
    try {
        const blob = await generateMaintenanceWordBlob(buildWordPayload());
        const safeName = (form.namaPelanggan || 'Pelanggan').replace(/[^a-zA-Z0-9_-]+/g, '_');
        docxFile = new File([blob], `Dokumentasi_Maintenance_${safeName}_${form.tanggal || 'report'}.docx`, {
            type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        });
    } catch {
        docxFile = null;
    }

    router.post(
        `/work-orders/maintenance/${props.ticket.local_id}/complete`,
        {
            result_summary: summaryLines.join(' | '),
            report_data: JSON.stringify(reportPayload),
            customer_id: resolvedCustomerId,
            docx_file: docxFile,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                submitting.value = false;
                emit('close');
            },
            onError: (errors) => {
                submitting.value = false;
                errorMessage.value =
                    (Object.values(errors)[0] as string) || 'Gagal menyimpan laporan maintenance.';
            },
        },
    );
}
</script>

<template>
    <div
        v-if="open && ticket"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-3 backdrop-blur-xs sm:p-4"
    >
        <div class="flex max-h-[94vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
            <!-- Header -->
            <div class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                <div>
                    <h3 class="text-sm font-extrabold text-foreground sm:text-base">
                        Form Maintenance — {{ ticket.ticket_number }}
                    </h3>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        {{ ticket.customer_name }}
                        <template v-if="ticket.sid"> · SID: {{ ticket.sid }}</template>
                        · Perbaikan gangguan &amp; laporan RFO
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                    @click="emit('close')"
                >
                    <X class="size-4" />
                </button>
            </div>

            <!-- Step Tabs -->
            <div class="flex flex-wrap items-center gap-1.5 border-b border-border bg-muted/30 px-5 py-2.5">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeStep === 'info'
                            ? 'bg-[#fb4f00] text-white shadow-xs'
                            : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                    "
                    @click="activeStep = 'info'"
                >
                    <ClipboardList class="size-3.5" />
                    <span>A. Tiket &amp; Pelanggan</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeStep === 'keluhan'
                            ? 'bg-[#fb4f00] text-white shadow-xs'
                            : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                    "
                    @click="activeStep = 'keluhan'"
                >
                    <Cpu class="size-3.5" />
                    <span>B &amp; C. Keluhan &amp; Perangkat</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeStep === 'rfo'
                            ? 'bg-[#fb4f00] text-white shadow-xs'
                            : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                    "
                    @click="activeStep = 'rfo'"
                >
                    <Wrench class="size-3.5" />
                    <span>D. Tindakan &amp; RFO</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeStep === 'foto'
                            ? 'bg-[#fb4f00] text-white shadow-xs'
                            : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                    "
                    @click="activeStep = 'foto'"
                >
                    <Camera class="size-3.5" />
                    <span>Lampiran Foto ({{ totalPhotoCount }}/8)</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeStep === 'word'
                            ? 'bg-sky-600 text-white shadow-xs'
                            : 'border border-sky-500/30 bg-sky-500/10 text-sky-700 hover:bg-sky-500/20 dark:text-sky-300'
                    "
                    @click="activeStep = 'word'"
                >
                    <FileText class="size-3.5" />
                    <span>Preview Dokumen</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition-all"
                    :class="
                        activeStep === 'ttd'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300'
                    "
                    @click="activeStep = 'ttd'"
                >
                    <PenTool class="size-3.5" />
                    <span>Tanda Tangan</span>
                </button>
            </div>

            <!-- Error Banner -->
            <div
                v-if="errorMessage"
                class="mx-5 mt-3 rounded-xl border border-destructive/30 bg-destructive/10 px-3.5 py-2 text-xs font-medium text-destructive"
            >
                {{ errorMessage }}
            </div>

            <!-- Body -->
            <div class="flex-1 overflow-y-auto p-5">
                <!-- STEP 1: A. TIKET & PELANGGAN -->
                <div v-if="activeStep === 'info'" class="space-y-4">
                    <div class="rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-extrabold tracking-wide text-white">
                        A. TIKET &amp; PELANGGAN
                    </div>
                    <!-- Sinkron Data Pelanggan -->
                    <div
                        v-if="(customerOptions?.length ?? 0) > 0"
                        class="flex flex-col gap-2 rounded-xl border border-sky-500/25 bg-sky-500/5 p-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="text-[11px]">
                            <p class="font-bold text-foreground">Sinkron Data Pelanggan</p>
                            <p class="text-muted-foreground">
                                {{
                                    selectedCustomerId
                                        ? 'Nama, alamat, bandwidth, dan kontak sudah disinkronkan dari database pelanggan.'
                                        : 'Pilih pelanggan dari database untuk mengisi alamat & profil otomatis.'
                                }}
                            </p>
                        </div>
                        <select
                            v-model="selectedCustomerId"
                            class="w-full rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-medium outline-hidden focus:border-[#fb4f00] sm:w-72"
                            @change="onSelectCustomerOption"
                        >
                            <option value="">-- Pilih Data Pelanggan --</option>
                            <option v-for="c in customerOptions" :key="c.id" :value="String(c.id)">
                                {{ c.nama_pelanggan }}{{ c.cid ? ` (${c.cid})` : '' }}
                            </option>
                        </select>
                    </div>
                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">No Tiket</label>
                            <input
                                v-model="form.noTiket"
                                type="text"
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 font-mono text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Nama Pelanggan</label>
                            <input
                                v-model="form.namaPelanggan"
                                type="text"
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Tanggal (tanggal kerja sebenarnya)</label>
                            <input
                                v-model="form.tanggal"
                                type="date"
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Jam laporan masuk</label>
                            <input
                                v-model="form.jamLaporanMasuk"
                                type="text"
                                placeholder="Contoh: 09:30 WITA"
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <div class="mb-1 flex items-center justify-between">
                                <label class="block text-xs font-semibold text-foreground">Jam tiba – selesai</label>
                                <span class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400">
                                    Otomatis
                                </span>
                            </div>
                            <input
                                :value="form.jamTibaSelesai"
                                type="text"
                                readonly
                                class="w-full cursor-not-allowed rounded-xl border border-border bg-muted/50 px-3 py-2 font-mono text-xs font-semibold text-foreground outline-hidden"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Layanan</label>
                            <input
                                v-model="form.layanan"
                                type="text"
                                placeholder="Internet Dedicated / Broadband / Metro..."
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Teknisi / PIC tim</label>
                            <input
                                v-model="form.teknisiPicTim"
                                type="text"
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Bandwidth</label>
                            <input
                                v-model="form.bandwidth"
                                type="text"
                                placeholder="Contoh: 100 Mbps"
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">PIC Pelanggan / No. telp</label>
                            <input
                                v-model="form.picPelangganTelp"
                                type="text"
                                placeholder="Nama PIC / 08xxxxxxxx"
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Koordinat</label>
                            <div class="flex gap-2">
                                <input
                                    v-model="form.koordinat"
                                    type="text"
                                    placeholder="-8.583069, 116.116542"
                                    class="flex-1 rounded-xl border border-border bg-background px-3 py-2 font-mono text-xs outline-hidden focus:border-[#fb4f00]"
                                />
                                <button
                                    type="button"
                                    :disabled="locatingGps"
                                    class="inline-flex items-center gap-1 rounded-xl border border-border bg-background px-3 py-2 text-xs font-semibold text-foreground hover:border-[#fb4f00]/40 hover:text-[#fb4f00] disabled:opacity-50"
                                    @click="detectGps"
                                >
                                    <MapPin class="size-3.5" />
                                    <span>{{ locatingGps ? '...' : 'GPS' }}</span>
                                </button>
                            </div>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-semibold text-foreground">Alamat</label>
                            <input
                                v-model="form.alamat"
                                type="text"
                                placeholder="Alamat lengkap lokasi pelanggan..."
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                    </div>
                </div>

                <!-- STEP 2: B. KELUHAN & KLASIFIKASI + C. PENGGANTIAN PERANGKAT -->
                <div v-else-if="activeStep === 'keluhan'" class="space-y-5">
                    <div class="space-y-3.5">
                        <div class="rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-extrabold tracking-wide text-white">
                            B. KELUHAN &amp; KLASIFIKASI
                        </div>
                        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-foreground">Case klasifikasi</label>
                                <input
                                    v-model="form.caseKlasifikasi"
                                    type="text"
                                    placeholder="Trouble Ticket / Request / Gangguan FO..."
                                    class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-foreground">Sub klasifikasi</label>
                                <input
                                    v-model="form.subKlasifikasi"
                                    type="text"
                                    placeholder="AP Down / Link Putus / Redaman Tinggi..."
                                    class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                                />
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Keluhan pelanggan</label>
                            <textarea
                                v-model="form.keluhanPelanggan"
                                rows="3"
                                placeholder="Deskripsikan keluhan pelanggan..."
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            ></textarea>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-foreground">Kondisi awal perangkat &amp; kabel (bila ada)</label>
                            <textarea
                                v-model="form.kondisiAwal"
                                rows="3"
                                placeholder="Tuliskan kondisi fisik perangkat, indikator LED, redaman awal, kondisi kabel..."
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            ></textarea>
                        </div>
                    </div>

                    <!-- C.1 TABEL PERANGKAT EKSISTING YANG AKAN DIGANTI -->
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-extrabold tracking-wide text-white">
                            <span>C.1 PERANGKAT EKSISTING YANG AKAN DIGANTI</span>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg bg-white/20 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-white/30"
                                @click="addExistingDeviceRow"
                            >
                                <Plus class="size-3.5" />
                                <span>Tambah Baris</span>
                            </button>
                        </div>
                        <div class="overflow-x-auto rounded-xl border border-border">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-muted/60 text-[11px] font-bold text-muted-foreground">
                                    <tr>
                                        <th class="w-10 px-2.5 py-2 text-center">No</th>
                                        <th class="min-w-[200px] px-2.5 py-2">Perangkat Eksisting</th>
                                        <th class="min-w-[150px] px-2.5 py-2">SN / MAC Lama</th>
                                        <th class="min-w-[170px] px-2.5 py-2">Status Perangkat Lama</th>
                                        <th class="w-10 px-2 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border/60">
                                    <tr v-for="(row, idx) in existingDevices" :key="'ex-' + idx">
                                        <td class="px-2.5 py-2 text-center font-mono text-muted-foreground">{{ idx + 1 }}</td>
                                        <td class="space-y-1.5 px-2 py-1.5 align-top">
                                            <select
                                                v-if="activeCustomerExistingDevices.length > 0"
                                                v-model="row.preset_key"
                                                class="w-full rounded-lg border border-border bg-background px-2 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                                                @change="onSelectExistingPreset(row)"
                                            >
                                                <option value="">-- Pilih Perangkat Terpasang --</option>
                                                <option
                                                    v-for="(dev, dIdx) in activeCustomerExistingDevices"
                                                    :key="dIdx"
                                                    :value="String(dIdx)"
                                                >
                                                    {{ dev.name }}{{ dev.sn_mac ? ` (${dev.sn_mac})` : '' }}
                                                </option>
                                                <option value="manual">Lainnya (Ketik Manual)</option>
                                            </select>
                                            <input
                                                v-if="activeCustomerExistingDevices.length === 0 || row.preset_key === 'manual' || row.preset_key === ''"
                                                v-model="row.perangkat"
                                                type="text"
                                                placeholder="ONT / Router / AP / Kabel eksisting..."
                                                class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                                            />
                                        </td>
                                        <td class="px-2 py-1.5 align-top">
                                            <input
                                                v-model="row.snLama"
                                                type="text"
                                                placeholder="SN / MAC lama"
                                                class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 font-mono text-xs outline-hidden focus:border-[#fb4f00]"
                                            />
                                        </td>
                                        <td class="px-2 py-1.5 align-top">
                                            <input
                                                v-model="row.statusLama"
                                                type="text"
                                                placeholder="Rusak / Dibawa ke gudang / Retur..."
                                                class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                                            />
                                        </td>
                                        <td class="px-2 py-1.5 text-center align-top">
                                            <button
                                                type="button"
                                                class="rounded-lg p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                title="Hapus baris"
                                                @click="removeExistingDeviceRow(idx)"
                                            >
                                                <Trash2 class="size-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- C.2 TABEL PERANGKAT / MATERIAL BARU (SINKRON DATA GUDANG) -->
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between rounded-xl bg-sky-600 px-3.5 py-2 text-xs font-extrabold tracking-wide text-white">
                            <span>C.2 PERANGKAT / MATERIAL BARU (SINKRON DATA GUDANG)</span>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg bg-white/20 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-white/30"
                                @click="addNewDeviceRow"
                            >
                                <Plus class="size-3.5" />
                                <span>Tambah Baris</span>
                            </button>
                        </div>
                        <div class="overflow-x-auto rounded-xl border border-border">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-muted/60 text-[11px] font-bold text-muted-foreground">
                                    <tr>
                                        <th class="w-10 px-2.5 py-2 text-center">No</th>
                                        <th class="min-w-[210px] px-2.5 py-2">Perangkat / Material Baru (Gudang)</th>
                                        <th class="min-w-[170px] px-2.5 py-2">SN / MAC Baru / Qty</th>
                                        <th class="min-w-[150px] px-2.5 py-2">Keterangan</th>
                                        <th class="w-10 px-2 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border/60">
                                    <tr v-for="(row, idx) in newWarehouseDevices" :key="'new-' + idx">
                                        <td class="px-2.5 py-2 text-center font-mono text-muted-foreground">{{ idx + 1 }}</td>
                                        <td class="space-y-1.5 px-2 py-1.5 align-top">
                                            <select
                                                v-model="row.item_id"
                                                class="w-full rounded-lg border border-border bg-background px-2 py-1.5 text-xs outline-hidden focus:border-sky-600"
                                                @change="onSelectWarehouseItem(row)"
                                            >
                                                <option value="">-- Pilih dari Gudang --</option>
                                                <option
                                                    v-for="item in warehouseItems || []"
                                                    :key="item.id"
                                                    :value="item.id"
                                                >
                                                    {{ item.name }} ({{ item.sku }} · Stok: {{ item.remaining }} {{ item.unit }})
                                                </option>
                                                <option value="manual">Lainnya (Ketik Manual)</option>
                                            </select>
                                            <input
                                                v-if="row.item_id === 'manual' || (row.item_id === '' && row.perangkat)"
                                                v-model="row.perangkat"
                                                type="text"
                                                placeholder="Nama perangkat / material baru..."
                                                class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-sky-600"
                                            />
                                        </td>
                                        <td class="space-y-1.5 px-2 py-1.5 align-top">
                                            <template v-if="findWarehouseItem(row.item_id)?.type === 'serial'">
                                                <select
                                                    v-model="row.snBaru"
                                                    class="w-full rounded-lg border border-border bg-background px-2 py-1.5 font-mono text-xs outline-hidden focus:border-sky-600"
                                                >
                                                    <option value="">-- Pilih SN Gudang --</option>
                                                    <option
                                                        v-for="sn in findWarehouseItem(row.item_id)?.available_serials || []"
                                                        :key="sn"
                                                        :value="sn"
                                                    >
                                                        {{ sn }}
                                                    </option>
                                                </select>
                                                <input
                                                    v-model="row.snBaru"
                                                    type="text"
                                                    placeholder="Atau ketik SN/MAC baru..."
                                                    class="w-full rounded-lg border border-border bg-background px-2.5 py-1 font-mono text-[11px] outline-hidden focus:border-sky-600"
                                                />
                                            </template>
                                            <template v-else-if="findWarehouseItem(row.item_id)?.type === 'non_serial'">
                                                <div class="flex items-center gap-1.5">
                                                    <input
                                                        v-model.number="row.qty"
                                                        type="number"
                                                        min="1"
                                                        class="w-20 rounded-lg border border-border bg-background px-2 py-1.5 text-xs font-semibold outline-hidden focus:border-sky-600"
                                                    />
                                                    <span class="text-[11px] font-medium text-muted-foreground">{{ row.unit }}</span>
                                                </div>
                                            </template>
                                            <template v-else>
                                                <input
                                                    v-model="row.snBaru"
                                                    type="text"
                                                    placeholder="SN / MAC baru atau Qty"
                                                    class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 font-mono text-xs outline-hidden focus:border-sky-600"
                                                />
                                            </template>
                                        </td>
                                        <td class="px-2 py-1.5 align-top">
                                            <input
                                                v-model="row.keterangan"
                                                type="text"
                                                placeholder="Terpasang / Material tambahan..."
                                                class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-sky-600"
                                            />
                                        </td>
                                        <td class="px-2 py-1.5 text-center align-top">
                                            <button
                                                type="button"
                                                class="rounded-lg p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                title="Hapus baris"
                                                @click="removeNewDeviceRow(idx)"
                                            >
                                                <Trash2 class="size-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- STEP 3: D. TINDAKAN & RFO + TTD -->
                <div v-else-if="activeStep === 'rfo'" class="space-y-4">
                    <div class="rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-extrabold tracking-wide text-white">
                        D. TINDAKAN &amp; RFO
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-foreground">
                            Tindakan yang dilakukan <span class="text-destructive">*</span>
                        </label>
                        <textarea
                            v-model="form.tindakanDilakukan"
                            rows="3"
                            placeholder="Jelaskan langkah perbaikan yang telah dilakukan di lokasi..."
                            class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                        ></textarea>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-foreground">
                            Akar masalah (RFO) <span class="text-destructive">*</span>
                        </label>
                        <textarea
                            v-model="form.akarMasalahRfo"
                            rows="3"
                            placeholder="Tuliskan penyebab utama gangguan (Reason For Outage)..."
                            class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                        ></textarea>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-foreground">Pencegahan berikutnya (bila ada)</label>
                        <textarea
                            v-model="form.pencegahanBerikutnya"
                            rows="2"
                            placeholder="Rekomendasi tindakan pencegahan agar gangguan tidak berulang..."
                            class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                        ></textarea>
                    </div>

                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-foreground">Status</label>
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="flex-1 rounded-xl border px-3 py-2 text-xs font-bold transition-all"
                                    :class="
                                        form.status === 'Done'
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                    "
                                    @click="form.status = 'Done'"
                                >
                                    ✓ Done
                                </button>
                                <button
                                    type="button"
                                    class="flex-1 rounded-xl border px-3 py-2 text-xs font-bold transition-all"
                                    :class="
                                        form.status === 'Pending'
                                            ? 'border-amber-500 bg-amber-500 text-white'
                                            : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                    "
                                    @click="form.status = 'Pending'"
                                >
                                    ⏳ Pending
                                </button>
                            </div>
                        </div>
                        <div v-if="form.status === 'Pending'">
                            <label class="mb-1 block text-xs font-semibold text-foreground">
                                Alasan pending <span class="text-destructive">*</span>
                            </label>
                            <input
                                v-model="form.alasanPending"
                                type="text"
                                placeholder="Tuliskan alasan pending..."
                                class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                        </div>
                    </div>
                </div>

                <!-- STEP 4: LAMPIRAN FOTO (8 SLOTS) -->
                <div v-else-if="activeStep === 'foto'" class="space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-extrabold tracking-wide text-white">
                        <span>LAMPIRAN FOTO (Halaman 3 &amp; 4 Word · Tidak Masuk Database)</span>
                        <span class="rounded-full bg-white/20 px-2.5 py-0.5 text-[11px]">{{ totalPhotoCount }} / 8 Foto</span>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            v-for="(slot, idx) in photoSlots"
                            :key="slot.key"
                            class="space-y-2.5 rounded-2xl border border-border bg-background/60 p-3.5"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-foreground">{{ idx + 1 }}. {{ slot.label }}</span>
                                <button
                                    v-if="slot.file"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg px-2 py-0.5 text-[11px] font-semibold text-destructive hover:bg-destructive/10"
                                    @click="clearSlotFile(idx)"
                                >
                                    <Trash2 class="size-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>

                            <div
                                v-if="slot.preview"
                                class="overflow-hidden rounded-xl border border-border bg-muted/30"
                            >
                                <img :src="slot.preview" :alt="slot.label" class="h-40 w-full object-contain" />
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#fb4f00] px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-[#e24600]"
                                    @click="openConotaCamera(idx)"
                                >
                                    <Camera class="size-3.5" />
                                    <span>Kamera Conota</span>
                                </button>
                                <label
                                    class="inline-flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground hover:border-[#fb4f00]/40 hover:text-[#fb4f00]"
                                >
                                    <Upload class="size-3.5" />
                                    <span>Galeri / File</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="onFileInputChange(idx, $event)"
                                    />
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STEP 5: PREVIEW & DOWNLOAD WORD -->
                <div v-else-if="activeStep === 'word'" class="space-y-4">
                    <div class="rounded-2xl border border-sky-500/30 bg-sky-500/5 p-4 text-xs">
                        <p class="font-bold text-foreground">Dokumen Word — FORM MAINTENANCE (4 Halaman)</p>
                        <p class="mt-1 text-muted-foreground">
                            Dokumen akan dibangkitkan sesuai template resmi <strong>FORM MAINTENANCE (Perbaikan gangguan &amp; laporan RFO)</strong> lengkap dengan Bagian A–D, tanda tangan digital Teknisi &amp; Pelanggan, serta <strong>{{ totalPhotoCount }} foto lampiran</strong> (tanpa menyimpan foto ke database).
                        </p>
                        <div class="mt-3">
                            <button
                                type="button"
                                :disabled="generatingWord"
                                class="inline-flex items-center gap-2 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-700 disabled:opacity-60"
                                @click="downloadWordDocument"
                            >
                                <Download class="size-4" />
                                <span>{{ generatingWord ? 'Menyusun Dokumen Word...' : 'Download Form Maintenance (.docx)' }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
                        <div class="rounded-xl border border-border bg-background/60 p-3.5 space-y-1">
                            <p class="font-bold text-[#fb4f00]">A. Tiket &amp; Pelanggan</p>
                            <p><span class="text-muted-foreground">No Tiket:</span> <strong>{{ form.noTiket || '-' }}</strong></p>
                            <p><span class="text-muted-foreground">Pelanggan:</span> <strong>{{ form.namaPelanggan || '-' }}</strong></p>
                            <p><span class="text-muted-foreground">Tanggal:</span> {{ form.tanggal || '-' }} ({{ form.jamTibaSelesai || '-' }})</p>
                            <p><span class="text-muted-foreground">Teknisi:</span> {{ form.teknisiPicTim || '-' }}</p>
                        </div>
                        <div class="rounded-xl border border-border bg-background/60 p-3.5 space-y-1">
                            <p class="font-bold text-[#fb4f00]">D. Tindakan &amp; RFO</p>
                            <p><span class="text-muted-foreground">Status:</span> <strong>{{ form.status }}</strong></p>
                            <p class="line-clamp-2"><span class="text-muted-foreground">Tindakan:</span> {{ form.tindakanDilakukan || '-' }}</p>
                            <p class="line-clamp-2"><span class="text-muted-foreground">RFO:</span> {{ form.akarMasalahRfo || '-' }}</p>
                            <p><span class="text-muted-foreground">Lampiran Foto:</span> {{ totalPhotoCount }} / 8 slot terisi</p>
                        </div>
                    </div>
                </div>

                <!-- STEP TERAKHIR: TANDA TANGAN DIGITAL -->
                <div v-else-if="activeStep === 'ttd'" class="space-y-4">
                    <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs leading-relaxed text-foreground">
                        Perbaikan gangguan telah dilaksanakan sesuai prosedur. Hasil pengujian setelah perbaikan dan penyebab gangguan (RFO) telah disampaikan kepada pelanggan dan dinyatakan diterima oleh kedua belah pihak.
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-2 rounded-2xl border border-border bg-background/60 p-3.5">
                            <div class="flex items-center gap-1.5 text-xs font-bold text-foreground">
                                <PenTool class="size-3.5 text-[#fb4f00]" />
                                <span>Tanda Tangan Teknisi BLiP</span>
                            </div>
                            <input
                                v-model="teknisiSignerName"
                                type="text"
                                placeholder="Nama Teknisi BLiP"
                                class="w-full rounded-xl border border-border bg-background px-3 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                            <SignaturePad v-model="teknisiSignature" />
                        </div>
                        <div class="space-y-2 rounded-2xl border border-border bg-background/60 p-3.5">
                            <div class="flex items-center gap-1.5 text-xs font-bold text-foreground">
                                <PenTool class="size-3.5 text-emerald-600" />
                                <span>Tanda Tangan Pelanggan</span>
                            </div>
                            <input
                                v-model="pelangganSignerName"
                                type="text"
                                placeholder="Nama PIC / Pelanggan"
                                class="w-full rounded-xl border border-border bg-background px-3 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                            />
                            <SignaturePad v-model="pelangganSignature" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-muted/20 px-5 py-3.5">
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        :disabled="!canGoPrev"
                        class="inline-flex items-center gap-1 rounded-xl border border-border bg-card px-3 py-2 text-xs font-semibold text-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40"
                        @click="prevStep"
                    >
                        <ChevronLeft class="size-3.5" />
                        <span>Previous</span>
                    </button>
                    <button
                        type="button"
                        :disabled="!canGoNext"
                        class="inline-flex items-center gap-1 rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-[#e24600] disabled:cursor-not-allowed disabled:opacity-40"
                        @click="nextStep"
                    >
                        <span>Next</span>
                        <ChevronRight class="size-3.5" />
                    </button>
                    <span class="hidden text-[11px] text-muted-foreground md:inline">
                        Langkah {{ currentStepIndex + 1 }}/{{ STEPS.length }} · Foto: <strong class="text-foreground">{{ totalPhotoCount }}</strong>
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-border bg-card px-3.5 py-2 text-xs font-semibold text-foreground hover:bg-muted"
                        @click="emit('close')"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        :disabled="generatingWord"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3.5 py-2 text-xs font-bold text-sky-700 hover:bg-sky-500/20 disabled:opacity-60 dark:text-sky-300"
                        @click="downloadWordDocument"
                    >
                        <Download class="size-3.5" />
                        <span>{{ generatingWord ? 'Memproses...' : 'Download Word' }}</span>
                    </button>
                    <button
                        type="button"
                        :disabled="submitting"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-700 disabled:opacity-60"
                        @click="submitReport"
                    >
                        <CheckCircle2 class="size-3.5" />
                        <span>{{ submitting ? 'Menyimpan...' : 'Simpan & Tandai Selesai' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Conota Camera Modal -->
    <ConotaCameraModal
        :open="showCameraModal"
        :label="activeCameraLabel"
        :site-name="form.namaPelanggan"
        @close="showCameraModal = false"
        @capture="handleCameraCapture"
    />
</template>
