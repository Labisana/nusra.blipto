<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Cable,
    Camera,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Download,
    FileText,
    Network,
    PenTool,
    Plus,
    Trash2,
    Upload,
    X,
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

export type InfraScheduleProp = {
    id: number;
    reference_code: string;
    segmen_id: string;
    nama_segmen: string;
    area_kota: string;
    klasifikasi: string;
    letak_kabel: string;
    jumlah_core: number;
    panjang_kabel: number;
    target_month: string;
    visit_sequence: number;
    monthly_quota: number;
    started_at: string | null;
    assigned_technician: { id: number; name: string; email: string } | null;
    team_technicians: { id: number; name: string; email: string }[];
    result_summary: string | null;
};

type CheckRow = {
    uid: string;
    code: string;
    baseCode: string;
    label: string;
    editable?: boolean;
    removable?: boolean;
    status: 'OK' | 'NOK' | 'NA';
    keterangan: string;
    file: File | null;
    preview: string | null;
};

const props = defineProps<{
    open: boolean;
    schedule: InfraScheduleProp | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const STEPS = ['cable', 'odc', 'jb', 'odp', 'slack', 'summary', 'word', 'ttd'] as const;
type InfraStep = (typeof STEPS)[number];
type CheckSectionKey = 'cable' | 'odc' | 'jb' | 'odp' | 'slack';

const activeTab = ref<InfraStep>('cable');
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
const submitting = ref(false);
const generatingWord = ref(false);
const errorMessage = ref('');

const hasOdc = ref(false);
const cableChecks = ref<CheckRow[]>([]);
const odcChecks = ref<CheckRow[]>([]);
const jbChecks = ref<CheckRow[]>([]);
const odpChecks = ref<CheckRow[]>([]);
const slackChecks = ref<CheckRow[]>([]);

const notesForm = reactive({
    cableNote: '',
    odcNote: '',
    jbNote: '',
    odpNote: '',
    slackNote: '',
    resultSummary: '',
});

const technicianSignature = ref<string | null>(null);
const technicianSignerName = ref('');
const supervisorSignature = ref<string | null>(null);
const supervisorSignerName = ref('');

function revokeChecks(list: CheckRow[]) {
    for (const item of list) {
        if (item.preview) URL.revokeObjectURL(item.preview);
    }
}

function getSectionList(section: CheckSectionKey): CheckRow[] {
    switch (section) {
        case 'cable':
            return cableChecks.value;
        case 'odc':
            return odcChecks.value;
        case 'jb':
            return jbChecks.value;
        case 'odp':
            return odpChecks.value;
        case 'slack':
            return slackChecks.value;
    }
}

const SECTION_META: Record<
    CheckSectionKey,
    { prefix: string; noteKey: keyof typeof notesForm; noteLabel: string; notePlaceholder: string; customLabelPrefix: string }
> = {
    cable: {
        prefix: '1',
        noteKey: 'cableNote',
        noteLabel: '*Catatan Jalur & Kabel FO:',
        notePlaceholder: 'Catatan kondisi jalur kabel, tiang, clamp, area rawan...',
        customLabelPrefix: 'Titik Jalur / Tiang FO',
    },
    odc: {
        prefix: '2',
        noteKey: 'odcNote',
        noteLabel: '*Catatan ODC:',
        notePlaceholder: 'Catatan kondisi box ODC, splitter, pelabelan...',
        customLabelPrefix: 'Titik ODC',
    },
    jb: {
        prefix: '3',
        noteKey: 'jbNote',
        noteLabel: '*Catatan Joint Box (JB):',
        notePlaceholder: 'Catatan kondisi Joint Box (JB) / closure, seal, tray splice...',
        customLabelPrefix: 'Titik Joint Box (JB)',
    },
    odp: {
        prefix: '4',
        noteKey: 'odpNote',
        noteLabel: '*Catatan ODP:',
        notePlaceholder: 'Catatan kondisi box ODP, splitter, redaman core (dBm)...',
        customLabelPrefix: 'Titik ODP',
    },
    slack: {
        prefix: '5',
        noteKey: 'slackNote',
        noteLabel: '*Catatan Slack:',
        notePlaceholder: 'Catatan kondisi slack / coil kabel FO, pengikat, gantungan...',
        customLabelPrefix: 'Titik Slack',
    },
};

function isCheckSection(tab: InfraStep): tab is CheckSectionKey {
    return tab === 'cable' || tab === 'odc' || tab === 'jb' || tab === 'odp' || tab === 'slack';
}

function resetState() {
    revokeChecks(cableChecks.value);
    revokeChecks(odcChecks.value);
    revokeChecks(jbChecks.value);
    revokeChecks(odpChecks.value);
    revokeChecks(slackChecks.value);

    hasOdc.value = false;

    cableChecks.value = [];

    odcChecks.value = [
        { uid: '2.1', code: '2.1', baseCode: '2.1', label: 'Kondisi Box ODC & Pelabelan', status: 'OK', keterangan: '', file: null, preview: null },
        { uid: '2.2', code: '2.2', baseCode: '2.2', label: 'Kondisi Splitter, Patch Cord & Kebersihan ODC', status: 'OK', keterangan: '', file: null, preview: null },
    ];

    jbChecks.value = [];
    odpChecks.value = [];
    slackChecks.value = [];

    notesForm.cableNote = '';
    notesForm.odcNote = '';
    notesForm.jbNote = '';
    notesForm.odpNote = '';
    notesForm.slackNote = '';
    notesForm.resultSummary = props.schedule?.result_summary || '';
    technicianSignature.value = null;
    technicianSignerName.value = officersText.value !== '-' ? officersText.value : '';
    supervisorSignature.value = null;
    supervisorSignerName.value = '';
    activeTab.value = 'cable';
    errorMessage.value = '';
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
    return names.join(', ') || '-';
});

const todayFormatted = computed(() =>
    new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }).format(new Date()),
);

watch(
    () => [props.open, props.schedule?.id],
    ([isOpen]) => {
        if (isOpen) resetState();
    },
    { immediate: true },
);

// Conota Camera Integration
const showCamera = ref(false);
const cameraTarget = ref<CheckRow | null>(null);

function openCamera(row: CheckRow) {
    cameraTarget.value = row;
    showCamera.value = true;
}

function onCameraCaptured(file: File) {
    if (cameraTarget.value) {
        if (cameraTarget.value.preview) URL.revokeObjectURL(cameraTarget.value.preview);
        cameraTarget.value.file = file;
        cameraTarget.value.preview = URL.createObjectURL(file);
    }
    showCamera.value = false;
    cameraTarget.value = null;
}

function onFilePicked(row: CheckRow, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    if (row.preview) URL.revokeObjectURL(row.preview);
    row.file = file;
    row.preview = URL.createObjectURL(file);
    input.value = '';
}

function removePhoto(row: CheckRow) {
    if (row.preview) URL.revokeObjectURL(row.preview);
    row.file = null;
    row.preview = null;
}

function duplicateCheckItem(section: CheckSectionKey, row: CheckRow) {
    const list = getSectionList(section);
    const sameBase = list.filter((r) => r.baseCode === row.baseCode);
    const nextNum = sameBase.length + 1;
    const baseLabel = row.label.replace(/\s+#\d+$/, '');

    // Sisipkan tepat setelah item terakhir dengan baseCode yang sama agar terkelompok rapi
    let insertIdx = list.length;
    for (let i = list.length - 1; i >= 0; i--) {
        if (list[i].baseCode === row.baseCode) {
            insertIdx = i + 1;
            break;
        }
    }

    list.splice(insertIdx, 0, {
        uid: `${row.baseCode}_${Date.now()}_${Math.random().toString(36).slice(2, 6)}`,
        code: `${row.baseCode}.${nextNum}`,
        baseCode: row.baseCode,
        label: `${baseLabel} #${nextNum}`,
        editable: true,
        removable: true,
        status: 'OK',
        keterangan: '',
        file: null,
        preview: null,
    });
}

function addCustomCheckItem(section: CheckSectionKey) {
    const list = getSectionList(section);
    const meta = SECTION_META[section];
    const nextIdx = list.length + 1;
    list.push({
        uid: `custom_${meta.prefix}_${Date.now()}_${Math.random().toString(36).slice(2, 5)}`,
        code: `${meta.prefix}.${nextIdx}`,
        baseCode: `${meta.prefix}.${nextIdx}`,
        label: `${meta.customLabelPrefix} #${nextIdx}`,
        editable: true,
        removable: true,
        status: 'OK',
        keterangan: '',
        file: null,
        preview: null,
    });
}

function onMultipleFilesPicked(section: CheckSectionKey, event: Event) {
    const input = event.target as HTMLInputElement;
    const files = input.files;
    if (!files || files.length === 0) return;

    const list = getSectionList(section);
    const meta = SECTION_META[section];
    const baseTime = Date.now();

    Array.from(files).forEach((file, idx) => {
        const nextNum = list.length + 1;
        list.push({
            uid: `multi_${meta.prefix}_${baseTime}_${idx}_${Math.random().toString(36).slice(2, 6)}`,
            code: `${meta.prefix}.${nextNum}`,
            baseCode: `${meta.prefix}.${nextNum}`,
            label: `${meta.customLabelPrefix} #${nextNum}`,
            editable: true,
            removable: true,
            status: 'OK',
            keterangan: '',
            file,
            preview: URL.createObjectURL(file),
        });
    });

    input.value = '';
}

function removeCheckItem(section: CheckSectionKey, uid: string) {
    const list = getSectionList(section);
    const idx = list.findIndex((r) => r.uid === uid);
    if (idx === -1) return;
    if (list[idx].preview) URL.revokeObjectURL(list[idx].preview!);
    list.splice(idx, 1);
}

const totalPhotos = computed(() =>
    [
        ...cableChecks.value,
        ...(hasOdc.value ? odcChecks.value : []),
        ...jbChecks.value,
        ...odpChecks.value,
        ...slackChecks.value,
    ].filter((r) => r.file !== null).length,
);

const wordSections = computed<DocSectionInput[]>(() => {
    const toEntries = (rows: CheckRow[]): DocPhotoEntry[] =>
        rows.map((r) => ({
            caption: `${r.code} ${r.label}`,
            detail: `Status: ${r.status}${r.keterangan ? ` · ${r.keterangan}` : ''}`,
            file: r.file,
            previewUrl: r.preview,
        }));

    const sections: DocSectionInput[] = [
        {
            title: '1. PENGECEKAN JALUR & KABEL FIBER OPTIK',
            description: '*Pengecekan kondisi fisik kabel FO, tiang, clamp, dan area rawan pada segmen infrastruktur.',
            items: toEntries(cableChecks.value),
            note: notesForm.cableNote,
        },
    ];

    if (hasOdc.value) {
        sections.push({
            title: '2. PENGECEKAN ODC (OPTICAL DISTRIBUTION CABINET)',
            description: '*Pengecekan kondisi box ODC, splitter, patch cord, pelabelan, dan kebersihan ODC.',
            items: toEntries(odcChecks.value),
            note: notesForm.odcNote,
        });
    }

    sections.push(
        {
            title: `${hasOdc.value ? '3' : '2'}. PENGECEKAN JOINT BOX (JB) / CLOSURE`,
            description: '*Pengecekan kondisi Joint Box (JB), seal, tray splice, dan pelabelan.',
            items: toEntries(jbChecks.value),
            note: notesForm.jbNote,
        },
        {
            title: `${hasOdc.value ? '4' : '3'}. PENGECEKAN ODP & REDAMAN OPTIK`,
            description: '*Pengecekan kondisi box ODP, splitter, dan pengukuran redaman core (dBm).',
            items: toEntries(odpChecks.value),
            note: notesForm.odpNote,
        },
        {
            title: `${hasOdc.value ? '5' : '4'}. PENGECEKAN SLACK / COIL KABEL FO`,
            description: '*Pengecekan kondisi slack / coil kabel FO, pengikat, dan posisi gantungan.',
            items: toEntries(slackChecks.value),
            note: notesForm.slackNote,
        },
    );

    return sections;
});

async function downloadWord() {
    if (!props.schedule || generatingWord.value) return;
    generatingWord.value = true;
    errorMessage.value = '';
    try {
        const blob = await generatePreventiveWordBlob(
            {
                referenceCode: props.schedule.reference_code,
                documentSubtitle: 'DOKUMENTASI PREVENTIVE INFRA FO',
                siteNameLabel: 'Segmen Infra',
                siteAddressLabel: 'Area / Lokasi Segmen',
                activityLabel: 'PATROLI INFRA FO',
                customerSignatureTitle: 'Atasan',
                siteName: `${props.schedule.segmen_id} — ${props.schedule.nama_segmen}`,
                siteAddress: `${props.schedule.area_kota || '-'} (${props.schedule.klasifikasi} · ${props.schedule.letak_kabel} · ${props.schedule.jumlah_core} Core)`,
                startedAt: props.schedule.started_at || todayFormatted.value,
                finishedAt: todayFormatted.value,
                officers: officersText.value,
                summary: notesForm.resultSummary,
                technicianSignatureDataUrl: technicianSignature.value,
                technicianSignerName: technicianSignerName.value || officersText.value,
                customerSignatureDataUrl: supervisorSignature.value,
                customerSignerName: supervisorSignerName.value,
            },
            wordSections.value,
        );
        const safeSeg = props.schedule.segmen_id.replace(/[^a-zA-Z0-9_-]+/g, '_');
        triggerDownloadBlob(blob, `Berita_Acara_Preventive_Infra_${safeSeg}_${props.schedule.reference_code}.docx`);
    } catch {
        errorMessage.value = 'Gagal membuat dokumen Word (.docx). Silakan coba lagi.';
    } finally {
        generatingWord.value = false;
    }
}

async function submitReport() {
    if (!props.schedule) return;
    errorMessage.value = '';

    if (!notesForm.resultSummary.trim()) {
        errorMessage.value = 'Ringkasan hasil Preventive Infra wajib diisi (Step 6).';
        activeTab.value = 'summary';
        return;
    }

    const mapChecks = (rows: CheckRow[]) =>
        rows.map((r) => ({ code: r.code, label: r.label, status: r.status, keterangan: r.keterangan }));

    const payload = {
        has_odc: hasOdc.value,
        cable_checks: mapChecks(cableChecks.value),
        odc_checks: hasOdc.value ? mapChecks(odcChecks.value) : [],
        jb_checks: mapChecks(jbChecks.value),
        odp_checks: mapChecks(odpChecks.value),
        slack_checks: mapChecks(slackChecks.value),
        cable_note: notesForm.cableNote,
        odc_note: hasOdc.value ? notesForm.odcNote : '',
        jb_note: notesForm.jbNote,
        odp_note: notesForm.odpNote,
        slack_note: notesForm.slackNote,
        photo_count_in_word: totalPhotos.value,
        signatures: {
            technician_name: technicianSignerName.value || officersText.value,
            technician_signed: Boolean(technicianSignature.value),
            customer_name: supervisorSignerName.value,
            customer_signed: Boolean(supervisorSignature.value),
        },
    };

    submitting.value = true;

    let docxFile: File | null = null;
    try {
        const blob = await generatePreventiveWordBlob(
            {
                referenceCode: props.schedule.reference_code,
                documentSubtitle: 'DOKUMENTASI PREVENTIVE INFRA FO',
                siteNameLabel: 'Segmen Infra',
                siteAddressLabel: 'Area / Lokasi Segmen',
                activityLabel: 'PATROLI INFRA FO',
                customerSignatureTitle: 'Atasan',
                siteName: `${props.schedule.segmen_id} — ${props.schedule.nama_segmen}`,
                siteAddress: `${props.schedule.area_kota || '-'} (${props.schedule.klasifikasi} · ${props.schedule.letak_kabel} · ${props.schedule.jumlah_core} Core)`,
                startedAt: props.schedule.started_at || todayFormatted.value,
                finishedAt: todayFormatted.value,
                officers: officersText.value,
                summary: notesForm.resultSummary,
                technicianSignatureDataUrl: technicianSignature.value,
                technicianSignerName: technicianSignerName.value || officersText.value,
                customerSignatureDataUrl: supervisorSignature.value,
                customerSignerName: supervisorSignerName.value,
            },
            wordSections.value,
        );
        const safeSeg = props.schedule.segmen_id.replace(/[^a-zA-Z0-9_-]+/g, '_');
        docxFile = new File([blob], `Berita_Acara_Preventive_Infra_${safeSeg}_${props.schedule.reference_code}.docx`, {
            type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        });
    } catch {
        docxFile = null;
    }

    router.post(
        `/work-orders/infra-preventive/${props.schedule.id}/complete`,
        {
            result_summary: notesForm.resultSummary.trim(),
            checklist_data: JSON.stringify(payload),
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
                errorMessage.value = Object.values(errors)[0] || 'Gagal menyimpan laporan Preventive Infra.';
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
            <!-- Header -->
            <div class="flex items-start justify-between gap-3 border-b border-border px-5 py-3.5">
                <div class="min-w-0">
                    <h2 class="truncate text-sm font-bold text-foreground sm:text-base">
                        Laporan Preventive Infra — {{ schedule.segmen_id }} ({{ schedule.nama_segmen }})
                    </h2>
                    <p class="truncate text-[11px] text-muted-foreground">
                        {{ schedule.reference_code }} · {{ schedule.klasifikasi }} · {{ schedule.letak_kabel }} · Visit #{{ schedule.visit_sequence }}/{{ schedule.monthly_quota }} ({{ schedule.target_month }})
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-muted-foreground hover:bg-muted"
                    @click="emit('close')"
                >
                    <X class="size-5" />
                </button>
            </div>

            <!-- Tabs -->
            <div class="flex flex-wrap items-center gap-1.5 border-b border-border bg-muted/25 px-4 py-2.5 text-xs">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'cable' ? 'bg-[#fb4f00] text-white' : 'border border-border bg-background text-muted-foreground'"
                    @click="activeTab = 'cable'"
                >
                    <Cable class="size-3.5" />
                    <span>1. Jalur &amp; Kabel FO</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'odc' ? 'bg-[#fb4f00] text-white' : 'border border-border bg-background text-muted-foreground'"
                    @click="activeTab = 'odc'"
                >
                    <Network class="size-3.5" />
                    <span>2. ODC{{ hasOdc ? '' : ' (Opsional)' }}</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'jb' ? 'bg-[#fb4f00] text-white' : 'border border-border bg-background text-muted-foreground'"
                    @click="activeTab = 'jb'"
                >
                    <Network class="size-3.5" />
                    <span>3. JB</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'odp' ? 'bg-[#fb4f00] text-white' : 'border border-border bg-background text-muted-foreground'"
                    @click="activeTab = 'odp'"
                >
                    <Network class="size-3.5" />
                    <span>4. ODP</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'slack' ? 'bg-[#fb4f00] text-white' : 'border border-border bg-background text-muted-foreground'"
                    @click="activeTab = 'slack'"
                >
                    <Cable class="size-3.5" />
                    <span>5. Slack</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'summary' ? 'bg-[#fb4f00] text-white' : 'border border-border bg-background text-muted-foreground'"
                    @click="activeTab = 'summary'"
                >
                    <FileText class="size-3.5" />
                    <span>6. Ringkasan Hasil</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'word' ? 'bg-sky-600 text-white' : 'border border-sky-500/40 bg-sky-500/10 text-sky-700 dark:text-sky-300'"
                    @click="activeTab = 'word'"
                >
                    <FileText class="size-3.5" />
                    <span>7. Preview Dokumen ({{ totalPhotos }} Foto)</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 font-semibold"
                    :class="activeTab === 'ttd' ? 'bg-emerald-600 text-white' : 'border border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'"
                    @click="activeTab = 'ttd'"
                >
                    <PenTool class="size-3.5" />
                    <span>8. Tanda Tangan</span>
                </button>
            </div>

            <div
                v-if="errorMessage"
                class="border-b border-rose-500/30 bg-rose-500/10 px-5 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
            >
                {{ errorMessage }}
            </div>

            <!-- Content -->
            <div class="flex-1 overflow-y-auto p-4 sm:p-5 text-xs space-y-4">
                <template v-if="isCheckSection(activeTab)">
                    <!-- Opsi Ada ODC (khusus tab 2. ODC) -->
                    <div
                        v-if="activeTab === 'odc'"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-muted/20 p-3"
                    >
                        <div>
                            <h3 class="font-bold text-foreground">2. PENGECEKAN ODC (OPSIONAL)</h3>
                            <p class="text-[11px] text-muted-foreground">
                                Centang jika pada segmen infrastruktur ini terdapat perangkat ODC. Jika tidak ada, bagian ODC otomatis dilewati dari dokumen Word.
                            </p>
                        </div>
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-border bg-background px-3 py-1.5 font-bold">
                            <input v-model="hasOdc" type="checkbox" class="size-4 accent-[#fb4f00]" />
                            <span>Ada ODC di Segmen Ini</span>
                        </label>
                    </div>

                    <div
                        v-if="activeTab === 'odc' && !hasOdc"
                        class="rounded-xl border border-dashed border-border p-8 text-center text-muted-foreground"
                    >
                        Tidak ada ODC pada segmen ini (otomatis disembunyikan dari dokumen Word). Klik <strong>Next</strong> untuk melanjutkan ke <strong>3. JB</strong>.
                    </div>

                    <template v-else>
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border/70 bg-muted/20 px-3 py-2">
                            <span class="text-[11px] text-muted-foreground">
                                Upload beberapa foto sekaligus atau tambahkan item pengecekan satu per satu.
                            </span>
                            <div class="flex flex-wrap items-center gap-2">
                                <label
                                    v-if="activeTab !== 'odc'"
                                    class="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3 py-1.5 text-[11px] font-bold text-white shadow-xs hover:bg-sky-500"
                                >
                                    <Upload class="size-3.5" />
                                    <span>Upload Multiple Foto</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        multiple
                                        class="hidden"
                                        @change="onMultipleFilesPicked(activeTab, $event)"
                                    />
                                </label>
                                <button
                                    type="button"
                                    class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-[#fb4f00] px-3 py-1.5 text-[11px] font-bold text-white shadow-xs hover:bg-[#e04600] transition-colors"
                                    @click="addCustomCheckItem(activeTab)"
                                >
                                    <Plus class="size-3.5" />
                                    <span>Tambah Item Baru</span>
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="getSectionList(activeTab).length === 0"
                            class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border bg-muted/15 p-8 text-center"
                        >
                            <p class="text-xs text-muted-foreground">
                                Belum ada dokumentasi <strong>{{ SECTION_META[activeTab].customLabelPrefix }}</strong>. Pilih beberapa foto sekaligus atau tambahkan item satu per satu.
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
                                        @change="onMultipleFilesPicked(activeTab, $event)"
                                    />
                                </label>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-3.5 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                    @click="addCustomCheckItem(activeTab)"
                                >
                                    <Plus class="size-3.5" />
                                    <span>Tambah Item Manual</span>
                                </button>
                            </div>
                        </div>

                        <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div
                                v-for="row in getSectionList(activeTab)"
                                :key="row.uid"
                                class="rounded-xl border border-border bg-background p-3 space-y-2"
                            >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div v-if="row.editable" class="flex items-center gap-1.5">
                                        <span class="shrink-0 font-mono text-[11px] font-bold text-[#fb4f00]">{{ row.code }}</span>
                                        <input
                                            v-model="row.label"
                                            type="text"
                                            class="w-full rounded border border-border bg-muted/30 px-2 py-0.5 text-xs font-bold focus:border-[#fb4f00] focus:outline-none"
                                        />
                                    </div>
                                    <span v-else class="font-bold text-foreground">{{ row.code }} {{ row.label }}</span>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <button
                                        v-for="st in (['OK', 'NOK', 'NA'] as const)"
                                        :key="st"
                                        type="button"
                                        class="rounded px-2 py-0.5 text-[10px] font-bold"
                                        :class="
                                            row.status === st
                                                ? st === 'OK'
                                                    ? 'bg-emerald-600 text-white'
                                                    : st === 'NOK'
                                                      ? 'bg-rose-600 text-white'
                                                      : 'bg-slate-600 text-white'
                                                : 'border border-border bg-muted/40 text-muted-foreground'
                                        "
                                        @click="row.status = st"
                                    >
                                        {{ st }}
                                    </button>
                                    <button
                                        v-if="row.removable"
                                        type="button"
                                        class="ml-0.5 rounded p-1 text-rose-500 hover:bg-rose-500/10"
                                        title="Hapus item tambahan ini"
                                        @click="removeCheckItem(activeTab, row.uid)"
                                    >
                                        <X class="size-3.5" />
                                    </button>
                                </div>
                            </div>

                            <input
                                v-model="row.keterangan"
                                type="text"
                                placeholder="Keterangan / temuan / nilai redaman..."
                                class="w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs focus:border-[#fb4f00] focus:outline-none"
                            />

                            <div v-if="row.preview" class="relative overflow-hidden rounded-lg border border-border bg-muted/30">
                                <img :src="row.preview" :alt="row.label" class="h-36 w-full object-contain bg-black/5" />
                                <button
                                    type="button"
                                    class="absolute top-2 right-2 rounded-lg bg-rose-600 p-1.5 text-white shadow hover:bg-rose-700"
                                    @click="removePhoto(row)"
                                >
                                    <Trash2 class="size-3.5" />
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg bg-[#fb4f00] px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-[#e04600]"
                                        @click="openCamera(row)"
                                    >
                                        <Camera class="size-3.5" />
                                        Kamera Conota
                                    </button>
                                    <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-muted/40 px-2.5 py-1.5 text-[11px] font-semibold hover:bg-muted">
                                        <Upload class="size-3.5" />
                                        Galeri / File
                                        <input type="file" accept="image/*" class="hidden" @change="onFilePicked(row, $event)" />
                                    </label>
                                </div>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-dashed border-[#fb4f00]/50 px-2 py-1 text-[10px] font-bold text-[#fb4f00] hover:bg-[#fb4f00]/10"
                                    title="Tambah titik lain untuk jenis pengecekan ini"
                                    @click="duplicateCheckItem(activeTab, row)"
                                >
                                    <Plus class="size-3" />
                                    <span>Tambah</span>
                                </button>
                            </div>
                        </div>
                    </div>

                        <div>
                            <label class="font-semibold text-foreground">
                                {{ SECTION_META[activeTab].noteLabel }}
                            </label>
                            <textarea
                                v-model="notesForm[SECTION_META[activeTab].noteKey]"
                                rows="2"
                                :placeholder="SECTION_META[activeTab].notePlaceholder"
                                class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>
                    </template>
                </template>

                <template v-else-if="activeTab === 'summary'">
                    <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/[0.06] p-4 space-y-2">
                        <label class="font-bold text-foreground">Ringkasan Hasil Preventive Infra *</label>
                        <textarea
                            v-model="notesForm.resultSummary"
                            rows="4"
                            required
                            placeholder="Tuliskan ringkasan kondisi segmen FO, temuan lapangan, dan perbaikan yang dilakukan..."
                            class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        ></textarea>
                    </div>
                </template>

                <template v-else-if="activeTab === 'word'">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-sky-500/30 bg-sky-500/10 p-3">
                        <div>
                            <div class="font-bold text-foreground">
                                Preview Berita Acara Preventive Infra (.docx)
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                Total <strong>{{ totalPhotos }} foto</strong> &amp; tanda tangan siap diunduh ke Word (.docx) tanpa disimpan ke database.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white hover:bg-sky-700 disabled:opacity-50"
                            :disabled="generatingWord"
                            @click="downloadWord"
                        >
                            <Download class="size-4" />
                            <span>{{ generatingWord ? 'Membuat Word...' : 'Download Word (.docx)' }}</span>
                        </button>
                    </div>

                    <div class="rounded-xl border border-border bg-white p-5 text-slate-900 space-y-4">
                        <div class="text-center border-b pb-3">
                            <div class="text-sm font-black">BERITA ACARA PREVENTIVE INFRASTRUKTUR FO</div>
                            <div class="text-xs font-semibold text-slate-600">{{ schedule.segmen_id }} — {{ schedule.nama_segmen }}</div>
                        </div>

                        <div v-for="sec in wordSections" :key="sec.title" class="space-y-2">
                            <div class="font-bold text-xs">{{ sec.title }}</div>
                            <div class="grid grid-cols-2 gap-2">
                                <div v-for="item in sec.items" :key="item.caption" class="rounded border border-slate-300 overflow-hidden">
                                    <div class="flex h-28 items-center justify-center bg-slate-50 p-1">
                                        <img v-if="item.previewUrl" :src="item.previewUrl" :alt="item.caption" class="max-h-full max-w-full object-contain" />
                                        <span v-else class="text-[10px] italic text-slate-400">(Belum ada foto)</span>
                                    </div>
                                    <div class="border-t bg-slate-100 px-2 py-1 text-center text-[10px]">
                                        <div class="font-bold">{{ item.caption }}</div>
                                        <div class="text-slate-600">{{ item.detail }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="border-t pt-3">
                            <div class="font-bold text-xs mb-2">PENGESAHAN / TANDA TANGAN</div>
                            <div class="grid grid-cols-2 gap-3 text-center">
                                <div class="rounded border border-slate-300 p-2">
                                    <div class="font-bold">Tim Teknis BLiP</div>
                                    <div class="my-2 flex h-16 items-center justify-center">
                                        <img v-if="technicianSignature" :src="technicianSignature" alt="TTD Tim Teknis" class="max-h-full object-contain" />
                                        <span v-else class="text-[10px] italic text-slate-400">(Belum TTD)</span>
                                    </div>
                                    <div class="font-bold">( {{ technicianSignerName || officersText || '..............' }} )</div>
                                </div>
                                <div class="rounded border border-slate-300 p-2">
                                    <div class="font-bold">Atasan</div>
                                    <div class="my-2 flex h-16 items-center justify-center">
                                        <span class="text-[10px] italic text-purple-600">(Ditandatangani saat Validasi Atasan)</span>
                                    </div>
                                    <div class="font-bold">( Menunggu Validasi Atasan )</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- STEP TERAKHIR: TANDA TANGAN -->
                <template v-else-if="activeTab === 'ttd'">
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3.5">
                            <div>
                                <div class="font-bold text-foreground">Bubuhan Tanda Tangan Berita Acara Preventive Infra</div>
                                <p class="text-[11px] text-muted-foreground">
                                    Bubuhkan tanda tangan Tim Teknis setelah memeriksa preview dokumen. Tanda tangan Atasan akan dibubuhkan oleh Coordinator / SPV / Manager pada tahap Validasi.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-sky-700 disabled:opacity-50"
                                :disabled="generatingWord"
                                @click="downloadWord"
                            >
                                <Download class="size-3.5" />
                                <span>{{ generatingWord ? 'Membuat Word...' : 'Download Word (.docx)' }}</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <SignaturePad
                                v-model="technicianSignature"
                                v-model:signer-name="technicianSignerName"
                                title="Tim Teknis BLiP"
                                subtitle="Petugas yang memproses Preventive Infra"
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
                </template>
            </div>

            <!-- Footer -->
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
                        Langkah {{ currentStepIndex + 1 }}/{{ STEPS.length }} · Foto: <strong class="text-foreground">{{ totalPhotos }}</strong>
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="rounded-xl border border-border bg-background px-3.5 py-2 font-semibold text-muted-foreground hover:bg-muted" @click="emit('close')">
                        Batal
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-sky-600 bg-sky-600/10 px-3.5 py-2 font-bold text-sky-700 hover:bg-sky-600 hover:text-white dark:text-sky-300"
                        :disabled="generatingWord"
                        @click="downloadWord"
                    >
                        <Download class="size-3.5" />
                        Download Word
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 font-bold text-white shadow-xs hover:bg-emerald-700 disabled:opacity-50"
                        :disabled="submitting"
                        @click="submitReport"
                    >
                        <CheckCircle2 class="size-3.5" />
                        {{ submitting ? 'Mengirim...' : 'Kirim untuk Validasi' }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <ConotaCameraModal
        :open="showCamera"
        :site-name="schedule ? `${schedule.segmen_id} - ${schedule.nama_segmen}` : ''"
        :site-address="schedule?.area_kota || ''"
        :item-label="cameraTarget?.label || 'Preventive Infra'"
        :officers="officersText"
        :reference-code="schedule?.reference_code || ''"
        @close="showCamera = false"
        @captured="onCameraCaptured"
    />
</template>
