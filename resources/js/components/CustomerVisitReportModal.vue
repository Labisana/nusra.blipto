<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Camera,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Download,
    FileText,
    Globe,
    Paperclip,
    PenTool,
    Plus,
    Radio,
    Server,
    Trash2,
    Upload,
    Wifi,
    X,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ConotaCameraModal from '@/components/ConotaCameraModal.vue';
import SignaturePad from '@/components/SignaturePad.vue';
import {
    downloadCustomerVisitWordDoc,
    generateCustomerVisitWordBlob,
    type CustomerVisitDocMeta,
    type VisitDocSection,
    type VisitPhotoItem,
} from '@/lib/customerVisitWordDoc';

export type CustomerVisitScheduleProp = {
    id: number;
    reference_code: string;
    customer_id: number;
    customer_name: string;
    customer_cid: string | null;
    customer_type: string;
    customer_alamat: string;
    customer_kontak: string | null;
    customer_lastmile: string | null;
    customer_service?: string | null;
    customer_bts: string | null;
    cycle_label: string;
    scheduled_date: string | null;
    started_at: string | null;
    assigned_technician: { id: number; name: string; email: string } | null;
    team_technicians: { id: number; name: string; email: string }[];
    result_summary: string | null;
};

type PhotoSlot = {
    key: string;
    label: string;
    editable?: boolean;
    removable?: boolean;
    fullWidth?: boolean;
    file: File | null;
    preview: string | null;
};

const props = defineProps<{
    open: boolean;
    schedule: CustomerVisitScheduleProp | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

type VisitStep = 'internet' | 'cpe' | 'lastmile' | 'manage' | 'lampiran' | 'word' | 'ttd';

const activeTab = ref<VisitStep>('internet');
const submitting = ref(false);
const downloadingWord = ref(false);
const errorMessage = ref('');

// Metadata Berita Acara (Halaman 1)
const metaForm = reactive({
    picName: '',
    packageName: '',
    serviceType: 'MANAGE_ONLY' as 'MANAGE_ONLY' | 'MANAGE_SERVICE',
    lastmileType: 'FO' as 'FO' | 'WIRELESS' | 'BOTH' | '',
    hasManageService: false,
    resultSummary: '',
    notesInternet: '',
    notesCpe: '',
    notesLastmile: '',
    notesManage: '',
});

const isManageService = computed(() => metaForm.serviceType === 'MANAGE_SERVICE');

const visibleSteps = computed<VisitStep[]>(() =>
    isManageService.value
        ? ['internet', 'cpe', 'lastmile', 'manage', 'lampiran', 'word', 'ttd']
        : ['internet', 'cpe', 'lastmile', 'lampiran', 'word', 'ttd'],
);

const currentStepIndex = computed(() => {
    const idx = visibleSteps.value.indexOf(activeTab.value);
    return idx >= 0 ? idx : 0;
});
const canGoPrev = computed(() => currentStepIndex.value > 0);
const canGoNext = computed(() => currentStepIndex.value < visibleSteps.value.length - 1);

function prevStep() {
    if (canGoPrev.value) {
        activeTab.value = visibleSteps.value[currentStepIndex.value - 1];
    }
}

function nextStep() {
    if (canGoNext.value) {
        activeTab.value = visibleSteps.value[currentStepIndex.value + 1];
    }
}

// Bubuhan Tanda Tangan Tim Teknis & Pelanggan (hanya masuk ke dokumen Word .docx)
const technicianSignature = ref<string | null>(null);
const technicianSignerName = ref('');
const customerSignature = ref<string | null>(null);
const customerSignerName = ref('');

const internetSlots = ref<PhotoSlot[]>([]);
const cpeSlots = ref<PhotoSlot[]>([]);
const lastmileSlots = ref<PhotoSlot[]>([]);
const manageSlots = ref<PhotoSlot[]>([]);
const lampiranSlots = ref<PhotoSlot[]>([]);

function makeInitialInternetSlots(): PhotoSlot[] {
    return [
        { key: 'speedtest', label: 'Hasil Speedtest', fullWidth: true, file: null, preview: null },
        { key: 'ping_google', label: 'Hasil Ping Google', file: null, preview: null },
        { key: 'ping_detik', label: 'Hasil Ping Detik', file: null, preview: null },
        { key: 'ping_zoom', label: 'Hasil Ping Zoom', file: null, preview: null },
        { key: 'ping_other', label: 'Hasil Ping Amazon / Lainnya', editable: true, file: null, preview: null },
    ];
}

function makeInitialCpeSlots(): PhotoSlot[] {
    return [
        { key: 'ruang_server', label: 'Ruang Server', file: null, preview: null },
        { key: 'router', label: 'Perangkat Router', file: null, preview: null },
        { key: 'onu', label: 'Perangkat ONU', file: null, preview: null },
        { key: 'cpe_4', label: 'Perangkat Tambahan 1', editable: true, file: null, preview: null },
        { key: 'cpe_5', label: 'Perangkat Tambahan 2', editable: true, file: null, preview: null },
        { key: 'cpe_6', label: 'Perangkat Tambahan 3', editable: true, file: null, preview: null },
    ];
}

function makeInitialLastmileSlots(): PhotoSlot[] {
    return [
        { key: 'tower', label: 'Kondisi Tower', file: null, preview: null },
        { key: 'kabel_ustp', label: 'Kondisi Kabel U/STP', file: null, preview: null },
        { key: 'antenna_radio', label: 'Kondisi Antenna/Radio', file: null, preview: null },
        { key: 'kabel_fo', label: 'Kondisi Kabel FO', editable: true, file: null, preview: null },
        { key: 'odp', label: 'Kondisi ODP', editable: true, file: null, preview: null },
        { key: 'lastmile_other', label: 'Kondisi Lainnya', editable: true, file: null, preview: null },
    ];
}

function makeInitialManageSlots(): PhotoSlot[] {
    return [];
}

function makeInitialLampiranSlots(): PhotoSlot[] {
    return [
        { key: 'lamp_signal', label: 'Form Pengecekan Signal', editable: true, file: null, preview: null },
        { key: 'lamp_ba_ttd', label: 'BA Reguler Visit (TTD Pelanggan)', editable: true, file: null, preview: null },
    ];
}

function revokeSlots(slots: PhotoSlot[]) {
    for (const s of slots) {
        if (s.preview) URL.revokeObjectURL(s.preview);
    }
}

function resetModalState() {
    revokeSlots(internetSlots.value);
    revokeSlots(cpeSlots.value);
    revokeSlots(lastmileSlots.value);
    revokeSlots(manageSlots.value);
    revokeSlots(lampiranSlots.value);

    internetSlots.value = makeInitialInternetSlots();
    cpeSlots.value = makeInitialCpeSlots();
    lastmileSlots.value = makeInitialLastmileSlots();
    manageSlots.value = makeInitialManageSlots();
    lampiranSlots.value = makeInitialLampiranSlots();

    const s = props.schedule;
    const rawService = (s?.customer_service || '').toUpperCase();
    const isManageService = rawService.includes('MANAGE SERVICE') && !rawService.includes('NON MANAGE');
    const rawLastmile = (s?.customer_lastmile || '').toUpperCase();

    metaForm.picName = '';
    metaForm.packageName = s?.customer_type || '';
    metaForm.serviceType = isManageService ? 'MANAGE_SERVICE' : 'MANAGE_ONLY';
    metaForm.hasManageService = isManageService;
    metaForm.lastmileType = rawLastmile.includes('WIRELESS')
        ? 'WIRELESS'
        : rawLastmile.includes('FO') || rawLastmile.includes('FIBER')
            ? 'FO'
            : 'FO';
    metaForm.resultSummary = s?.result_summary || '';
    metaForm.notesInternet = '';
    metaForm.notesCpe = '';
    metaForm.notesLastmile = '';
    metaForm.notesManage = '';

    technicianSignature.value = null;
    technicianSignerName.value = officersDisplay.value !== '-' ? officersDisplay.value : '';
    customerSignature.value = null;
    customerSignerName.value = '';

    activeTab.value = 'internet';
    errorMessage.value = '';
}

watch(
    () => [props.open, props.schedule?.id],
    ([isOpen]) => {
        if (isOpen) {
            resetModalState();
        }
    },
    { immediate: true },
);

watch(
    () => metaForm.serviceType,
    (val) => {
        if (val === 'MANAGE_SERVICE') {
            metaForm.hasManageService = true;
        } else {
            metaForm.hasManageService = false;
            if (activeTab.value === 'manage') {
                activeTab.value = 'internet';
            }
        }
    },
);

// Conota Camera Integration
const showConotaCamera = ref(false);
const cameraTargetSlot = ref<PhotoSlot | null>(null);

function openCameraForSlot(slot: PhotoSlot) {
    cameraTargetSlot.value = slot;
    showConotaCamera.value = true;
}

function onConotaCaptured(file: File) {
    const slot = cameraTargetSlot.value;
    if (slot) {
        if (slot.preview) URL.revokeObjectURL(slot.preview);
        slot.file = file;
        slot.preview = URL.createObjectURL(file);
    }
    showConotaCamera.value = false;
    cameraTargetSlot.value = null;
}

function onSlotFilePicked(slot: PhotoSlot, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    if (slot.preview) URL.revokeObjectURL(slot.preview);
    slot.file = file;
    slot.preview = URL.createObjectURL(file);
    input.value = '';
}

function removeSlotPhoto(slot: PhotoSlot) {
    if (slot.preview) URL.revokeObjectURL(slot.preview);
    slot.file = null;
    slot.preview = null;
}

function addManageSlot() {
    manageSlots.value.push({
        key: `manage_extra_${Date.now()}_${manageSlots.value.length + 1}`,
        label: `Item Manage Service ${manageSlots.value.length + 1}`,
        editable: true,
        removable: true,
        file: null,
        preview: null,
    });
}

function onManageMultipleFilesPicked(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = input.files;
    if (!files || files.length === 0) return;

    const baseTime = Date.now();
    Array.from(files).forEach((file, idx) => {
        const nextNum = manageSlots.value.length + 1;
        manageSlots.value.push({
            key: `manage_multi_${baseTime}_${idx}_${Math.random().toString(36).slice(2, 6)}`,
            label: `Item Manage Service ${nextNum}`,
            editable: true,
            removable: true,
            file,
            preview: URL.createObjectURL(file),
        });
    });

    input.value = '';
}

function removeManageSlot(key: string) {
    const idx = manageSlots.value.findIndex((s) => s.key === key);
    if (idx === -1) return;
    const [removed] = manageSlots.value.splice(idx, 1);
    if (removed?.preview) URL.revokeObjectURL(removed.preview);
}

function addLampiranSlot() {
    lampiranSlots.value.push({
        key: `lamp_${Date.now()}`,
        label: `Lampiran Tambahan ${lampiranSlots.value.length + 1}`,
        editable: true,
        file: null,
        preview: null,
    });
}

const WIRELESS_LASTMILE_KEYS = new Set(['tower', 'kabel_ustp', 'antenna_radio']);
const FO_LASTMILE_KEYS = new Set(['kabel_fo', 'odp']);

const visibleCpeSlots = computed(() => {
    if (metaForm.lastmileType === 'WIRELESS') {
        return cpeSlots.value.filter((s) => s.key !== 'onu');
    }
    return cpeSlots.value;
});

const visibleLastmileSlots = computed(() => {
    if (metaForm.lastmileType === 'FO') {
        return lastmileSlots.value.filter((s) => !WIRELESS_LASTMILE_KEYS.has(s.key));
    }
    if (metaForm.lastmileType === 'WIRELESS') {
        return lastmileSlots.value.filter((s) => !FO_LASTMILE_KEYS.has(s.key));
    }
    return lastmileSlots.value;
});

const totalPhotosCount = computed(() => {
    const all = [
        ...internetSlots.value,
        ...visibleCpeSlots.value,
        ...visibleLastmileSlots.value,
        ...(isManageService.value && metaForm.hasManageService ? manageSlots.value : []),
        ...lampiranSlots.value,
    ];
    return all.filter((s) => s.file !== null).length;
});

const officersDisplay = computed(() => {
    const names: string[] = [];
    if (props.schedule?.assigned_technician?.name) {
        names.push(props.schedule.assigned_technician.name);
    }
    for (const m of props.schedule?.team_technicians ?? []) {
        if (m.name && !names.includes(m.name)) {
            names.push(m.name);
        }
    }
    return names.join(', ') || '-';
});

const todayFormatted = computed(() => {
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(new Date());
});

const docMeta = computed<CustomerVisitDocMeta>(() => ({
    referenceCode: props.schedule?.reference_code || 'CVT',
    siteName: props.schedule?.customer_name || '-',
    siteAddress: props.schedule?.customer_alamat || '-',
    picName: metaForm.picName || '-',
    startedAt: props.schedule?.started_at || props.schedule?.scheduled_date || todayFormatted.value,
    finishedAt: todayFormatted.value,
    packageName: metaForm.packageName || props.schedule?.customer_type || '-',
    serviceType: metaForm.serviceType,
    lastmileType: metaForm.lastmileType,
    officers: officersDisplay.value,
    summary: metaForm.resultSummary,
    technicianSignatureDataUrl: technicianSignature.value,
    technicianSignerName: technicianSignerName.value || officersDisplay.value,
    customerSignatureDataUrl: customerSignature.value,
    customerSignerName: customerSignerName.value || metaForm.picName,
}));

const docSections = computed<VisitDocSection[]>(() => {
    const sections: VisitDocSection[] = [
        {
            title: 'PENGECEKAN LAYANAN INTERNET',
            subtitle: '*Pengecekan dilakukan dengan melakukan testing seperti speedtest, melakukan ping ke beberapa sample tujuan seperti google, detik, zoom, amazon dll.',
            items: internetSlots.value.map((s) => ({
                label: s.label,
                file: s.file,
                fullWidth: s.fullWidth,
            })),
            note: metaForm.notesInternet,
            isFirstPhotoSection: true,
        },
        {
            title: 'PENGECEKAN PERANGKAT CPE',
            subtitle: '*Pengecekan dilakukan dengan melihat kondisi ruang server, perangkat, lampu indicator, adaptor dan sumber listrik dipastikan normal.',
            items: visibleCpeSlots.value.map((s) => ({ label: s.label, file: s.file })),
            note: metaForm.notesCpe,
        },
        {
            title: 'PENGECEKAN LASTMILE',
            subtitle: '*Pengecekan dilakukan dengan melihat kondisi lastmile, untuk wireless seperti tower, antenna, radio sedangkan untuk FO seperti kondisi kabel dari server sampai dengan ODP terdekat dipastikan aman.',
            items: visibleLastmileSlots.value.map((s) => ({ label: s.label, file: s.file })),
            note: metaForm.notesLastmile,
        },
    ];

    if (isManageService.value && metaForm.hasManageService) {
        sections.push({
            title: 'PENGECEKAN MANAGE SERVICE/HOTSPOT',
            subtitle: '*Pengecekan dilakukan dengan melihat kondisi perangkat manage service seperti Accesspoint, switch, pengkabelan termasuk adaptor dalam keadaan baik.',
            items: manageSlots.value.map((s) => ({ label: s.label, file: s.file })),
            note: metaForm.notesManage,
        });
    }

    return sections;
});

const docAttachments = computed<VisitPhotoItem[]>(() =>
    lampiranSlots.value
        .filter((s) => s.file !== null)
        .map((s) => ({ label: s.label, file: s.file })),
);

async function handleDownloadWord() {
    downloadingWord.value = true;
    errorMessage.value = '';
    try {
        await downloadCustomerVisitWordDoc(docMeta.value, docSections.value, docAttachments.value);
    } catch {
        errorMessage.value = 'Gagal membuat dokumen Word (.docx). Silakan coba kembali.';
    } finally {
        downloadingWord.value = false;
    }
}

async function submitReport() {
    if (!props.schedule) return;
    errorMessage.value = '';

    if (!metaForm.resultSummary.trim()) {
        errorMessage.value = 'Ringkasan hasil kunjungan & kondisi layanan wajib diisi (Tab Lampiran & Hasil).';
        activeTab.value = 'lampiran';
        return;
    }

    // Simpan metadata checklist (tanpa file foto — foto hanya masuk ke dokumen Word!)
    const checklistPayload = {
        pic_name: metaForm.picName,
        package_name: metaForm.packageName,
        service_type: metaForm.serviceType,
        lastmile_type: metaForm.lastmileType,
        has_manage_service: metaForm.hasManageService,
        notes: {
            internet: metaForm.notesInternet,
            cpe: metaForm.notesCpe,
            lastmile: metaForm.notesLastmile,
            manage_service: metaForm.notesManage,
        },
        photo_count_in_word: totalPhotosCount.value,
        signatures: {
            technician_name: technicianSignerName.value || officersDisplay.value,
            technician_signed: Boolean(technicianSignature.value),
            customer_name: customerSignerName.value || metaForm.picName,
            customer_signed: Boolean(customerSignature.value),
        },
    };

    submitting.value = true;

    let docxFile: File | null = null;
    try {
        const blob = await generateCustomerVisitWordBlob(docMeta.value, docSections.value, docAttachments.value);
        const safeSite = (docMeta.value.siteName || 'Pelanggan').replace(/[^a-zA-Z0-9_-]+/g, '_');
        docxFile = new File([blob], `BA_Reguler_Visit_${safeSite}_${docMeta.value.referenceCode}.docx`, {
            type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        });
    } catch {
        docxFile = null;
    }

    router.post(
        `/work-orders/customer-visits/${props.schedule.id}/complete`,
        {
            result_summary: metaForm.resultSummary.trim(),
            checklist_data: JSON.stringify(checklistPayload),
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
                errorMessage.value = Object.values(errors)[0] || 'Gagal menyimpan laporan visit.';
            },
        },
    );
}
</script>

<template>
    <div
        v-if="open && schedule"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-2 sm:p-4 backdrop-blur-xs"
    >
        <div class="flex max-h-[94vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
            <!-- Modal Header -->
            <div class="flex items-start justify-between gap-3 border-b border-border px-5 py-3.5">
                <div class="min-w-0">
                    <h2 class="truncate text-sm font-bold text-foreground sm:text-base">
                        Berita Acara Reguler Visit — {{ schedule.customer_name }}
                    </h2>
                    <p class="truncate text-[11px] text-muted-foreground">
                        {{ schedule.reference_code }} · {{ schedule.cycle_label }} · {{ schedule.customer_alamat }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                    @click="emit('close')"
                >
                    <X class="size-5" />
                </button>
            </div>

            <!-- 6-Step Navigation Pills -->
            <div class="flex flex-wrap items-center gap-1.5 border-b border-border bg-muted/25 px-4 py-2.5 text-xs">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold transition-all"
                    :class="activeTab === 'internet' ? 'bg-[#fb4f00] text-white shadow-xs' : 'border border-border bg-background text-muted-foreground hover:text-foreground'"
                    @click="activeTab = 'internet'"
                >
                    <Globe class="size-3.5" />
                    <span>1. Info &amp; Internet</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold transition-all"
                    :class="activeTab === 'cpe' ? 'bg-[#fb4f00] text-white shadow-xs' : 'border border-border bg-background text-muted-foreground hover:text-foreground'"
                    @click="activeTab = 'cpe'"
                >
                    <Server class="size-3.5" />
                    <span>2. Perangkat CPE</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold transition-all"
                    :class="activeTab === 'lastmile' ? 'bg-[#fb4f00] text-white shadow-xs' : 'border border-border bg-background text-muted-foreground hover:text-foreground'"
                    @click="activeTab = 'lastmile'"
                >
                    <Radio class="size-3.5" />
                    <span>3. Lastmile</span>
                </button>
                <button
                    v-if="isManageService"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold transition-all"
                    :class="activeTab === 'manage' ? 'bg-[#fb4f00] text-white shadow-xs' : 'border border-border bg-background text-muted-foreground hover:text-foreground'"
                    @click="activeTab = 'manage'"
                >
                    <Wifi class="size-3.5" />
                    <span>4. Manage Service</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold transition-all"
                    :class="activeTab === 'lampiran' ? 'bg-[#fb4f00] text-white shadow-xs' : 'border border-border bg-background text-muted-foreground hover:text-foreground'"
                    @click="activeTab = 'lampiran'"
                >
                    <Paperclip class="size-3.5" />
                    <span>{{ isManageService ? '5.' : '4.' }} Lampiran &amp; Hasil</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold transition-all"
                    :class="activeTab === 'word' ? 'bg-sky-600 text-white shadow-xs' : 'border border-sky-500/40 bg-sky-500/10 text-sky-700 hover:bg-sky-500/20 dark:text-sky-300'"
                    @click="activeTab = 'word'"
                >
                    <FileText class="size-3.5" />
                    <span>{{ isManageService ? '6.' : '5.' }} Preview Dokumen ({{ totalPhotosCount }} Foto)</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold transition-all"
                    :class="activeTab === 'ttd' ? 'bg-emerald-600 text-white shadow-xs' : 'border border-emerald-500/40 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300'"
                    @click="activeTab = 'ttd'"
                >
                    <PenTool class="size-3.5" />
                    <span>{{ isManageService ? '7.' : '6.' }} Tanda Tangan</span>
                </button>
            </div>

            <!-- Error Banner -->
            <div
                v-if="errorMessage"
                class="border-b border-rose-500/30 bg-rose-500/10 px-5 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
            >
                {{ errorMessage }}
            </div>

            <!-- Tab Content Body -->
            <div class="flex-1 overflow-y-auto p-4 sm:p-5 text-xs space-y-4">
                <!-- TAB 1: INFO BERITA ACARA & PENGECEKAN LAYANAN INTERNET -->
                <template v-if="activeTab === 'internet'">
                    <div class="rounded-xl border border-border bg-muted/20 p-4 space-y-3">
                        <h3 class="font-bold text-foreground">Detail Berita Acara (Halaman 1)</h3>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="font-semibold text-muted-foreground">PIC / Penanggung Jawab Pelanggan</label>
                                <input
                                    v-model="metaForm.picName"
                                    type="text"
                                    placeholder="Nama PIC pelanggan di lokasi"
                                    class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-1.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                                />
                            </div>
                            <div>
                                <label class="font-semibold text-muted-foreground">Paket / Layanan</label>
                                <input
                                    v-model="metaForm.packageName"
                                    type="text"
                                    placeholder="Mis: Busol Dedicated 50 Mbps"
                                    class="mt-1 w-full rounded-lg border border-border bg-background px-3 py-1.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                                />
                            </div>
                            <div>
                                <label class="font-semibold text-muted-foreground">Service</label>
                                <div class="mt-1.5 flex gap-3">
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-semibold">
                                        <input v-model="metaForm.serviceType" type="radio" value="MANAGE_ONLY" class="accent-[#fb4f00]" />
                                        Manage Only
                                    </label>
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-semibold">
                                        <input v-model="metaForm.serviceType" type="radio" value="MANAGE_SERVICE" class="accent-[#fb4f00]" />
                                        Manage Service
                                    </label>
                                </div>
                            </div>
                            <div>
                                <label class="font-semibold text-muted-foreground">Lastmile</label>
                                <div class="mt-1.5 flex flex-wrap gap-3">
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-semibold">
                                        <input v-model="metaForm.lastmileType" type="radio" value="FO" class="accent-[#fb4f00]" />
                                        Fiber Optic
                                    </label>
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-semibold">
                                        <input v-model="metaForm.lastmileType" type="radio" value="WIRELESS" class="accent-[#fb4f00]" />
                                        Wireless
                                    </label>
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-semibold">
                                        <input v-model="metaForm.lastmileType" type="radio" value="BOTH" class="accent-[#fb4f00]" />
                                        FO + Wireless
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2.5">
                        <div>
                            <h3 class="font-bold text-foreground">PENGECEKAN LAYANAN INTERNET</h3>
                            <p class="text-[11px] text-muted-foreground italic">
                                *Pengecekan dilakukan dengan melakukan testing seperti speedtest, melakukan ping ke beberapa sample tujuan seperti google, detik, zoom, amazon dll.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div
                                v-for="slot in internetSlots"
                                :key="slot.key"
                                class="rounded-xl border border-border bg-background p-3 space-y-2"
                                :class="slot.fullWidth ? 'sm:col-span-2' : ''"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <input
                                        v-if="slot.editable"
                                        v-model="slot.label"
                                        type="text"
                                        class="w-full rounded border border-border bg-muted/30 px-2 py-0.5 text-xs font-bold focus:border-[#fb4f00] focus:outline-none"
                                    />
                                    <span v-else class="font-bold text-foreground">{{ slot.label }}</span>
                                </div>

                                <div v-if="slot.preview" class="relative overflow-hidden rounded-lg border border-border bg-muted/30">
                                    <img :src="slot.preview" :alt="slot.label" class="h-40 w-full object-contain bg-black/5" />
                                    <button
                                        type="button"
                                        class="absolute top-2 right-2 rounded-lg bg-rose-600 p-1.5 text-white shadow hover:bg-rose-700"
                                        @click="removeSlotPhoto(slot)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>

                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                        @click="openCameraForSlot(slot)"
                                    >
                                        <Camera class="size-3.5" />
                                        Kamera Conota
                                    </button>
                                    <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-muted/40 px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted">
                                        <Upload class="size-3.5" />
                                        Galeri / File
                                        <input type="file" accept="image/*" class="hidden" @change="onSlotFilePicked(slot, $event)" />
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="font-semibold text-foreground">*Catatan Pengecekan Layanan Internet:</label>
                            <textarea
                                v-model="metaForm.notesInternet"
                                rows="2"
                                placeholder="Catatan hasil speedtest / latency ping..."
                                class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>
                    </div>
                </template>

                <!-- TAB 2: PENGECEKAN PERANGKAT CPE -->
                <template v-else-if="activeTab === 'cpe'">
                    <div>
                        <h3 class="font-bold text-foreground">PENGECEKAN PERANGKAT CPE</h3>
                        <p class="text-[11px] text-muted-foreground italic">
                            *Pengecekan dilakukan dengan melihat kondisi ruang server, perangkat, lampu indicator, adaptor dan sumber listrik dipastikan normal.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            v-for="slot in visibleCpeSlots"
                            :key="slot.key"
                            class="rounded-xl border border-border bg-background p-3 space-y-2"
                        >
                            <input
                                v-if="slot.editable"
                                v-model="slot.label"
                                type="text"
                                class="w-full rounded border border-border bg-muted/30 px-2 py-0.5 text-xs font-bold focus:border-[#fb4f00] focus:outline-none"
                            />
                            <span v-else class="block font-bold text-foreground">{{ slot.label }}</span>

                            <div v-if="slot.preview" class="relative overflow-hidden rounded-lg border border-border bg-muted/30">
                                <img :src="slot.preview" :alt="slot.label" class="h-40 w-full object-contain bg-black/5" />
                                <button
                                    type="button"
                                    class="absolute top-2 right-2 rounded-lg bg-rose-600 p-1.5 text-white shadow hover:bg-rose-700"
                                    @click="removeSlotPhoto(slot)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                    @click="openCameraForSlot(slot)"
                                >
                                    <Camera class="size-3.5" />
                                    Kamera Conota
                                </button>
                                <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-muted/40 px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted">
                                    <Upload class="size-3.5" />
                                    Galeri / File
                                    <input type="file" accept="image/*" class="hidden" @change="onSlotFilePicked(slot, $event)" />
                                </label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">*Catatan Pengecekan Perangkat CPE:</label>
                        <textarea
                            v-model="metaForm.notesCpe"
                            rows="2"
                            placeholder="Catatan kondisi ruang server, router, ONU, adaptor, sumber listrik..."
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        ></textarea>
                    </div>
                </template>

                <!-- TAB 3: PENGECEKAN LASTMILE -->
                <template v-else-if="activeTab === 'lastmile'">
                    <div>
                        <h3 class="font-bold text-foreground">PENGECEKAN LASTMILE</h3>
                        <p class="text-[11px] text-muted-foreground italic">
                            *Pengecekan dilakukan dengan melihat kondisi lastmile, untuk wireless seperti tower, antenna, radio sedangkan untuk FO seperti kondisi kabel dari server sampai dengan ODP terdekat dipastikan aman.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            v-for="slot in visibleLastmileSlots"
                            :key="slot.key"
                            class="rounded-xl border border-border bg-background p-3 space-y-2"
                        >
                            <input
                                v-if="slot.editable"
                                v-model="slot.label"
                                type="text"
                                class="w-full rounded border border-border bg-muted/30 px-2 py-0.5 text-xs font-bold focus:border-[#fb4f00] focus:outline-none"
                            />
                            <span v-else class="block font-bold text-foreground">{{ slot.label }}</span>

                            <div v-if="slot.preview" class="relative overflow-hidden rounded-lg border border-border bg-muted/30">
                                <img :src="slot.preview" :alt="slot.label" class="h-40 w-full object-contain bg-black/5" />
                                <button
                                    type="button"
                                    class="absolute top-2 right-2 rounded-lg bg-rose-600 p-1.5 text-white shadow hover:bg-rose-700"
                                    @click="removeSlotPhoto(slot)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                    @click="openCameraForSlot(slot)"
                                >
                                    <Camera class="size-3.5" />
                                    Kamera Conota
                                </button>
                                <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-muted/40 px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted">
                                    <Upload class="size-3.5" />
                                    Galeri / File
                                    <input type="file" accept="image/*" class="hidden" @change="onSlotFilePicked(slot, $event)" />
                                </label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">*Catatan Pengecekan Lastmile:</label>
                        <textarea
                            v-model="metaForm.notesLastmile"
                            rows="2"
                            placeholder="Catatan kondisi tower, kabel U/STP, antenna/radio, kabel FO, ODP..."
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        ></textarea>
                    </div>
                </template>

                <!-- TAB 4: PENGECEKAN MANAGE SERVICE / HOTSPOT -->
                <template v-else-if="activeTab === 'manage'">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-muted/20 p-3">
                        <div>
                            <h3 class="font-bold text-foreground">PENGECEKAN MANAGE SERVICE / HOTSPOT</h3>
                            <p class="text-[11px] text-muted-foreground italic">
                                *Pengecekan dilakukan dengan melihat kondisi perangkat manage service seperti Accesspoint, switch, pengkabelan termasuk adaptor dalam keadaan baik.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-background px-3 py-1.5 font-bold">
                                <input v-model="metaForm.hasManageService" type="checkbox" class="accent-[#fb4f00]" />
                                <span>Ada Manage Service / Hotspot</span>
                            </label>
                            <label
                                v-if="metaForm.hasManageService"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3 py-1.5 text-[11px] font-bold text-white shadow-xs hover:bg-sky-500"
                            >
                                <Upload class="size-3.5" />
                                <span>Upload Multiple Foto</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    multiple
                                    class="hidden"
                                    @change="onManageMultipleFilesPicked($event)"
                                />
                            </label>
                            <button
                                v-if="metaForm.hasManageService"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-3 py-1.5 text-[11px] font-bold text-white shadow-xs hover:bg-[#e04600]"
                                @click="addManageSlot"
                            >
                                <Plus class="size-3.5" />
                                Tambahkan Item
                            </button>
                        </div>
                    </div>

                    <template v-if="metaForm.hasManageService">
                        <div
                            v-if="manageSlots.length === 0"
                            class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border bg-muted/15 p-8 text-center"
                        >
                            <p class="text-xs text-muted-foreground">
                                Belum ada dokumentasi Manage Service. Pilih banyak foto sekaligus atau tambahkan item satu per satu.
                            </p>
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-500">
                                    <Upload class="size-3.5" />
                                    <span>Upload Multiple Foto</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        multiple
                                        class="hidden"
                                        @change="onManageMultipleFilesPicked($event)"
                                    />
                                </label>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-3.5 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                    @click="addManageSlot"
                                >
                                    <Plus class="size-3.5" />
                                    <span>Tambahkan Item Manual</span>
                                </button>
                            </div>
                        </div>

                        <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div
                                v-for="slot in manageSlots"
                                :key="slot.key"
                                class="rounded-xl border border-border bg-background p-3 space-y-2"
                            >
                                <div class="flex items-center gap-1.5">
                                    <input
                                        v-model="slot.label"
                                        type="text"
                                        class="w-full rounded border border-border bg-muted/30 px-2 py-0.5 text-xs font-bold focus:border-[#fb4f00] focus:outline-none"
                                    />
                                    <button
                                        v-if="slot.removable"
                                        type="button"
                                        title="Hapus item"
                                        class="shrink-0 rounded-md p-1 text-rose-600 hover:bg-rose-500/10"
                                        @click="removeManageSlot(slot.key)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>

                                <div v-if="slot.preview" class="relative overflow-hidden rounded-lg border border-border bg-muted/30">
                                    <img :src="slot.preview" :alt="slot.label" class="h-40 w-full object-contain bg-black/5" />
                                    <button
                                        type="button"
                                        class="absolute top-2 right-2 rounded-lg bg-rose-600 p-1.5 text-white shadow hover:bg-rose-700"
                                        @click="removeSlotPhoto(slot)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>

                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                        @click="openCameraForSlot(slot)"
                                    >
                                        <Camera class="size-3.5" />
                                        Kamera Conota
                                    </button>
                                    <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-muted/40 px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted">
                                        <Upload class="size-3.5" />
                                        Galeri / File
                                        <input type="file" accept="image/*" class="hidden" @change="onSlotFilePicked(slot, $event)" />
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="font-semibold text-foreground">*Catatan Manage Service / Hotspot:</label>
                            <textarea
                                v-model="metaForm.notesManage"
                                rows="2"
                                placeholder="Catatan kondisi Access Point, Switch, kabel, adaptor..."
                                class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>
                    </template>
                    <div v-else class="rounded-xl border border-dashed border-border p-8 text-center text-muted-foreground">
                        Pelanggan ini tidak menggunakan Manage Service / Hotspot (bagian ini otomatis disembunyikan dari dokumen Word).
                    </div>
                </template>

                <!-- TAB 5: LAMPIRAN & RINGKASAN HASIL -->
                <template v-else-if="activeTab === 'lampiran'">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h3 class="font-bold text-foreground">LAMPIRAN</h3>
                            <p class="text-[11px] text-muted-foreground italic">
                                *Berisi hasil scan dokumen pendukung seperti form pengecekan signal, BA Reguler Visit yang sudah di ttd pelanggan dll
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 text-[11px] font-bold hover:bg-muted"
                            @click="addLampiranSlot"
                        >
                            <Plus class="size-3.5" />
                            Tambah Lampiran
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            v-for="slot in lampiranSlots"
                            :key="slot.key"
                            class="rounded-xl border border-border bg-background p-3 space-y-2"
                        >
                            <input
                                v-model="slot.label"
                                type="text"
                                class="w-full rounded border border-border bg-muted/30 px-2 py-0.5 text-xs font-bold focus:border-[#fb4f00] focus:outline-none"
                            />

                            <div v-if="slot.preview" class="relative overflow-hidden rounded-lg border border-border bg-muted/30">
                                <img :src="slot.preview" :alt="slot.label" class="h-40 w-full object-contain bg-black/5" />
                                <button
                                    type="button"
                                    class="absolute top-2 right-2 rounded-lg bg-rose-600 p-1.5 text-white shadow hover:bg-rose-700"
                                    @click="removeSlotPhoto(slot)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                    @click="openCameraForSlot(slot)"
                                >
                                    <Camera class="size-3.5" />
                                    Kamera Conota
                                </button>
                                <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-muted/40 px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted">
                                    <Upload class="size-3.5" />
                                    Galeri / File
                                    <input type="file" accept="image/*" class="hidden" @change="onSlotFilePicked(slot, $event)" />
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/[0.06] p-4 space-y-2">
                        <label class="font-bold text-foreground">Ringkasan Hasil Kunjungan &amp; Kondisi Layanan *</label>
                        <textarea
                            v-model="metaForm.resultSummary"
                            rows="3"
                            required
                            placeholder="Tuliskan ringkasan hasil pengecekan internet, CPE, lastmile, dan tindak lanjut..."
                            class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        ></textarea>
                        <p class="text-[11px] text-muted-foreground">
                            Semua foto dokumentasi dan tanda tangan dimasukkan langsung ke file Word (.docx) dan tidak membebani database.
                        </p>
                    </div>
                </template>

                <!-- TAB 6: PREVIEW & DOWNLOAD WORD (.DOCX) -->
                <template v-else-if="activeTab === 'word'">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-sky-500/30 bg-sky-500/10 p-3">
                        <div>
                            <div class="font-bold text-foreground">
                                Preview Berita Acara Dokumentasi Reguler Visit Pelanggan (.docx)
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                Total <strong>{{ totalPhotosCount }} foto</strong> siap dimasukkan otomatis ke dokumen Word sesuai template BLiP (tanpa disimpan ke database).
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-700 disabled:opacity-50"
                            :disabled="downloadingWord"
                            @click="handleDownloadWord"
                        >
                            <Download class="size-4" />
                            <span>{{ downloadingWord ? 'Membuat Word...' : 'Download Word (.docx)' }}</span>
                        </button>
                    </div>

                    <!-- Preview Halaman 1 -->
                    <div class="rounded-xl border border-border bg-white p-6 text-slate-900 shadow-xs space-y-4">
                        <div class="flex items-center justify-between border-b pb-3">
                            <div>
                                <span class="text-xl font-black text-[#fb4f00]">BLiP</span>
                                <span class="ml-2 text-xs text-slate-500">PT BLiP Integrator Provider</span>
                            </div>
                            <span class="font-mono text-[11px] text-slate-500">{{ docMeta.referenceCode }}</span>
                        </div>

                        <div class="text-center">
                            <div class="text-sm font-black tracking-wide">BERITA ACARA</div>
                            <div class="text-sm font-black tracking-wide">DOKUMENTASI REGULER VISIT PELANGGAN</div>
                        </div>

                        <table class="w-full text-xs">
                            <tbody>
                                <tr><td class="w-48 py-0.5">Nama Site</td><td class="w-4">:</td><td class="font-bold">{{ docMeta.siteName }}</td></tr>
                                <tr><td class="py-0.5">Alamat Site</td><td>:</td><td>{{ docMeta.siteAddress }}</td></tr>
                                <tr><td class="py-0.5">PIC/Penanggung Jawab</td><td>:</td><td>{{ docMeta.picName }}</td></tr>
                                <tr><td class="py-0.5">Ket</td><td>:</td><td class="font-bold">REGULER VISIT PELANGGAN</td></tr>
                                <tr><td class="py-0.5">Kegiatan</td><td>:</td><td class="font-bold">PENGECEKAN LAYANAN DAN LASTMILE</td></tr>
                                <tr><td class="py-0.5">Tanggal Mulai Pekerjaan</td><td>:</td><td>{{ docMeta.startedAt }}</td></tr>
                                <tr><td class="py-0.5">Tanggal Selesai Pekerjaan</td><td>:</td><td>{{ docMeta.finishedAt }}</td></tr>
                                <tr><td class="py-0.5">Paket/Layanan</td><td>:</td><td>{{ docMeta.packageName }}</td></tr>
                                <tr>
                                    <td class="py-0.5">Service</td>
                                    <td>:</td>
                                    <td>
                                        <span class="mr-5">{{ docMeta.serviceType === 'MANAGE_ONLY' ? '☑' : '☐' }} Manage Only</span>
                                        <span>{{ docMeta.serviceType === 'MANAGE_SERVICE' ? '☑' : '☐' }} Manage Service</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="py-0.5">Lastmile</td>
                                    <td>:</td>
                                    <td>
                                        <span class="mr-5">{{ docMeta.lastmileType === 'FO' || docMeta.lastmileType === 'BOTH' ? '☑' : '☐' }} Fiber Optic</span>
                                        <span>{{ docMeta.lastmileType === 'WIRELESS' || docMeta.lastmileType === 'BOTH' ? '☑' : '☐' }} Wireless</span>
                                    </td>
                                </tr>
                                <tr><td class="py-0.5">Petugas BLiP</td><td>:</td><td>{{ docMeta.officers }}</td></tr>
                            </tbody>
                        </table>

                        <!-- Preview Photo Sections -->
                        <div v-for="sec in docSections" :key="sec.title" class="border-t pt-4 space-y-2">
                            <div class="font-bold text-xs">{{ sec.title }}</div>
                            <p class="text-[11px] italic text-slate-500">{{ sec.subtitle }}</p>
                            <div class="grid grid-cols-2 gap-2">
                                <div
                                    v-for="item in sec.items"
                                    :key="item.label"
                                    class="overflow-hidden rounded border border-slate-300"
                                    :class="item.fullWidth ? 'col-span-2' : ''"
                                >
                                    <div class="flex h-28 items-center justify-center bg-slate-50 p-1">
                                        <img
                                            v-if="item.file"
                                            :src="
                                                [...internetSlots, ...cpeSlots, ...lastmileSlots, ...manageSlots].find((s) => s.file === item.file)?.preview || ''
                                            "
                                            :alt="item.label"
                                            class="max-h-full max-w-full object-contain"
                                        />
                                        <span v-else class="text-[10px] italic text-slate-400">(Belum ada foto)</span>
                                    </div>
                                    <div class="border-t border-slate-300 bg-slate-100 py-1 text-center text-[11px] font-bold">
                                        {{ item.label }}
                                    </div>
                                </div>
                            </div>
                            <div class="text-[11px]">
                                <strong>*Catatan :</strong> {{ sec.note || '-' }}
                            </div>
                        </div>

                        <!-- Preview Pengesahan / Tanda Tangan -->
                        <div class="border-t pt-4 space-y-2">
                            <div class="font-bold text-xs uppercase tracking-wide">PENGESAHAN / TANDA TANGAN</div>
                            <table class="w-full border-collapse border border-slate-300 text-xs">
                                <tbody>
                                    <tr>
                                        <td class="w-1/2 border border-slate-300 p-3 text-center">
                                            <div class="font-bold">Tim Teknis BLiP</div>
                                            <div class="my-2 flex h-20 items-center justify-center">
                                                <img
                                                    v-if="technicianSignature"
                                                    :src="technicianSignature"
                                                    alt="TTD Tim Teknis"
                                                    class="max-h-full max-w-full object-contain"
                                                />
                                                <span v-else class="text-[10px] italic text-slate-400">(Belum ditandatangani)</span>
                                            </div>
                                            <div class="font-bold">
                                                ( {{ technicianSignerName || officersDisplay || '..............................' }} )
                                            </div>
                                        </td>
                                        <td class="w-1/2 border border-slate-300 p-3 text-center">
                                            <div class="font-bold">Pelanggan / PIC Site</div>
                                            <div class="my-2 flex h-20 items-center justify-center">
                                                <img
                                                    v-if="customerSignature"
                                                    :src="customerSignature"
                                                    alt="TTD Pelanggan"
                                                    class="max-h-full max-w-full object-contain"
                                                />
                                                <span v-else class="text-[10px] italic text-slate-400">(Belum ditandatangani)</span>
                                            </div>
                                            <div class="font-bold">
                                                ( {{ customerSignerName || metaForm.picName || '..............................' }} )
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>

                <!-- STEP TERAKHIR: TANDA TANGAN DIGITAL -->
                <template v-else-if="activeTab === 'ttd'">
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3.5">
                            <div>
                                <h3 class="font-bold text-foreground">Bubuhan Tanda Tangan Berita Acara</h3>
                                <p class="text-[11px] text-muted-foreground">
                                    Setelah memeriksa preview dokumen, bubuhkan tanda tangan Tim Teknis dan Pelanggan / PIC Site di bawah ini sebelum mengunduh Word (.docx) atau menyimpan selesai.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-700 disabled:opacity-50"
                                :disabled="downloadingWord"
                                @click="handleDownloadWord"
                            >
                                <Download class="size-3.5" />
                                <span>{{ downloadingWord ? 'Membuat Word...' : 'Download Word (.docx)' }}</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <SignaturePad
                                v-model="technicianSignature"
                                v-model:signer-name="technicianSignerName"
                                title="Tim Teknis BLiP"
                                subtitle="Petugas yang memproses reguler visit"
                                :signer-placeholder="officersDisplay || 'Nama Tim Teknis'"
                            />
                            <SignaturePad
                                v-model="customerSignature"
                                v-model:signer-name="customerSignerName"
                                title="Pelanggan / PIC Site"
                                subtitle="Perwakilan / PIC pelanggan"
                                :signer-placeholder="metaForm.picName || schedule.customer_name || 'Nama Pelanggan / PIC'"
                            />
                        </div>
                    </div>
                </template>
            </div>

            <!-- Modal Footer -->
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-muted/20 px-5 py-3 text-xs">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :disabled="!canGoPrev"
                        class="inline-flex items-center gap-1 rounded-xl border border-border bg-card px-3 py-2 font-semibold text-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40"
                        @click="prevStep"
                    >
                        <ChevronLeft class="size-3.5" />
                        <span>Previous</span>
                    </button>
                    <button
                        type="button"
                        :disabled="!canGoNext"
                        class="inline-flex items-center gap-1 rounded-xl bg-[#fb4f00] px-3.5 py-2 font-bold text-white shadow-2xs transition-colors hover:bg-[#e24600] disabled:cursor-not-allowed disabled:opacity-40"
                        @click="nextStep"
                    >
                        <span>Next</span>
                        <ChevronRight class="size-3.5" />
                    </button>
                    <span class="hidden text-[11px] text-muted-foreground md:inline">
                        Langkah {{ currentStepIndex + 1 }}/{{ visibleSteps.length }} · Foto: <strong class="text-foreground">{{ totalPhotosCount }}</strong>
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-border bg-background px-3.5 py-2 font-semibold text-muted-foreground hover:bg-muted"
                        @click="emit('close')"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-sky-600 bg-sky-600/10 px-3.5 py-2 font-bold text-sky-700 hover:bg-sky-600 hover:text-white dark:text-sky-300"
                        :disabled="downloadingWord"
                        @click="handleDownloadWord"
                    >
                        <Download class="size-3.5" />
                        <span>Download Word</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 font-bold text-white shadow-xs hover:bg-emerald-700 disabled:opacity-50"
                        :disabled="submitting"
                        @click="submitReport"
                    >
                        <CheckCircle2 class="size-3.5" />
                        <span>{{ submitting ? 'Menyimpan...' : 'Simpan & Tandai Selesai' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Kamera Real Sinkron GPS/Waktu Conota -->
    <ConotaCameraModal
        :open="showConotaCamera"
        :site-name="schedule?.customer_name || ''"
        :site-address="schedule?.customer_alamat || ''"
        :item-label="cameraTargetSlot?.label || 'Dokumentasi Visit Pelanggan'"
        :officers="officersDisplay"
        :reference-code="schedule?.reference_code || ''"
        @close="showConotaCamera = false"
        @captured="onConotaCaptured"
    />
</template>
