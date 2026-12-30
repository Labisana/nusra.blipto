<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    BatteryCharging,
    Building2,
    Camera,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Download,
    FileText,
    PenTool,
    RadioTower,
    Trash2,
    Upload,
    X,
    Zap,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ConotaCameraModal from '@/components/ConotaCameraModal.vue';
import SignaturePad from '@/components/SignaturePad.vue';
import {
    type DocPhotoEntry,
    type DocSectionInput,
    generatePreventiveWordBlob,
    triggerDownloadBlob,
} from '@/lib/preventiveWordDoc';

export type PreventiveScheduleForReport = {
    id: number;
    reference_code: string;
    bts_nama: string;
    bts_alamat?: string;
    visit_sequence: number;
    started_at?: string | null;
    assigned_technician?: { id: number; name: string; email: string } | null;
    team_technicians?: { id: number; name: string; email: string }[];
    result_summary?: string | null;
};

const props = defineProps<{
    open: boolean;
    schedule: PreventiveScheduleForReport | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'submitted'): void;
}>();

type StatusChoice = 'OK' | 'NOK' | 'NA' | '';

type CheckItem = {
    code: string;
    label: string;
    status: StatusChoice;
    keterangan: string;
    value?: string;
    valuePlaceholder?: string;
    inputType?: 'text' | 'date';
};

function makeItems(
    defs: Array<{
        code: string;
        label: string;
        valuePlaceholder?: string;
        inputType?: 'text' | 'date';
    }>,
): CheckItem[] {
    return defs.map((d) => ({
        code: d.code,
        label: d.label,
        status: 'OK',
        keterangan: '',
        value: d.valuePlaceholder ? '' : undefined,
        valuePlaceholder: d.valuePlaceholder,
        inputType: d.inputType,
    }));
}

function createInitialChecklist() {
    return {
        tower: makeItems([
            { code: '1.1', label: 'Kondisi spanner' },
            { code: '1.2', label: 'Kondisi Seling' },
            { code: '1.3', label: 'Kondisi besi Tower' },
            { code: '1.4', label: 'Kondisi pondasi tower' },
            { code: '1.5', label: 'Kondisi spitzen (stick penangkal petir)' },
            { code: '1.6', label: 'Kondisi kabel Grounding' },
            { code: '1.7', label: 'Kondisi Cat Tower' },
        ]),
        tower_note: '',

        civil_outdoor: makeItems([
            { code: '2.1.1', label: 'Kondisi Rack Outdoor' },
            { code: '2.1.2', label: 'Kondisi ODC' },
            { code: '2.1.3', label: 'Kondisi Perangkat Aktif' },
            { code: '2.1.4', label: 'Kondisi Pengkabelan' },
            { code: '2.1.5', label: 'Kondisi Tray Kabel' },
            { code: '2.1.6', label: 'Kondisi kabel inlet + outlet' },
            { code: '2.1.7', label: 'Kebersihan Lingkungan' },
        ]),
        civil_shelter: makeItems([
            { code: '2.2.1', label: 'Kondisi Atap' },
            { code: '2.2.2', label: 'Kondisi dinding server' },
            { code: '2.2.3', label: 'Kondisi pintu server' },
            { code: '2.2.4', label: 'Kondisi kabel inlet + outlet' },
            { code: '2.2.5', label: 'Kondisi lantai server' },
            { code: '2.2.6', label: 'Kebersihan Shelter' },
        ]),
        civil_note: '',

        electrical_ac: makeItems([
            { code: '3.1.1', label: 'Kondisi Visual AC' },
            { code: '3.1.2', label: 'Kebersihan AC Indoor' },
            { code: '3.1.3', label: 'Kebersihan AC Outdoor' },
            { code: '3.1.4', label: 'Suhu Ruangan', valuePlaceholder: 'Contoh: 22 °C' },
        ]),
        pln_phase: '1 Phase' as '1 Phase' | '3 Phase',
        pln_daya_kva: '',
        pln_type: 'Prabayar' as 'Prabayar' | 'Pasca Bayar',
        pln_kwh_meter: '',

        // 1 Phase: P x N, P x G, N x G, Arus Beban (+ Box Panel PLN)
        electrical_pln_1phase: makeItems([
            { code: '3.2.5', label: 'P x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.2.6', label: 'P x G (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.2.7', label: 'N x G (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.2.8', label: 'Arus Beban (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.2.9', label: 'Kondisi Box Panel PLN' },
        ]),

        // 3 Phase: R x N, S x N, T x N, N x G, Arus R, S, T, N, Box Panel PLN
        electrical_pln_3phase: makeItems([
            { code: '3.2.5', label: 'R x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.2.6', label: 'S x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.2.7', label: 'T x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.2.8', label: 'N x G (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.2.9', label: 'Arus R (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.2.10', label: 'Arus S (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.2.11', label: 'Arus T (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.2.12', label: 'Arus N (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.2.13', label: 'Kondisi Box Panel PLN' },
        ]),

        has_genset: false,
        electrical_genset: makeItems([
            { code: '3.3.1', label: 'Kondisi Fisik Genset' },
            { code: '3.3.2', label: 'Kondisi Oli' },
            { code: '3.3.3', label: 'Kondisi Air Radiator' },
            { code: '3.3.4', label: 'Kondisi BBM' },
            { code: '3.3.5', label: 'Kondisi Output (Genset)' },
            { code: '3.3.6', label: 'R x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.3.7', label: 'S x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.3.8', label: 'T x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.3.9', label: 'N x G (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.3.10', label: 'Arus R (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.3.11', label: 'Arus S (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.3.12', label: 'Arus T (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.3.13', label: 'Arus N (Amp)', valuePlaceholder: 'Amp' },
            { code: '3.3.14', label: 'Battery Accu (Volt)', valuePlaceholder: 'Volt' },
            { code: '3.3.15', label: 'Frekuensi (Hz)', valuePlaceholder: 'Hz' },
            { code: '3.3.16', label: 'Tgl Ganti Oli Terakhir', valuePlaceholder: 'YYYY-MM-DD', inputType: 'date' },
            { code: '3.3.17', label: 'Kebersihan & Kerapihan' },
        ]),

        has_ats: false,
        electrical_ats: makeItems([
            { code: '3.4.1', label: 'Kondisi Fisik AMF/ATS' },
            { code: '3.4.2', label: 'Kondisi Pengkabelan + Wiring diagram' },
            { code: '3.4.3', label: 'Hasil Simulasi Switching' },
            { code: '3.4.4', label: 'Kondisi Lampu Indikator' },
        ]),
        electrical_note: '',

        ups_items: makeItems([
            { code: '4.1', label: 'Kondisi Fisik UPS / Inverter' },
            { code: '4.2', label: 'Kondisi Battery Accu' },
            { code: '4.3', label: 'Jumlah Battery', valuePlaceholder: 'Jumlah (unit)' },
        ]),
        ups_batteries: Array.from({ length: 16 }, () => ''),
        ups_output: makeItems([
            { code: '4.12', label: 'Kondisi Output (UPS/Inverter)' },
            { code: '4.13', label: 'R x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '4.14', label: 'S x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '4.15', label: 'T x N (Volt)', valuePlaceholder: 'Volt' },
            { code: '4.16', label: 'N x G (Volt)', valuePlaceholder: 'Volt' },
            { code: '4.17', label: 'Beban R (Watt / %)', valuePlaceholder: 'Watt / %' },
            { code: '4.18', label: 'Beban S (Watt / %)', valuePlaceholder: 'Watt / %' },
            { code: '4.19', label: 'Beban T (Watt / %)', valuePlaceholder: 'Watt / %' },
        ]),
        ups_note: '',
    };
}

const STEPS = ['tower', 'civil', 'electrical', 'ups', 'summary', 'word', 'ttd'] as const;
type PreventiveStep = (typeof STEPS)[number];

const activeTab = ref<PreventiveStep>('tower');
const currentStepIndex = computed(() => STEPS.indexOf(activeTab.value));
const canGoPrev = computed(() => currentStepIndex.value > 0);
const canGoNext = computed(() => currentStepIndex.value < STEPS.length - 1);

function prevStep() {
    if (canGoPrev.value) {
        activeTab.value = STEPS[currentStepIndex.value - 1];
    }
}

function nextStep() {
    if (canGoNext.value) {
        activeTab.value = STEPS[currentStepIndex.value + 1];
    }
}
const checklist = reactive(createInitialChecklist());
const isGeneratingWord = ref(false);
const hasDownloadedWord = ref(false);

// Bubuhan Tanda Tangan Tim Teknis & Pelanggan / PIC Site (hanya masuk ke dokumen Word .docx)
const technicianSignature = ref<string | null>(null);
const technicianSignerName = ref('');
const customerSignature = ref<string | null>(null);
const customerSignerName = ref('');

// State Kamera Real & Sinkron Conota
const cameraOpen = ref(false);
const cameraTargetCode = ref<string>('');
const cameraTargetLabel = ref<string>('');

function openCameraForItem(code: string, label: string) {
    cameraTargetCode.value = code;
    cameraTargetLabel.value = label;
    cameraOpen.value = true;
}

function onCameraCaptured(file: File) {
    const code = cameraTargetCode.value;
    if (code === '__extra__') {
        photoFiles.value.push(file);
        photoPreviews.value.push(URL.createObjectURL(file));
        return;
    }

    if (itemPhotoPreviews.value[code]) {
        URL.revokeObjectURL(itemPhotoPreviews.value[code]);
    }
    itemPhotoFiles.value = { ...itemPhotoFiles.value, [code]: file };
    itemPhotoPreviews.value = {
        ...itemPhotoPreviews.value,
        [code]: URL.createObjectURL(file),
    };
}

// Foto per item pengecekan (key = kode item, misal "1.1", "2.1.1", "3.2.5", dll.)
const itemPhotoFiles = ref<Record<string, File>>({});
const itemPhotoPreviews = ref<Record<string, string>>({});

// Foto dokumentasi tambahan di Tab 5
const photoFiles = ref<File[]>([]);
const photoPreviews = ref<string[]>([]);

const totalPhotosCount = computed(
    () => Object.keys(itemPhotoFiles.value).length + photoFiles.value.length,
);

const activePlnItems = computed(() =>
    checklist.pln_phase === '1 Phase'
        ? checklist.electrical_pln_1phase
        : checklist.electrical_pln_3phase,
);

const form = useForm({
    result_summary: '',
    checklist_data: '',
    docx_file: null as File | null,
});

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            activeTab.value = 'tower';
            hasDownloadedWord.value = false;
            Object.assign(checklist, createInitialChecklist());

            Object.values(itemPhotoPreviews.value).forEach((u) => URL.revokeObjectURL(u));
            itemPhotoFiles.value = {};
            itemPhotoPreviews.value = {};

            photoPreviews.value.forEach((u) => URL.revokeObjectURL(u));
            photoFiles.value = [];
            photoPreviews.value = [];

            form.clearErrors();
            form.result_summary = props.schedule?.result_summary ?? '';
        }
    },
);

function onItemPhotoChange(code: string, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    if (itemPhotoPreviews.value[code]) {
        URL.revokeObjectURL(itemPhotoPreviews.value[code]);
    }
    itemPhotoFiles.value = { ...itemPhotoFiles.value, [code]: file };
    itemPhotoPreviews.value = {
        ...itemPhotoPreviews.value,
        [code]: URL.createObjectURL(file),
    };
    input.value = '';
}

function removeItemPhoto(code: string) {
    if (itemPhotoPreviews.value[code]) {
        URL.revokeObjectURL(itemPhotoPreviews.value[code]);
    }
    const nextFiles = { ...itemPhotoFiles.value };
    delete nextFiles[code];
    itemPhotoFiles.value = nextFiles;

    const nextPrev = { ...itemPhotoPreviews.value };
    delete nextPrev[code];
    itemPhotoPreviews.value = nextPrev;
}

function onPhotoChange(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    for (const file of files) {
        photoFiles.value.push(file);
        photoPreviews.value.push(URL.createObjectURL(file));
    }
    input.value = '';
}

function removePhoto(index: number) {
    URL.revokeObjectURL(photoPreviews.value[index]);
    photoFiles.value.splice(index, 1);
    photoPreviews.value.splice(index, 1);
}

function mapItemsToDocEntries(items: CheckItem[]): DocPhotoEntry[] {
    return items.map((item) => {
        const parts: string[] = [];
        if (item.value) parts.push(item.value);
        if (item.status) parts.push(item.status);
        if (item.keterangan) parts.push(item.keterangan);

        return {
            caption: item.label,
            detail: parts.length > 0 ? parts.join(' · ') : undefined,
            file: itemPhotoFiles.value[item.code] ?? null,
            previewUrl: itemPhotoPreviews.value[item.code] ?? null,
        };
    });
}

const officersText = computed(() => {
    const names: string[] = [];
    if (props.schedule?.assigned_technician?.name) {
        names.push(props.schedule.assigned_technician.name);
    }
    for (const m of props.schedule?.team_technicians ?? []) {
        if (m.name && !names.includes(m.name)) {
            names.push(m.name);
        }
    }
    return names.length > 0 ? names.join(', ') : '-';
});

const todayFormatted = computed(() => {
    const d = new Date();
    return d.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    });
});

const wordSections = computed<DocSectionInput[]>(() => {
    const secs: DocSectionInput[] = [
        {
            title: 'PENGECEKAN FISIK TOWER',
            description:
                '*Pengecekan dilakukan dengan melakukan pengecekan fisik seperti kondisi spanner, tower, pondasi tower, seling dll dalam keadaan baik.',
            items: mapItemsToDocEntries(checklist.tower),
            note: checklist.tower_note,
        },
        {
            title: 'PENGECEKAN SHELTER/SERVER',
            description:
                '*Pengecekan dilakukan dengan melakukan pengecekan fisik seperti kondisi bangunan, atap, dinding, lantai, kerapihan dll dalam keadaan baik.',
            items: mapItemsToDocEntries(checklist.civil_shelter),
            note: checklist.civil_note,
        },
        {
            title: 'PENGECEKAN OUTDOOR AREA',
            description:
                '*Pengecekan dilakukan dengan melakukan pengecekan seperti kondisi rack outdoor, ODC, manhole, pengkabelan, tray kabel dll dalam keadaan baik.',
            items: mapItemsToDocEntries(checklist.civil_outdoor),
            note: checklist.civil_note,
        },
        {
            title: 'PENGECEKAN AC (PENDINGIN RUANGAN)',
            description:
                '*Pengecekan dilakukan dengan melakukan pengecekan seperti kondisi AC, indoor dan outdoor serta suhu ruangan dalam keadaan baik.',
            items: mapItemsToDocEntries(checklist.electrical_ac),
            note: checklist.electrical_note,
        },
        {
            title: `PENGECEKAN POWER SOURCE (${checklist.pln_phase})`,
            description: `*Pengecekan dilakukan dengan melakukan pengecekan Output PLN sesuai standar (${checklist.pln_phase}, Daya: ${checklist.pln_daya_kva || '-'}, ${checklist.pln_type}, KWH: ${checklist.pln_kwh_meter || '-'}).`,
            items: mapItemsToDocEntries(activePlnItems.value),
            note: checklist.electrical_note,
        },
    ];

    if (checklist.has_genset) {
        secs.push({
            title: 'PENGECEKAN GENSET',
            description:
                '*Pengecekan dilakukan dengan melakukan pengecekan seperti kondisi fisik Genset, Solar, Oli, Accu dll dalam keadaan baik.',
            items: mapItemsToDocEntries(checklist.electrical_genset),
            note: checklist.electrical_note,
        });
    }

    const filledBatteries = checklist.ups_batteries
        .map((v, i) => (v.trim() ? `Batt ${i + 1}: ${v.trim()}V` : null))
        .filter(Boolean)
        .join(', ');

    secs.push({
        title: 'PENGECEKAN UPS/INVERTER',
        description:
            '*Pengecekan dilakukan dengan melakukan pengecekan seperti kondisi fisik, Battery, Output dll dalam keadaan baik.',
        items: [
            ...mapItemsToDocEntries(checklist.ups_items),
            {
                caption: 'Pengukuran Battery 1 – 16 (Volt)',
                detail: filledBatteries || 'OK',
                file: itemPhotoFiles.value['4.4'] ?? null,
                previewUrl: itemPhotoPreviews.value['4.4'] ?? null,
            },
            ...mapItemsToDocEntries(checklist.ups_output),
        ],
        note: checklist.ups_note,
    });

    if (checklist.has_ats) {
        secs.push({
            title: 'PENGECEKAN AMF/ATS',
            description:
                '*Pengecekan dilakukan dengan melakukan pengecekan seperti kondisi fisik kerapihan rangkaian serta simulasi dalam keadaan baik.',
            items: mapItemsToDocEntries(checklist.electrical_ats),
            note: checklist.electrical_note,
        });
    }

    if (photoFiles.value.length > 0) {
        secs.push({
            title: 'LAMPIRAN / DOKUMENTASI TAMBAHAN',
            description:
                '*Berisi hasil foto dokumentasi pendukung atau scan dokumen check list dari tim operation ketika melakukan kegiatan.',
            items: photoFiles.value.map((f, idx) => ({
                caption: f.name.replace(/\.[^.]+$/, '') || `Dokumentasi Tambahan ${idx + 1}`,
                file: f,
                previewUrl: photoPreviews.value[idx] ?? null,
            })),
            note: form.result_summary,
        });
    }

    return secs;
});

function pairItems(items: DocPhotoEntry[]): Array<[DocPhotoEntry, DocPhotoEntry | null]> {
    const pairs: Array<[DocPhotoEntry, DocPhotoEntry | null]> = [];
    for (let i = 0; i < items.length; i += 2) {
        pairs.push([items[i], items[i + 1] ?? null]);
    }
    return pairs;
}

async function downloadWordDocument() {
    if (!props.schedule || isGeneratingWord.value) return;
    isGeneratingWord.value = true;
    try {
        const blob = await generatePreventiveWordBlob(
            {
                referenceCode: props.schedule.reference_code,
                siteName: props.schedule.bts_nama,
                siteAddress: props.schedule.bts_alamat || '-',
                startedAt: props.schedule.started_at || todayFormatted.value,
                finishedAt: todayFormatted.value,
                officers: officersText.value,
                summary: form.result_summary,
                technicianSignatureDataUrl: technicianSignature.value,
                technicianSignerName: technicianSignerName.value || officersText.value,
                customerSignatureDataUrl: customerSignature.value,
                customerSignerName: customerSignerName.value,
            },
            wordSections.value,
        );
        const safeSite = props.schedule.bts_nama.replace(/[^a-zA-Z0-9_-]+/g, '_');
        triggerDownloadBlob(
            blob,
            `Berita_Acara_Preventive_${safeSite}_${props.schedule.reference_code}.docx`,
        );
        hasDownloadedWord.value = true;
    } finally {
        isGeneratingWord.value = false;
    }
}

async function submit() {
    if (!props.schedule) return;

    const payloadChecklist = {
        tower: checklist.tower,
        tower_note: checklist.tower_note,
        civil_outdoor: checklist.civil_outdoor,
        civil_shelter: checklist.civil_shelter,
        civil_note: checklist.civil_note,
        electrical_ac: checklist.electrical_ac,
        pln_phase: checklist.pln_phase,
        pln_daya_kva: checklist.pln_daya_kva,
        pln_type: checklist.pln_type,
        pln_kwh_meter: checklist.pln_kwh_meter,
        electrical_pln:
            checklist.pln_phase === '1 Phase'
                ? checklist.electrical_pln_1phase
                : checklist.electrical_pln_3phase,
        has_genset: checklist.has_genset,
        electrical_genset: checklist.has_genset ? checklist.electrical_genset : [],
        has_ats: checklist.has_ats,
        electrical_ats: checklist.has_ats ? checklist.electrical_ats : [],
        electrical_note: checklist.electrical_note,
        ups_items: checklist.ups_items,
        ups_batteries: checklist.ups_batteries,
        ups_output: checklist.ups_output,
        ups_note: checklist.ups_note,
        signatures: {
            technician_name: technicianSignerName.value || officersText.value,
            technician_signed: Boolean(technicianSignature.value),
            customer_name: customerSignerName.value,
            customer_signed: Boolean(customerSignature.value),
        },
    };

    form.checklist_data = JSON.stringify(payloadChecklist);

    try {
        const blob = await generatePreventiveWordBlob(
            {
                referenceCode: props.schedule.reference_code,
                siteName: props.schedule.bts_nama,
                siteAddress: props.schedule.bts_alamat || '-',
                startedAt: props.schedule.started_at || todayFormatted.value,
                finishedAt: todayFormatted.value,
                officers: officersText.value,
                summary: form.result_summary,
                technicianSignatureDataUrl: technicianSignature.value,
                technicianSignerName: technicianSignerName.value || officersText.value,
                customerSignatureDataUrl: customerSignature.value,
                customerSignerName: customerSignerName.value,
            },
            wordSections.value,
        );
        const safeSite = props.schedule.bts_nama.replace(/[^a-zA-Z0-9_-]+/g, '_');
        form.docx_file = new File(
            [blob],
            `Berita_Acara_Preventive_${safeSite}_${props.schedule.reference_code}.docx`,
            { type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' },
        );
    } catch {
        form.docx_file = null;
    }

    // Photo tidak dikirim/disimpan ke database (hanya masuk ke dokumen Word .docx)
    form.post(`/bts-bsc/preventive/${props.schedule.id}/complete`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            emit('submitted');
            emit('close');
        },
        onError: () => {
            if (form.errors.result_summary) {
                activeTab.value = 'summary';
            }
        },
    });
}

const tabs = [
    { id: 'tower', label: '1. Tower', icon: RadioTower },
    { id: 'civil', label: '2. Civil', icon: Building2 },
    { id: 'electrical', label: '3. Electrical', icon: Zap },
    { id: 'ups', label: '4. UPS / Inverter', icon: BatteryCharging },
    { id: 'summary', label: '5. Hasil & Foto', icon: Camera },
    { id: 'word', label: '6. Preview Dokumen', icon: FileText },
    { id: 'ttd', label: '7. Tanda Tangan', icon: PenTool },
] as const;
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open && schedule"
            class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4"
        >
            <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="emit('close')"></div>
            <div
                class="relative z-10 flex max-h-[94vh] w-full flex-col overflow-hidden rounded-t-2xl border border-border bg-card shadow-2xl sm:max-w-5xl sm:rounded-2xl"
            >
                <!-- Header -->
                <div class="flex items-center justify-between border-b border-border/80 px-5 py-3.5">
                    <div>
                        <h2 class="text-base font-bold text-foreground">
                            Laporan Hasil Preventive — {{ schedule.bts_nama }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ schedule.reference_code }} · Visit #{{ schedule.visit_sequence }}
                            <template v-if="schedule.bts_alamat"> · {{ schedule.bts_alamat }}</template>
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
                <div class="flex gap-1.5 overflow-x-auto border-b border-border/70 bg-muted/20 px-4 py-2.5">
                    <button
                        v-for="t in tabs"
                        :key="t.id"
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition-all"
                        :class="
                            activeTab === t.id
                                ? 'bg-[#fb4f00] text-white shadow-2xs'
                                : 'border border-border bg-background text-muted-foreground hover:text-foreground'
                        "
                        @click="activeTab = t.id"
                    >
                        <component :is="t.icon" class="size-3.5" />
                        <span>{{ t.label }}</span>
                    </button>
                </div>

                <!-- Body -->
                <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="submit">
                    <div class="flex-1 overflow-y-auto p-5 space-y-4">
                        <!-- TAB 1: TOWER -->
                        <div v-show="activeTab === 'tower'" class="space-y-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                1. Pengecekan Tower
                            </h3>
                            <div class="overflow-x-auto rounded-xl border border-border/80">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                        <tr>
                                            <th class="px-3 py-2 w-14">No</th>
                                            <th class="px-3 py-2">Task</th>
                                            <th class="px-3 py-2 text-center w-32">Status</th>
                                            <th class="px-3 py-2">Keterangan</th>
                                            <th class="px-3 py-2 text-center w-32">Foto</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/50">
                                        <tr v-for="item in checklist.tower" :key="item.code">
                                            <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                            <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                            <td class="px-3 py-2">
                                                <div class="flex items-center justify-center gap-1">
                                                    <button
                                                        v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                        :key="st"
                                                        type="button"
                                                        class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                        :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                        @click="item.status = st"
                                                    >
                                                        {{ st }}
                                                    </button>
                                                </div>
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <input
                                                    v-model="item.keterangan"
                                                    type="text"
                                                    placeholder="Keterangan..."
                                                    class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs outline-hidden focus:border-[#fb4f00]"
                                                />
                                            </td>
                                            <td class="px-3 py-1.5 text-center">
                                                <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1.5">
                                                    <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                    <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" title="Hapus foto" @click="removeItemPhoto(item.code)">
                                                        <Trash2 class="size-3.5" />
                                                    </button>
                                                </div>
                                                <button
                                                    v-else
                                                    type="button"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                    @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                >
                                                    <Camera class="size-3" />
                                                    <span>Kamera</span>
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="grid gap-1">
                                <label class="text-xs font-semibold text-muted-foreground">Noted Tower</label>
                                <textarea
                                    v-model="checklist.tower_note"
                                    rows="2"
                                    placeholder="Catatan tambahan pengecekan tower..."
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                                ></textarea>
                            </div>
                        </div>

                        <!-- TAB 2: CIVIL -->
                        <div v-show="activeTab === 'civil'" class="space-y-4">
                            <div class="space-y-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    2.1 Civil — Outdoor
                                </h3>
                                <div class="overflow-x-auto rounded-xl border border-border/80">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                            <tr>
                                                <th class="px-3 py-2 w-16">No</th>
                                                <th class="px-3 py-2">Task</th>
                                                <th class="px-3 py-2 text-center w-32">Status</th>
                                                <th class="px-3 py-2">Keterangan</th>
                                                <th class="px-3 py-2 text-center w-32">Foto</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border/50">
                                            <tr v-for="item in checklist.civil_outdoor" :key="item.code">
                                                <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                                <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                                <td class="px-3 py-2">
                                                    <div class="flex items-center justify-center gap-1">
                                                        <button
                                                            v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                            :key="st"
                                                            type="button"
                                                            class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                            :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                            @click="item.status = st"
                                                        >
                                                            {{ st }}
                                                        </button>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-1.5">
                                                    <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs outline-hidden focus:border-[#fb4f00]" />
                                                </td>
                                                <td class="px-3 py-1.5 text-center">
                                                    <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1.5">
                                                        <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                        <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                            <Trash2 class="size-3.5" />
                                                        </button>
                                                    </div>
                                                    <button
                                                        v-else
                                                        type="button"
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                        @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                    >
                                                        <Camera class="size-3" />
                                                        <span>Kamera</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="space-y-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    2.2 Civil — Shelter
                                </h3>
                                <div class="overflow-x-auto rounded-xl border border-border/80">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                            <tr>
                                                <th class="px-3 py-2 w-16">No</th>
                                                <th class="px-3 py-2">Task</th>
                                                <th class="px-3 py-2 text-center w-32">Status</th>
                                                <th class="px-3 py-2">Keterangan</th>
                                                <th class="px-3 py-2 text-center w-32">Foto</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border/50">
                                            <tr v-for="item in checklist.civil_shelter" :key="item.code">
                                                <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                                <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                                <td class="px-3 py-2">
                                                    <div class="flex items-center justify-center gap-1">
                                                        <button
                                                            v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                            :key="st"
                                                            type="button"
                                                            class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                            :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                            @click="item.status = st"
                                                        >
                                                            {{ st }}
                                                        </button>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-1.5">
                                                    <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs outline-hidden focus:border-[#fb4f00]" />
                                                </td>
                                                <td class="px-3 py-1.5 text-center">
                                                    <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1.5">
                                                        <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                        <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                            <Trash2 class="size-3.5" />
                                                        </button>
                                                    </div>
                                                    <button
                                                        v-else
                                                        type="button"
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                        @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                    >
                                                        <Camera class="size-3" />
                                                        <span>Kamera</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="grid gap-1">
                                <label class="text-xs font-semibold text-muted-foreground">Noted Civil</label>
                                <textarea
                                    v-model="checklist.civil_note"
                                    rows="2"
                                    placeholder="Catatan tambahan pengecekan civil..."
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                                ></textarea>
                            </div>
                        </div>

                        <!-- TAB 3: ELECTRICAL -->
                        <div v-show="activeTab === 'electrical'" class="space-y-4">
                            <!-- 3.1 Air Conditioner -->
                            <div class="space-y-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    3.1 Air Conditioner
                                </h3>
                                <div class="overflow-x-auto rounded-xl border border-border/80">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                            <tr>
                                                <th class="px-3 py-2 w-16">No</th>
                                                <th class="px-3 py-2">Task</th>
                                                <th class="px-3 py-2 w-28">Nilai</th>
                                                <th class="px-3 py-2 text-center w-32">Status</th>
                                                <th class="px-3 py-2">Keterangan</th>
                                                <th class="px-3 py-2 text-center w-28">Foto</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border/50">
                                            <tr v-for="item in checklist.electrical_ac" :key="item.code">
                                                <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                                <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                                <td class="px-3 py-1.5">
                                                    <input v-if="item.valuePlaceholder" v-model="item.value" type="text" :placeholder="item.valuePlaceholder" class="w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" />
                                                    <span v-else class="text-muted-foreground">-</span>
                                                </td>
                                                <td class="px-3 py-2">
                                                    <div class="flex items-center justify-center gap-1">
                                                        <button
                                                            v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                            :key="st"
                                                            type="button"
                                                            class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                            :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                            @click="item.status = st"
                                                        >
                                                            {{ st }}
                                                        </button>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-1.5">
                                                    <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs" />
                                                </td>
                                                <td class="px-3 py-1.5 text-center">
                                                    <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1">
                                                        <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                        <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                            <Trash2 class="size-3.5" />
                                                        </button>
                                                    </div>
                                                    <button
                                                        v-else
                                                        type="button"
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                        @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                    >
                                                        <Camera class="size-3" />
                                                        <span>Kamera</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- 3.2 PLN -->
                            <div class="space-y-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    3.2 PLN ({{ checklist.pln_phase }})
                                </h3>
                                <div class="grid grid-cols-2 gap-3 rounded-xl border border-border/80 bg-muted/15 p-3 sm:grid-cols-4">
                                    <div class="grid gap-1">
                                        <label class="text-[11px] font-semibold text-muted-foreground">3.2.1 Phase</label>
                                        <select
                                            v-model="checklist.pln_phase"
                                            class="rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs font-semibold"
                                        >
                                            <option value="1 Phase">1 Phase</option>
                                            <option value="3 Phase">3 Phase</option>
                                        </select>
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-[11px] font-semibold text-muted-foreground">3.2.2 Besaran Daya (KVA)</label>
                                        <input v-model="checklist.pln_daya_kva" type="text" placeholder="Contoh: 5.5 KVA" class="rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs" />
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-[11px] font-semibold text-muted-foreground">3.2.3 Jenis PLN</label>
                                        <select v-model="checklist.pln_type" class="rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs">
                                            <option value="Prabayar">Prabayar</option>
                                            <option value="Pasca Bayar">Pasca Bayar</option>
                                        </select>
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-[11px] font-semibold text-muted-foreground">3.2.4 KWH Meter</label>
                                        <input v-model="checklist.pln_kwh_meter" type="text" placeholder="Angka / sisa kWh" class="rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs" />
                                    </div>
                                </div>
                                <div class="overflow-x-auto rounded-xl border border-border/80">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                            <tr>
                                                <th class="px-3 py-2 w-16">No</th>
                                                <th class="px-3 py-2">Task</th>
                                                <th class="px-3 py-2 w-28">Hasil Ukur</th>
                                                <th class="px-3 py-2 text-center w-32">Status</th>
                                                <th class="px-3 py-2">Keterangan</th>
                                                <th class="px-3 py-2 text-center w-28">Foto</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border/50">
                                            <tr v-for="item in activePlnItems" :key="`${checklist.pln_phase}-${item.code}`">
                                                <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                                <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                                <td class="px-3 py-1.5">
                                                    <input v-if="item.valuePlaceholder" v-model="item.value" type="text" :placeholder="item.valuePlaceholder" class="w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" />
                                                    <span v-else class="text-muted-foreground">-</span>
                                                </td>
                                                <td class="px-3 py-2">
                                                    <div class="flex items-center justify-center gap-1">
                                                        <button
                                                            v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                            :key="st"
                                                            type="button"
                                                            class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                            :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                            @click="item.status = st"
                                                        >
                                                            {{ st }}
                                                        </button>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-1.5">
                                                    <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs" />
                                                </td>
                                                <td class="px-3 py-1.5 text-center">
                                                    <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1">
                                                        <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                        <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                            <Trash2 class="size-3.5" />
                                                        </button>
                                                    </div>
                                                    <button
                                                        v-else
                                                        type="button"
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                        @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                    >
                                                        <Camera class="size-3" />
                                                        <span>Kamera</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Pilihan Genset & ATS/AMF -->
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="flex items-center justify-between rounded-xl border border-border/80 bg-muted/20 p-3">
                                    <div>
                                        <div class="text-xs font-bold text-foreground">3.3 Genset</div>
                                        <p class="text-[11px] text-muted-foreground">Apakah site ini memiliki Genset?</p>
                                    </div>
                                    <div class="inline-flex rounded-lg border border-border bg-background p-0.5 text-[11px] font-semibold">
                                        <button type="button" class="rounded-md px-2.5 py-1 transition-colors" :class="!checklist.has_genset ? 'bg-slate-700 text-white' : 'text-muted-foreground'" @click="checklist.has_genset = false">
                                            Tidak Ada
                                        </button>
                                        <button type="button" class="rounded-md px-2.5 py-1 transition-colors" :class="checklist.has_genset ? 'bg-[#fb4f00] text-white' : 'text-muted-foreground'" @click="checklist.has_genset = true">
                                            Ada Genset
                                        </button>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between rounded-xl border border-border/80 bg-muted/20 p-3">
                                    <div>
                                        <div class="text-xs font-bold text-foreground">3.4 ATS / AMF</div>
                                        <p class="text-[11px] text-muted-foreground">Apakah site ini memiliki ATS/AMF?</p>
                                    </div>
                                    <div class="inline-flex rounded-lg border border-border bg-background p-0.5 text-[11px] font-semibold">
                                        <button type="button" class="rounded-md px-2.5 py-1 transition-colors" :class="!checklist.has_ats ? 'bg-slate-700 text-white' : 'text-muted-foreground'" @click="checklist.has_ats = false">
                                            Tidak Ada
                                        </button>
                                        <button type="button" class="rounded-md px-2.5 py-1 transition-colors" :class="checklist.has_ats ? 'bg-[#fb4f00] text-white' : 'text-muted-foreground'" @click="checklist.has_ats = true">
                                            Ada ATS/AMF
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- 3.3 Genset (Muncul hanya jika has_genset = true) -->
                            <div v-if="checklist.has_genset" class="space-y-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-[#fb4f00]">
                                    3.3 Checklist Genset
                                </h3>
                                <div class="overflow-x-auto rounded-xl border border-[#fb4f00]/30">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                            <tr>
                                                <th class="px-3 py-2 w-16">No</th>
                                                <th class="px-3 py-2">Task</th>
                                                <th class="px-3 py-2 w-32">Nilai / Tgl</th>
                                                <th class="px-3 py-2 text-center w-32">Status</th>
                                                <th class="px-3 py-2">Keterangan</th>
                                                <th class="px-3 py-2 text-center w-28">Foto</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border/50">
                                            <tr v-for="item in checklist.electrical_genset" :key="item.code">
                                                <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                                <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                                <td class="px-3 py-1.5">
                                                    <input v-if="item.valuePlaceholder" v-model="item.value" :type="item.inputType || 'text'" :placeholder="item.valuePlaceholder" class="w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" />
                                                    <span v-else class="text-muted-foreground">-</span>
                                                </td>
                                                <td class="px-3 py-2">
                                                    <div class="flex items-center justify-center gap-1">
                                                        <button
                                                            v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                            :key="st"
                                                            type="button"
                                                            class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                            :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                            @click="item.status = st"
                                                        >
                                                            {{ st }}
                                                        </button>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-1.5">
                                                    <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs" />
                                                </td>
                                                <td class="px-3 py-1.5 text-center">
                                                    <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1">
                                                        <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                        <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                            <Trash2 class="size-3.5" />
                                                        </button>
                                                    </div>
                                                    <button
                                                        v-else
                                                        type="button"
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                        @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                    >
                                                        <Camera class="size-3" />
                                                        <span>Kamera</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- 3.4 ATS/AMF (Muncul hanya jika has_ats = true) -->
                            <div v-if="checklist.has_ats" class="space-y-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-[#fb4f00]">
                                    3.4 Checklist ATS / AMF
                                </h3>
                                <div class="overflow-x-auto rounded-xl border border-[#fb4f00]/30">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                            <tr>
                                                <th class="px-3 py-2 w-16">No</th>
                                                <th class="px-3 py-2">Task</th>
                                                <th class="px-3 py-2 text-center w-32">Status</th>
                                                <th class="px-3 py-2">Keterangan</th>
                                                <th class="px-3 py-2 text-center w-28">Foto</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border/50">
                                            <tr v-for="item in checklist.electrical_ats" :key="item.code">
                                                <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                                <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                                <td class="px-3 py-2">
                                                    <div class="flex items-center justify-center gap-1">
                                                        <button
                                                            v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                            :key="st"
                                                            type="button"
                                                            class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                            :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                            @click="item.status = st"
                                                        >
                                                            {{ st }}
                                                        </button>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-1.5">
                                                    <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs" />
                                                </td>
                                                <td class="px-3 py-1.5 text-center">
                                                    <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1">
                                                        <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                        <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                            <Trash2 class="size-3.5" />
                                                        </button>
                                                    </div>
                                                    <button
                                                        v-else
                                                        type="button"
                                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                        @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                    >
                                                        <Camera class="size-3" />
                                                        <span>Kamera</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="grid gap-1">
                                <label class="text-xs font-semibold text-muted-foreground">Noted Electrical</label>
                                <textarea v-model="checklist.electrical_note" rows="2" placeholder="Catatan tambahan pengecekan electrical..." class="rounded-xl border border-border bg-background px-3 py-2 text-xs"></textarea>
                            </div>
                        </div>

                        <!-- TAB 4: UPS / INVERTER -->
                        <div v-show="activeTab === 'ups'" class="space-y-4">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                4. UPS / Inverter &amp; Pengukuran Battery
                            </h3>
                            <div class="overflow-x-auto rounded-xl border border-border/80">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                        <tr>
                                            <th class="px-3 py-2 w-14">No</th>
                                            <th class="px-3 py-2">Task</th>
                                            <th class="px-3 py-2 w-28">Nilai</th>
                                            <th class="px-3 py-2 text-center w-32">Status</th>
                                            <th class="px-3 py-2">Keterangan</th>
                                            <th class="px-3 py-2 text-center w-28">Foto</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/50">
                                        <tr v-for="item in checklist.ups_items" :key="item.code">
                                            <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                            <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                            <td class="px-3 py-1.5">
                                                <input v-if="item.valuePlaceholder" v-model="item.value" type="text" :placeholder="item.valuePlaceholder" class="w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" />
                                                <span v-else class="text-muted-foreground">-</span>
                                            </td>
                                            <td class="px-3 py-2">
                                                <div class="flex items-center justify-center gap-1">
                                                    <button
                                                        v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                        :key="st"
                                                        type="button"
                                                        class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                        :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                        @click="item.status = st"
                                                    >
                                                        {{ st }}
                                                    </button>
                                                </div>
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs" />
                                            </td>
                                            <td class="px-3 py-1.5 text-center">
                                                <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1">
                                                    <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                    <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                        <Trash2 class="size-3.5" />
                                                    </button>
                                                </div>
                                                <button
                                                    v-else
                                                    type="button"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                    @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                >
                                                    <Camera class="size-3" />
                                                    <span>Kamera</span>
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Batt 1 - 16 (V) -->
                            <div class="rounded-xl border border-border/80 bg-muted/15 p-3">
                                <div class="mb-2 flex items-center justify-between">
                                    <span class="text-xs font-bold text-foreground">4.4 – 4.11 Tegangan Battery 1 – 16 (Volt)</span>
                                    <div v-if="itemPhotoPreviews['4.4']" class="inline-flex items-center gap-1">
                                        <img :src="itemPhotoPreviews['4.4']" alt="Foto battery" class="size-8 rounded-md border object-cover" />
                                        <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto('4.4')">
                                            <Trash2 class="size-3.5" />
                                        </button>
                                    </div>
                                    <button
                                        v-else
                                        type="button"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                        @click="openCameraForItem('4.4', '4.4 Pengukuran Battery 1 - 16')"
                                    >
                                        <Camera class="size-3" />
                                        <span>Kamera Battery</span>
                                    </button>
                                </div>
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    <div v-for="(_, idx) in checklist.ups_batteries" :key="idx" class="flex items-center gap-1.5">
                                        <span class="w-14 shrink-0 text-[11px] font-medium text-muted-foreground">Batt {{ idx + 1 }}</span>
                                        <input v-model="checklist.ups_batteries[idx]" type="text" placeholder="V" class="w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" />
                                    </div>
                                </div>
                            </div>

                            <!-- 4.12 - 4.19 Output & Beban UPS -->
                            <div class="overflow-x-auto rounded-xl border border-border/80">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b bg-muted/40 text-[11px] font-semibold uppercase text-muted-foreground">
                                        <tr>
                                            <th class="px-3 py-2 w-14">No</th>
                                            <th class="px-3 py-2">Task</th>
                                            <th class="px-3 py-2 w-28">Nilai</th>
                                            <th class="px-3 py-2 text-center w-32">Status</th>
                                            <th class="px-3 py-2">Keterangan</th>
                                            <th class="px-3 py-2 text-center w-28">Foto</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/50">
                                        <tr v-for="item in checklist.ups_output" :key="item.code">
                                            <td class="px-3 py-2 font-mono text-muted-foreground">{{ item.code }}</td>
                                            <td class="px-3 py-2 font-medium text-foreground">{{ item.label }}</td>
                                            <td class="px-3 py-1.5">
                                                <input v-if="item.valuePlaceholder" v-model="item.value" type="text" :placeholder="item.valuePlaceholder" class="w-full rounded-lg border border-border bg-background px-2 py-1 text-xs" />
                                                <span v-else class="text-muted-foreground">-</span>
                                            </td>
                                            <td class="px-3 py-2">
                                                <div class="flex items-center justify-center gap-1">
                                                    <button
                                                        v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                                        :key="st"
                                                        type="button"
                                                        class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                        :class="item.status === st ? (st === 'OK' ? 'bg-emerald-600 text-white' : st === 'NOK' ? 'bg-rose-600 text-white' : 'bg-slate-600 text-white') : 'border border-border bg-background text-muted-foreground'"
                                                        @click="item.status = st"
                                                    >
                                                        {{ st }}
                                                    </button>
                                                </div>
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <input v-model="item.keterangan" type="text" placeholder="Keterangan..." class="w-full rounded-lg border border-border bg-background px-2.5 py-1 text-xs" />
                                            </td>
                                            <td class="px-3 py-1.5 text-center">
                                                <div v-if="itemPhotoPreviews[item.code]" class="inline-flex items-center gap-1">
                                                    <img :src="itemPhotoPreviews[item.code]" alt="Foto item" class="size-9 rounded-md border object-cover" />
                                                    <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-500/10" @click="removeItemPhoto(item.code)">
                                                        <Trash2 class="size-3.5" />
                                                    </button>
                                                </div>
                                                <button
                                                    v-else
                                                    type="button"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 bg-[#fb4f00]/[0.04] px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00] hover:text-white"
                                                    @click="openCameraForItem(item.code, `${item.code} ${item.label}`)"
                                                >
                                                    <Camera class="size-3" />
                                                    <span>Kamera</span>
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="grid gap-1">
                                <label class="text-xs font-semibold text-muted-foreground">Noted UPS / Inverter</label>
                                <textarea v-model="checklist.ups_note" rows="2" placeholder="Catatan tambahan UPS / Inverter..." class="rounded-xl border border-border bg-background px-3 py-2 text-xs"></textarea>
                            </div>
                        </div>

                        <!-- TAB 5: HASIL & PHOTO DOKUMENTASI TAMBAHAN -->
                        <div v-show="activeTab === 'summary'" class="space-y-4">
                            <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-3.5 py-2.5 text-xs text-emerald-700 dark:text-emerald-300">
                                Semua foto yang diunggah hanya dimasukkan ke <strong>Dokumen Word (.docx)</strong> pada langkah 6 dan <strong>tidak disimpan ke database</strong>.
                            </div>

                            <div class="grid gap-1.5">
                                <label class="text-xs font-semibold text-foreground">
                                    Ringkasan Hasil Kegiatan / Kondisi Site <span class="text-destructive">*</span>
                                </label>
                                <textarea
                                    v-model="form.result_summary"
                                    rows="4"
                                    required
                                    placeholder="Tuliskan ringkasan kondisi site, temuan, dan langkah perbaikan apabila ada yang NOK..."
                                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                                ></textarea>
                                <p v-if="form.errors.result_summary" class="text-xs text-destructive">
                                    {{ form.errors.result_summary }}
                                </p>
                            </div>

                            <div v-if="Object.keys(itemPhotoPreviews).length > 0" class="space-y-1.5">
                                <div class="text-xs font-semibold text-foreground">
                                    Foto dari Item Pengecekan ({{ Object.keys(itemPhotoPreviews).length }} foto)
                                </div>
                                <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                                    <div
                                        v-for="(src, code) in itemPhotoPreviews"
                                        :key="code"
                                        class="relative overflow-hidden rounded-lg border border-border bg-background"
                                    >
                                        <img :src="src" :alt="`Foto ${code}`" class="h-20 w-full object-cover" />
                                        <span class="absolute top-1 left-1 rounded bg-black/70 px-1.5 py-0.5 font-mono text-[9px] font-bold text-white">
                                            {{ code }}
                                        </span>
                                        <button
                                            type="button"
                                            class="absolute top-1 right-1 rounded-full bg-black/70 p-0.5 text-white hover:bg-rose-600"
                                            @click="removeItemPhoto(String(code))"
                                        >
                                            <Trash2 class="size-2.5" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-foreground">
                                        Photo Dokumentasi Tambahan (Opsional)
                                    </label>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#fb4f00] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#e04600]"
                                        @click="openCameraForItem('__extra__', 'Dokumentasi Tambahan')"
                                    >
                                        <Camera class="size-3.5" />
                                        <span>Ambil Foto Kamera / Conota</span>
                                    </button>
                                </div>
                                <label
                                    class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-border bg-muted/20 p-4 text-center transition-colors hover:border-[#fb4f00]/60 hover:bg-[#fb4f00]/[0.03]"
                                >
                                    <Upload class="size-5 text-[#fb4f00]" />
                                    <span class="text-xs font-semibold text-foreground">
                                        Atau pilih banyak foto sekaligus dari Galeri / folder Conota
                                    </span>
                                    <span class="text-[11px] text-muted-foreground">
                                        JPG, PNG, WEBP · foto hanya masuk ke dokumen Word (.docx)
                                    </span>
                                    <input type="file" accept="image/*" multiple class="hidden" @change="onPhotoChange" />
                                </label>
                                <p v-if="form.errors.photos" class="text-xs text-destructive">
                                    {{ form.errors.photos }}
                                </p>

                                <div v-if="photoPreviews.length > 0" class="grid grid-cols-2 gap-2.5 pt-2 sm:grid-cols-4">
                                    <div v-for="(src, idx) in photoPreviews" :key="src" class="group relative overflow-hidden rounded-xl border border-border bg-background">
                                        <img :src="src" alt="Preview dokumentasi" class="h-24 w-full object-cover" />
                                        <button type="button" class="absolute top-1.5 right-1.5 rounded-full bg-black/70 p-1 text-white hover:bg-rose-600" @click="removePhoto(idx)">
                                            <Trash2 class="size-3" />
                                        </button>
                                        <div class="truncate px-2 py-1 text-[10px] text-muted-foreground">
                                            {{ photoFiles[idx]?.name }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 6: PREVIEW & DOWNLOAD DOKUMEN WORD (.DOCX) -->
                        <div v-show="activeTab === 'word'" class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-blue-500/20 bg-blue-500/10 px-4 py-3">
                                <div class="text-xs text-blue-800 dark:text-blue-200">
                                    <div class="font-bold">Preview Berita Acara Dokumentasi Preventive (Format Word .docx)</div>
                                    <p class="mt-0.5 text-[11px]">
                                        Semua foto ({{ totalPhotosCount }} foto) disematkan langsung ke dokumen Word ini tanpa disimpan ke database. Unduh dokumen terlebih dahulu sebelum menyimpan selesai.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    :disabled="isGeneratingWord"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-blue-700 disabled:opacity-50"
                                    @click="downloadWordDocument"
                                >
                                    <Download class="size-3.5" />
                                    {{ isGeneratingWord ? 'Membuat Word...' : 'Download Word (.docx)' }}
                                </button>
                            </div>

                            <!-- Visual A4 Document Preview -->
                            <div class="mx-auto max-w-3xl rounded-xl border border-border bg-white p-6 text-slate-900 shadow-sm space-y-5">
                                <div class="text-center border-b border-slate-300 pb-3">
                                    <div class="text-base font-extrabold tracking-wide">BERITA ACARA</div>
                                    <div class="text-sm font-bold tracking-wide">DOKUMENTASI PREVENTIVE BSC/BTS</div>
                                </div>

                                <div class="text-xs space-y-2">
                                    <p>Telah melakukan kegiatan dengan detail sebagai berikut :</p>
                                    <table class="w-full text-xs">
                                        <tbody>
                                            <tr>
                                                <td class="w-48 py-0.5 font-semibold">Nama Site POP/BSC/BTS</td>
                                                <td class="w-3 py-0.5">:</td>
                                                <td class="py-0.5">{{ schedule.bts_nama }}</td>
                                            </tr>
                                            <tr>
                                                <td class="py-0.5 font-semibold">Alamat Site POP/BSC/BTS</td>
                                                <td class="py-0.5">:</td>
                                                <td class="py-0.5">{{ schedule.bts_alamat || '-' }}</td>
                                            </tr>
                                            <tr>
                                                <td class="py-0.5 font-semibold">Ket</td>
                                                <td class="py-0.5">:</td>
                                                <td class="py-0.5">REGULER PREVENTIVE</td>
                                            </tr>
                                            <tr>
                                                <td class="py-0.5 font-semibold">Kegiatan</td>
                                                <td class="py-0.5">:</td>
                                                <td class="py-0.5">PENGECEKAN KONDISI POP/BSC/BTS</td>
                                            </tr>
                                            <tr>
                                                <td class="py-0.5 font-semibold">Tanggal Mulai Pekerjaan</td>
                                                <td class="py-0.5">:</td>
                                                <td class="py-0.5">{{ schedule.started_at || todayFormatted }}</td>
                                            </tr>
                                            <tr>
                                                <td class="py-0.5 font-semibold">Tanggal Selesai Pekerjaan</td>
                                                <td class="py-0.5">:</td>
                                                <td class="py-0.5">{{ todayFormatted }}</td>
                                            </tr>
                                            <tr>
                                                <td class="py-0.5 font-semibold">Petugas BLiP</td>
                                                <td class="py-0.5">:</td>
                                                <td class="py-0.5">{{ officersText }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                    <p class="pt-1 leading-relaxed text-slate-700">
                                        Data dokumentasi ini selanjutnya akan digunakan sebagai acuan oleh pihak PT BLiP Integrator Provider untuk mengevaluasi secara teknis maupun administrasi atas site yang telah dikerjakan, berikut kami lampirkan dokumentasi pekerjaannya.
                                    </p>
                                </div>

                                <div class="text-xs font-extrabold uppercase tracking-wide text-slate-800">
                                    FOTO – FOTO YANG HARUS DILENGKAPI
                                </div>

                                <!-- Sections with 2-column Photo + Caption tables -->
                                <div v-for="sec in wordSections" :key="sec.title" class="space-y-2">
                                    <div>
                                        <div class="text-xs font-extrabold text-slate-900">{{ sec.title }}</div>
                                        <p class="text-[11px] italic text-slate-600">{{ sec.description }}</p>
                                    </div>

                                    <table class="w-full border-collapse border border-slate-300 text-xs">
                                        <tbody>
                                            <template v-for="(pair, pIdx) in pairItems(sec.items)" :key="pIdx">
                                                <!-- Baris Gambar -->
                                                <tr>
                                                    <td class="w-1/2 border border-slate-300 p-2 text-center align-middle">
                                                        <img
                                                            v-if="pair[0].previewUrl"
                                                            :src="pair[0].previewUrl"
                                                            :alt="pair[0].caption"
                                                            class="mx-auto max-h-40 rounded object-contain"
                                                        />
                                                        <div v-else class="py-8 text-[11px] italic text-slate-400">
                                                            (Belum ada foto)
                                                        </div>
                                                    </td>
                                                    <td class="w-1/2 border border-slate-300 p-2 text-center align-middle">
                                                        <template v-if="pair[1]">
                                                            <img
                                                                v-if="pair[1].previewUrl"
                                                                :src="pair[1].previewUrl"
                                                                :alt="pair[1].caption"
                                                                class="mx-auto max-h-40 rounded object-contain"
                                                            />
                                                            <div v-else class="py-8 text-[11px] italic text-slate-400">
                                                                (Belum ada foto)
                                                            </div>
                                                        </template>
                                                    </td>
                                                </tr>
                                                <!-- Baris Keterangan Nama Dokumentasi -->
                                                <tr class="bg-slate-100">
                                                    <td class="w-1/2 border border-slate-300 px-2 py-1.5 text-center">
                                                        <div class="font-bold text-slate-800">{{ pair[0].caption }}</div>
                                                        <div v-if="pair[0].detail" class="text-[10px] text-slate-600">
                                                            {{ pair[0].detail }}
                                                        </div>
                                                    </td>
                                                    <td class="w-1/2 border border-slate-300 px-2 py-1.5 text-center">
                                                        <template v-if="pair[1]">
                                                            <div class="font-bold text-slate-800">{{ pair[1].caption }}</div>
                                                            <div v-if="pair[1].detail" class="text-[10px] text-slate-600">
                                                                {{ pair[1].detail }}
                                                            </div>
                                                        </template>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>

                                    <p class="text-[11px] italic text-slate-700">
                                        *Catatan : {{ sec.note?.trim() || '-' }}
                                    </p>
                                </div>

                                <!-- Preview Pengesahan / Tanda Tangan -->
                                <div class="border-t border-slate-300 pt-4 space-y-2">
                                    <div class="text-xs font-extrabold uppercase tracking-wide text-slate-800">
                                        PENGESAHAN / TANDA TANGAN
                                    </div>
                                    <table class="w-full border-collapse border border-slate-300 text-xs">
                                        <tbody>
                                            <tr>
                                                <td class="w-1/2 border border-slate-300 p-3 text-center">
                                                    <div class="font-bold text-slate-800">Tim Teknis BLiP</div>
                                                    <div class="my-2 flex h-20 items-center justify-center">
                                                        <img
                                                            v-if="technicianSignature"
                                                            :src="technicianSignature"
                                                            alt="TTD Tim Teknis"
                                                            class="max-h-full max-w-full object-contain"
                                                        />
                                                        <span v-else class="text-[10px] italic text-slate-400">(Belum ditandatangani)</span>
                                                    </div>
                                                    <div class="font-bold text-slate-800">
                                                        ( {{ technicianSignerName || officersText || '..............................' }} )
                                                    </div>
                                                </td>
                                                <td class="w-1/2 border border-slate-300 p-3 text-center">
                                                    <div class="font-bold text-slate-800">Atasan</div>
                                                    <div class="my-2 flex h-20 items-center justify-center">
                                                        <span class="text-[10px] italic text-purple-600">(Ditandatangani saat Validasi Atasan)</span>
                                                    </div>
                                                    <div class="font-bold text-slate-800">
                                                        ( Menunggu Validasi Atasan )
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 7: TANDA TANGAN DIGITAL (STEP TERAKHIR) -->
                        <div v-show="activeTab === 'ttd'" class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3">
                                <div class="text-xs">
                                    <div class="font-bold text-foreground">Bubuhan Tanda Tangan Berita Acara Preventive BTS/BSC</div>
                                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                                        Bubuhkan tanda tangan Tim Teknis yang bertugas setelah memeriksa preview dokumen. Tanda tangan Atasan akan dibubuhkan oleh Coordinator / SPV / Manager pada tahap Validasi.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    :disabled="isGeneratingWord"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-blue-700 disabled:opacity-50"
                                    @click="downloadWordDocument"
                                >
                                    <Download class="size-3.5" />
                                    {{ isGeneratingWord ? 'Membuat Word...' : 'Download Word (.docx)' }}
                                </button>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <SignaturePad
                                    v-model="technicianSignature"
                                    v-model:signer-name="technicianSignerName"
                                    title="Tim Teknis BLiP"
                                    subtitle="Petugas yang memproses preventive"
                                    :signer-placeholder="officersText || 'Nama Tim Teknis'"
                                />
                                <div class="flex flex-col justify-center rounded-2xl border border-purple-500/30 bg-purple-500/5 p-5 text-center space-y-2">
                                    <div class="mx-auto inline-flex items-center gap-1.5 rounded-full bg-purple-500/15 px-3 py-1 text-[11px] font-bold text-purple-700 dark:text-purple-300">
                                        Tahap Validasi Atasan
                                    </div>
                                    <div class="text-sm font-bold text-foreground">Tanda Tangan Atasan</div>
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        Setelah laporan ini dikirim, notifikasi otomatis akan diteruskan ke <strong>Coordinator TS / SPV / Manager</strong> untuk proses validasi dan pembubuhan tanda tangan Atasan ke dalam dokumen Word (.docx).
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border/80 bg-muted/15 px-5 py-3">
                        <div class="flex flex-wrap items-center gap-2">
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
                                class="inline-flex items-center gap-1 rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-[#e04600] disabled:cursor-not-allowed disabled:opacity-40"
                                @click="nextStep"
                            >
                                <span>Next</span>
                                <ChevronRight class="size-3.5" />
                            </button>
                            <span class="hidden text-[11px] text-muted-foreground lg:inline">
                                Langkah {{ currentStepIndex + 1 }}/{{ STEPS.length }} · Foto: <strong class="text-foreground">{{ totalPhotosCount }}</strong> · PLN: <strong class="text-foreground">{{ checklist.pln_phase }}</strong>
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" class="rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-semibold hover:bg-muted" @click="emit('close')">
                                Batal
                            </button>
                            <button
                                type="button"
                                :disabled="isGeneratingWord"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-blue-600/30 bg-blue-600/10 px-3.5 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-600 hover:text-white dark:text-blue-300 disabled:opacity-50"
                                @click="downloadWordDocument"
                            >
                                <Download class="size-3.5" />
                                {{ isGeneratingWord ? 'Menyiapkan...' : 'Download .docx' }}
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing || !form.result_summary.trim()"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                            >
                                <CheckCircle2 class="size-3.5" />
                                {{ form.processing ? 'Mengirim...' : 'Kirim untuk Validasi' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Modal Kamera Real & Sinkron Conota -->
    <ConotaCameraModal
        :open="cameraOpen"
        :site-name="schedule?.bts_nama || '-'"
        :site-address="schedule?.bts_alamat || '-'"
        :item-label="cameraTargetLabel"
        :officers="officersText"
        :reference-code="schedule?.reference_code || '-'"
        @close="cameraOpen = false"
        @captured="onCameraCaptured"
    />
</template>
