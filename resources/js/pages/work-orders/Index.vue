<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    Calendar,
    CalendarClock,
    Camera,
    CheckCircle2,
    ClipboardList,
    Clock,
    ExternalLink,
    FileDown,
    MapPin,
    Package,
    Phone,
    Plus,
    Radio,
    RefreshCw,
    Search,
    ShieldAlert,
    ShieldCheck,
    Trash2,
    Unplug,
    User,
    UserCheck,
    Users,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import RequestVisitReportModal from '@/components/RequestVisitReportModal.vue';
import { useRole } from '@/composables/useRole';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Pelanggan', href: '/pelanggan' },
            { title: 'Work Order', href: '/work-orders' },
        ],
    },
});

type Customer = {
    id: number;
    nama_pelanggan: string;
    cid: string | null;
    tipe_pelanggan: string;
    lastmile?: string | null;
    alamat: string | null;
    koordinat?: string | null;
    kontak: string | null;
    status: string;
};

type Technician = {
    id: number;
    name: string;
    email: string;
    active_tasks_count?: number;
};

type ItemOption = {
    id: number;
    name: string;
    type: 'serial' | 'non_serial';
    remaining: number;
    unit: string;
    available_serial_numbers?: { id: number; serial_number: string }[];
};

type MaterialLine = {
    item_id: number | '';
    item_name: string;
    quantity: number;
    serial_numbers: string[];
};

type NetworkDetails = {
    bts_bsc_id?: number | null;
    jenis_router?: string | null;
    onu_ont?: string | null;
    odp?: string | null;
    pon_port?: string | null;
    radio_station?: string | null;
    ap_sektor?: string | null;
};

type InstallationReport = {
    id: number;
    submitted_by: number;
    submitter?: { id: number; name: string };
    submitted_at: string;
    actual_finished_at: string | null;
    technical_summary: string | null;
    attachments: string[] | null;
    materials: MaterialLine[] | null;
    network_details?: NetworkDetails | null;
    verification_status: 'PENDING' | 'APPROVED' | 'REJECTED';
    verification_notes: string | null;
    verified_by?: { id: number; name: string };
    verified_at: string | null;
};

type WarehouseItem = {
    transaction_id: number;
    reference: string;
    item_id: number;
    item_name: string;
    item_type: 'serial' | 'non_serial';
    quantity: number;
    serial_numbers: string[];
};

type WorkOrderRow = {
    id: number;
    wo_number: string;
    type?: string;
    is_dismantle?: boolean;
    is_request_visit?: boolean;
    docx_url?: string | null;
    customer_id: number;
    customer: Customer;
    assigned_technician_id: number | null;
    assigned_technician?: Technician | null;
    team_technician_ids?: number[] | null;
    team_technicians?: { id: number; name: string; email: string }[];
    scheduled_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    continuation_reason?: string | null;
    continuation_scheduled_at?: string | null;
    continuation_acknowledged_by?: any;
    continuation_acknowledged_at?: string | null;
    status: string;
    notes: string | null;
    created_at: string;
    creator?: { id: number; name: string };
    latest_installation_report?: InstallationReport | null;
    stock_transactions?: any[];
    warehouse_outgoing_items?: WarehouseItem[];
    has_outgoing_stock?: boolean;
    warehouse_incoming_items?: WarehouseItem[];
    has_incoming_stock?: boolean;
};

const props = defineProps<{
    workOrders: {
        data: WorkOrderRow[];
        links: any[];
        total: number;
        current_page: number;
        last_page: number;
    };
    stats: {
        total: number;
        pending_schedule: number;
        scheduled: number;
        in_progress: number;
        pending_continuation?: number;
        waiting_verification: number;
        completed: number;
        instalasi_count?: number;
        dismantle_count?: number;
        request_visit_count?: number;
        my_tasks_count: number;
    };
    technicians: Technician[];
    customers: Customer[];
    items: ItemOption[];
    btsOptions: { id: number; nama: string; status: string }[];
    statuses: { value: string; label: string }[];
    types?: { value: string; label: string }[];
    currentType?: string | null;
    filters: {
        type?: string | null;
        status: string | null;
        technician_id: number | null;
        q: string;
        my_tasks: boolean;
    };
}>();

const { user, isTeknisi, canManage, canApprove, canSchedule } = useRole();

// Search & Filter state
const search = ref(props.filters.q ?? '');
const currentType = ref(props.filters.type ?? (props.currentType ?? ''));
const selectedStatus = ref(props.filters.status ?? '');
const selectedTech = ref(props.filters.technician_id ? String(props.filters.technician_id) : '');
const myTasks = ref(props.filters.my_tasks);

function applyFilters() {
    router.get(
        '/work-orders',
        {
            type: currentType.value || undefined,
            q: search.value || undefined,
            status: selectedStatus.value || undefined,
            technician_id: selectedTech.value || undefined,
            my_tasks: myTasks.value ? true : undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function resetFilters() {
    search.value = '';
    currentType.value = '';
    selectedStatus.value = '';
    selectedTech.value = '';
    myTasks.value = false;
    applyFilters();
}

// -------------------------------------------------------------
// Modals State
// -------------------------------------------------------------
const showScheduleModal = ref(false);
const activeWoForSchedule = ref<WorkOrderRow | null>(null);
const scheduleForm = useForm({
    assigned_technician_id: '' as number | '',
    team_technician_ids: [] as number[],
    scheduled_at: '',
    notes: '',
});

const availableTeamTechnicians = computed(() => {
    const leadId = Number(scheduleForm.assigned_technician_id);
    return props.technicians.filter((t) => t.id !== leadId);
});

function toggleTeamTechnician(id: number) {
    const index = scheduleForm.team_technician_ids.indexOf(id);
    if (index === -1) {
        scheduleForm.team_technician_ids.push(id);
    } else {
        scheduleForm.team_technician_ids.splice(index, 1);
    }
}

function openScheduleModal(wo: WorkOrderRow) {
    activeWoForSchedule.value = wo;
    scheduleForm.assigned_technician_id = wo.assigned_technician_id ?? '';
    scheduleForm.team_technician_ids = wo.team_technician_ids ? [...wo.team_technician_ids] : [];
    scheduleForm.scheduled_at = wo.scheduled_at ? wo.scheduled_at.slice(0, 16) : new Date().toISOString().slice(0, 16);
    scheduleForm.notes = wo.notes ?? '';
    showScheduleModal.value = true;
}

function submitSchedule() {
    if (!activeWoForSchedule.value) return;
    scheduleForm.post(`/work-orders/${activeWoForSchedule.value.id}/schedule`, {
        preserveScroll: true,
        onSuccess: () => {
            showScheduleModal.value = false;
            activeWoForSchedule.value = null;
        },
    });
}

function startWork(wo: WorkOrderRow) {
    if (!confirm(`Mulai pelaksanaan instalasi untuk ${wo.wo_number}? Status akan berubah menjadi Sedang Dikerjakan.`)) return;
    router.post(`/work-orders/${wo.id}/start`, {}, { preserveScroll: true });
}

// -------------------------------------------------------------
// Form Penyelesaian Instalasi (Teknisi)
// -------------------------------------------------------------
const showReportModal = ref(false);
const activeWoForReport = ref<WorkOrderRow | null>(null);
const reportForm = useForm({
    actual_finished_at: new Date().toISOString().slice(0, 16),
    technical_summary: '',
    attachments: [] as string[],
    materials: [] as MaterialLine[],
    network_details: {
        bts_bsc_id: null as number | null,
        jenis_router: '',
        onu_ont: '',
        odp: '',
        pon_port: '',
        radio_station: '',
        ap_sektor: '',
    },
});

const warehouseOutgoingItems = computed<WarehouseItem[]>(() => {
    return activeWoForReport.value?.warehouse_outgoing_items ?? [];
});

const warehouseRouters = computed(() => {
    return warehouseOutgoingItems.value.filter(i =>
        /router|mikrotik|rb\d|tenda|cisco|totolink/i.test(i.item_name) ||
        !/onu|ont|modem|gpon|kabel|dropcore|fiber|patchcord|sfp|radio|litebeam|powerbeam/i.test(i.item_name)
    );
});

const warehouseOnus = computed(() => {
    return warehouseOutgoingItems.value.filter(i =>
        /onu|ont|modem|gpon|epon|zte|huawei|fiberhome/i.test(i.item_name)
    );
});

const warehouseRadios = computed(() => {
    return warehouseOutgoingItems.value.filter(i =>
        /radio|ubiquiti|ubnt|litebeam|powerbeam|groove|basebox|airmax|mimosa/i.test(i.item_name)
    );
});

function autoAddMaterialIfMissing(wItem: WarehouseItem) {
    const exists = reportForm.materials.some(m => m.item_id === wItem.item_id || m.item_name === wItem.item_name);
    if (!exists) {
        if (reportForm.materials.length === 1 && !reportForm.materials[0].item_id) {
            reportForm.materials[0] = {
                item_id: wItem.item_id,
                item_name: wItem.item_name,
                quantity: wItem.quantity || 1,
                serial_numbers: wItem.serial_numbers ? [...wItem.serial_numbers] : [],
            };
        } else {
            reportForm.materials.push({
                item_id: wItem.item_id,
                item_name: wItem.item_name,
                quantity: wItem.quantity || 1,
                serial_numbers: wItem.serial_numbers ? [...wItem.serial_numbers] : [],
            });
        }
    } else {
        const line = reportForm.materials.find(m => m.item_id === wItem.item_id || m.item_name === wItem.item_name);
        if (line && (!line.serial_numbers || line.serial_numbers.length === 0) && wItem.serial_numbers?.length) {
            line.serial_numbers = [...wItem.serial_numbers];
        }
    }
}

function selectRouterFromWarehouse(item: WarehouseItem) {
    reportForm.network_details.jenis_router = item.item_name;
    autoAddMaterialIfMissing(item);
}

function selectOnuFromWarehouse(item: WarehouseItem) {
    reportForm.network_details.onu_ont = item.item_name;
    autoAddMaterialIfMissing(item);
}

function selectRadioFromWarehouse(item: WarehouseItem) {
    reportForm.network_details.radio_station = item.item_name;
    autoAddMaterialIfMissing(item);
}

function autoSyncAllWarehouseItems() {
    const outgoing = warehouseOutgoingItems.value;
    if (!outgoing || outgoing.length === 0) return;

    const routerCandidate = outgoing.find(i => /router|mikrotik|rb\d|tenda|cisco|totolink/i.test(i.item_name));
    if (routerCandidate) {
        reportForm.network_details.jenis_router = routerCandidate.item_name;
    }

    const onuCandidate = outgoing.find(i => /onu|ont|modem|gpon|epon|zte|huawei|fiberhome/i.test(i.item_name));
    if (onuCandidate) {
        reportForm.network_details.onu_ont = onuCandidate.item_name;
    }

    const radioCandidate = outgoing.find(i => /radio|ubiquiti|ubnt|litebeam|powerbeam|groove|basebox|airmax/i.test(i.item_name));
    if (radioCandidate) {
        reportForm.network_details.radio_station = radioCandidate.item_name;
    }

    for (const w of outgoing) {
        autoAddMaterialIfMissing(w);
    }
}

// -------------------------------------------------------------
// Pengecekan Barang Masuk / Keluar Sebelum Lapor Selesai (SOP)
// -------------------------------------------------------------
const showStockRequiredModal = ref(false);
const activeWoForStockRequired = ref<WorkOrderRow | null>(null);

const showRequestVisitModal = ref(false);
const activeWoForRequestVisit = ref<WorkOrderRow | null>(null);

function handleReportClick(wo: WorkOrderRow) {
    if (wo.status !== 'IN_PROGRESS' && wo.status !== 'REVISION_NEEDED') {
        alert('Pekerjaan harus dimulai terlebih dahulu (Mulai Eksekusi) sebelum mengirim laporan penyelesaian.');
        return;
    }

    if (wo.is_request_visit || wo.type === 'REQUEST_VISIT') {
        activeWoForRequestVisit.value = wo;
        showRequestVisitModal.value = true;
        return;
    }

    if (wo.is_dismantle) {
        const hasIncoming = wo.has_incoming_stock || (wo.warehouse_incoming_items && wo.warehouse_incoming_items.length > 0);
        if (!hasIncoming) {
            activeWoForStockRequired.value = wo;
            showStockRequiredModal.value = true;
            return;
        }
    } else if (!wo.is_request_visit) {
        const hasOutgoing = wo.has_outgoing_stock || (wo.warehouse_outgoing_items && wo.warehouse_outgoing_items.length > 0);
        if (!hasOutgoing) {
            activeWoForStockRequired.value = wo;
            showStockRequiredModal.value = true;
            return;
        }
    }
    openReportModal(wo);
}

function proceedToStockTransaction() {
    if (!activeWoForStockRequired.value) return;
    const wo = activeWoForStockRequired.value;
    showStockRequiredModal.value = false;
    if (wo.is_dismantle) {
        router.visit(`/barang-masuk?work_order_id=${wo.id}&customer_id=${wo.customer_id}&activity=Dismantle`);
    } else {
        router.visit(`/barang-keluar?work_order_id=${wo.id}`);
    }
}

function openReportModal(wo: WorkOrderRow) {
    activeWoForReport.value = wo;
    const existing = wo.latest_installation_report;
    reportForm.actual_finished_at = existing?.actual_finished_at
        ? existing.actual_finished_at.slice(0, 16)
        : new Date().toISOString().slice(0, 16);
    reportForm.technical_summary = existing?.technical_summary ?? '';
    reportForm.attachments = existing?.attachments ?? [];
    reportForm.materials = existing?.materials ?? (wo.is_request_visit ? [] : [createMaterialLine()]);

    const cust = (wo.customer as any) ?? null;
    const net = existing?.network_details;
    const prefillFromCustomer = Boolean(wo.is_dismantle || wo.is_request_visit);
    reportForm.network_details = {
        bts_bsc_id: net?.bts_bsc_id ?? (prefillFromCustomer ? cust?.bts_bsc_id ?? null : null),
        jenis_router: net?.jenis_router ?? (prefillFromCustomer ? cust?.jenis_router ?? '' : ''),
        onu_ont: net?.onu_ont ?? (prefillFromCustomer ? cust?.onu_ont ?? '' : ''),
        odp: net?.odp ?? (prefillFromCustomer ? cust?.odp ?? '' : ''),
        pon_port: net?.pon_port ?? (prefillFromCustomer ? cust?.pon_port ?? '' : ''),
        radio_station: net?.radio_station ?? (prefillFromCustomer ? cust?.radio_station ?? '' : ''),
        ap_sektor: net?.ap_sektor ?? (prefillFromCustomer ? cust?.ap_sektor ?? '' : ''),
    };

    // Pre-populate dari gudang jika belum pernah lapor
    if (!existing) {
        if (wo.is_dismantle && wo.warehouse_incoming_items && wo.warehouse_incoming_items.length > 0) {
            const incoming = wo.warehouse_incoming_items;
            reportForm.materials = incoming.map(w => ({
                item_id: w.item_id,
                item_name: w.item_name,
                quantity: w.quantity || 1,
                serial_numbers: w.serial_numbers ? [...w.serial_numbers] : [],
            }));
            if (!reportForm.technical_summary) {
                reportForm.technical_summary = 'Pekerjaan dismantle selesai. Perangkat eks-pelanggan telah dilepas dan diserahkan ke gudang.';
            }
        } else if (!wo.is_dismantle && wo.warehouse_outgoing_items && wo.warehouse_outgoing_items.length > 0) {
            const outgoing = wo.warehouse_outgoing_items;
            const routerCandidate = outgoing.find(i => /router|mikrotik|rb\d|tenda|cisco|totolink/i.test(i.item_name));
            if (routerCandidate) {
                reportForm.network_details.jenis_router = routerCandidate.item_name;
            }
            const onuCandidate = outgoing.find(i => /onu|ont|modem|gpon|epon|zte|huawei|fiberhome/i.test(i.item_name));
            if (onuCandidate) {
                reportForm.network_details.onu_ont = onuCandidate.item_name;
            }
            const radioCandidate = outgoing.find(i => /radio|ubiquiti|ubnt|litebeam|powerbeam|groove|basebox|airmax/i.test(i.item_name));
            if (radioCandidate) {
                reportForm.network_details.radio_station = radioCandidate.item_name;
            }

            reportForm.materials = outgoing.map(w => ({
                item_id: w.item_id,
                item_name: w.item_name,
                quantity: w.quantity || 1,
                serial_numbers: w.serial_numbers ? [...w.serial_numbers] : [],
            }));
        }
    }

    showReportModal.value = true;
}

function createMaterialLine(): MaterialLine {
    return {
        item_id: '',
        item_name: '',
        quantity: 1,
        serial_numbers: [],
    };
}

function addMaterialLine() {
    reportForm.materials.push(createMaterialLine());
}

function removeMaterialLine(index: number) {
    reportForm.materials.splice(index, 1);
}

function onItemSelect(index: number, itemId: number | '') {
    const item = props.items.find((i) => i.id === itemId);
    if (!item) return;
    reportForm.materials[index].item_id = item.id;
    reportForm.materials[index].item_name = item.name;
    reportForm.materials[index].serial_numbers = [];
}

function handlePhotoUpload(event: Event) {
    const files = (event.target as HTMLInputElement).files;
    if (!files || files.length === 0) return;

    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        const reader = new FileReader();
        reader.onload = (e) => {
            const result = e.target?.result as string;
            if (result && !reportForm.attachments.includes(result)) {
                reportForm.attachments.push(result);
            }
        };
        reader.readAsDataURL(file);
    }
}

function removePhoto(index: number) {
    reportForm.attachments.splice(index, 1);
}

const missingReportFields = computed<string[]>(() => {
    const missing: string[] = [];

    if (!reportForm.actual_finished_at) {
        missing.push('Waktu Selesai Aktual');
    }
    if (!reportForm.technical_summary || !reportForm.technical_summary.trim()) {
        missing.push('Ringkasan Teknis & Hasil Uji');
    }

    const isRequestVisit = Boolean(activeWoForReport.value?.is_request_visit);

    if (!isRequestVisit) {
        const net = reportForm.network_details;
        if (!net.bts_bsc_id) {
            missing.push('BTS/BSC');
        }
        if (!net.jenis_router || !net.jenis_router.trim()) {
            missing.push('Jenis Router');
        }

        const lastmile = activeWoForReport.value?.customer?.lastmile?.toUpperCase();
        if (lastmile === 'WIRELESS') {
            if (!net.radio_station || !net.radio_station.trim()) {
                missing.push('Radio Station');
            }
            if (!net.ap_sektor || !net.ap_sektor.trim()) {
                missing.push('AP Sektor');
            }
        } else {
            if (!net.onu_ont || !net.onu_ont.trim()) {
                missing.push('ONU / ONT');
            }
            if (!net.odp || !net.odp.trim()) {
                missing.push('ODP');
            }
            if (!net.pon_port || !net.pon_port.trim()) {
                missing.push('PON Port');
            }
        }
    }

    if (reportForm.materials.length === 0) {
        if (!isRequestVisit) {
            missing.push('Perangkat & Material Terpasang');
        }
    } else {
        const hasInvalidMaterial = reportForm.materials.some((line) => {
            if (!line.item_id || !line.quantity || Number(line.quantity) <= 0) {
                return true;
            }
            const itemObj = props.items.find((i) => i.id === line.item_id);
            if (itemObj?.type === 'serial' && (!line.serial_numbers || line.serial_numbers.length === 0)) {
                return true;
            }
            return false;
        });
        if (hasInvalidMaterial) {
            missing.push('Detail & Serial Number Perangkat');
        }
    }

    if (!reportForm.attachments || reportForm.attachments.length === 0) {
        missing.push('Dokumentasi Foto (min. 1 foto)');
    }

    return missing;
});

const isReportFormComplete = computed<boolean>(() => missingReportFields.value.length === 0);

function submitReport() {
    if (!activeWoForReport.value || !isReportFormComplete.value) return;
    reportForm.post(`/work-orders/${activeWoForReport.value.id}/report`, {
        preserveScroll: true,
        onSuccess: () => {
            showReportModal.value = false;
            activeWoForReport.value = null;
        },
    });
}

// -------------------------------------------------------------
// Form Verifikasi Penyelesaian (SPV / Manager)
// -------------------------------------------------------------
const showVerifyModal = ref(false);
const activeWoForVerify = ref<WorkOrderRow | null>(null);
const verifyForm = useForm({
    approved: true,
    notes: '',
});

function openVerifyModal(wo: WorkOrderRow) {
    activeWoForVerify.value = wo;
    verifyForm.approved = true;
    verifyForm.notes = '';
    showVerifyModal.value = true;
}

function submitVerification(approved: boolean) {
    if (!activeWoForVerify.value) return;
    verifyForm.approved = approved;

    if (!approved && !verifyForm.notes.trim()) {
        alert('Mohon masukkan catatan alasan revisi / penolakan.');
        return;
    }

    const actionText = approved
        ? 'Setujui hasil instalasi ini dan aktifkan pelanggan?'
        : 'Tolak hasil instalasi dan minta perbaikan teknisi?';

    if (!confirm(actionText)) return;

    verifyForm.post(`/work-orders/${activeWoForVerify.value.id}/verify`, {
        preserveScroll: true,
        onSuccess: () => {
            showVerifyModal.value = false;
            activeWoForVerify.value = null;
        },
    });
}

// -------------------------------------------------------------
// Modal Lanjut Besok (Teknisi)
// -------------------------------------------------------------
const showPostponeModal = ref(false);
const activeWoForPostpone = ref<WorkOrderRow | null>(null);
const postponeForm = useForm({
    reason: '',
    continuation_scheduled_at: '',
    notes: '',
});

function getTomorrowMorningString(): string {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    d.setHours(9, 0, 0, 0);
    const pad = (n: number) => n.toString().padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function openPostponeModal(wo: WorkOrderRow) {
    activeWoForPostpone.value = wo;
    postponeForm.reason = wo.continuation_reason ?? '';
    postponeForm.continuation_scheduled_at = wo.continuation_scheduled_at ? wo.continuation_scheduled_at.slice(0, 16) : getTomorrowMorningString();
    postponeForm.notes = '';
    showPostponeModal.value = true;
}

function submitPostpone() {
    if (!activeWoForPostpone.value) return;
    postponeForm.post(`/work-orders/${activeWoForPostpone.value.id}/postpone`, {
        preserveScroll: true,
        onSuccess: () => {
            showPostponeModal.value = false;
            activeWoForPostpone.value = null;
        },
    });
}

// -------------------------------------------------------------
// Modal Konfirmasi Kelanjutan (SPV / Manager)
// -------------------------------------------------------------
const showAcknowledgeModal = ref(false);
const activeWoForAcknowledge = ref<WorkOrderRow | null>(null);
const acknowledgeForm = useForm({
    notes: '',
});

function openAcknowledgeModal(wo: WorkOrderRow) {
    activeWoForAcknowledge.value = wo;
    acknowledgeForm.notes = '';
    showAcknowledgeModal.value = true;
}

function submitAcknowledge() {
    if (!activeWoForAcknowledge.value) return;
    acknowledgeForm.post(`/work-orders/${activeWoForAcknowledge.value.id}/acknowledge-continuation`, {
        preserveScroll: true,
        onSuccess: () => {
            showAcknowledgeModal.value = false;
            activeWoForAcknowledge.value = null;
        },
    });
}

function resumeWork(wo: WorkOrderRow) {
    if (!confirm(`Lanjutkan kembali pelaksanaan pekerjaan instalasi untuk ${wo.wo_number}? Status akan kembali menjadi Sedang Dikerjakan.`)) return;
    router.post(`/work-orders/${wo.id}/resume`, {}, { preserveScroll: true });
}

// -------------------------------------------------------------
// Modal Buat WO Manual
// -------------------------------------------------------------
const showCreateModal = ref(false);
const createForm = useForm({
    customer_id: '' as number | '',
    type: 'INSTALASI' as 'INSTALASI' | 'DISMANTLE' | 'REQUEST_VISIT',
    notes: '',
});

function openCreateModal() {
    createForm.reset();
    createForm.type =
        currentType.value === 'DISMANTLE'
            ? 'DISMANTLE'
            : currentType.value === 'REQUEST_VISIT'
              ? 'REQUEST_VISIT'
              : 'INSTALASI';
    showCreateModal.value = true;
}

function submitCreate() {
    createForm.post('/work-orders', {
        preserveScroll: true,
        onSuccess: () => {
            showCreateModal.value = false;
        },
    });
}

// Helpers
function formatDateTime(val: string | null): string {
    if (!val) return '-';
    return new Date(val).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function statusBadge(status: string) {
    switch (status) {
        case 'PENDING_SCHEDULE':
            return { label: 'Menunggu Jadwal', class: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/20' };
        case 'SCHEDULED':
            return { label: 'Terjadwal', class: 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border-blue-500/20' };
        case 'IN_PROGRESS':
            return { label: 'Sedang Dikerjakan', class: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border-indigo-500/20' };
        case 'PENDING_CONTINUATION':
            return { label: 'Lanjut Besok', class: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/20' };
        case 'WAITING_VERIFICATION':
            return { label: 'Menunggu Verifikasi', class: 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border-purple-500/20' };
        case 'REVISION_NEEDED':
            return { label: 'Perlu Revisi', class: 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/20' };
        case 'COMPLETED':
            return { label: 'Selesai', class: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' };
        default:
            return { label: status, class: 'bg-zinc-500/15 text-zinc-600 dark:text-zinc-400 border-zinc-500/20' };
    }
}
</script>

<template>
    <Head title="Work Order Instalasi" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <!-- Header Banner with Glassmorphism & BLiP Accents -->
        <div class="relative overflow-hidden rounded-2xl border border-border/80 bg-card p-6 shadow-xs">
            <div class="pointer-events-none absolute -top-12 -right-12 size-56 rounded-full bg-gradient-to-br from-indigo-500/20 via-[#fb4f00]/15 to-transparent blur-3xl"></div>
            <div class="pointer-events-none absolute bottom-0 left-0 h-1 w-full bg-gradient-to-r from-indigo-500 via-[#fb4f00] to-transparent"></div>

            <div class="relative z-10 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-2.5 py-0.5 text-xs font-bold text-[#fb4f00]">
                            <ClipboardList class="size-3.5" />
                            Work Order Management
                        </span>
                        <span v-if="stats.waiting_verification > 0 && canApprove" class="inline-flex items-center gap-1 rounded-full bg-purple-600 px-2 py-0.5 text-[10px] font-extrabold text-white">
                            {{ stats.waiting_verification }} Menunggu Verifikasi
                        </span>
                        <span v-if="stats.pending_schedule > 0 && canSchedule" class="inline-flex items-center gap-1 rounded-full bg-amber-500 px-2 py-0.5 text-[10px] font-extrabold text-white">
                            {{ stats.pending_schedule }} Perlu Jadwal
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-foreground md:text-3xl">
                        {{ currentType === 'DISMANTLE' ? 'Work Order Dismantle' : currentType === 'REQUEST_VISIT' ? 'Work Order Request Visit' : currentType === 'INSTALASI' ? 'Work Order Instalasi Baru' : 'Work Order Lapangan' }}
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ currentType === 'DISMANTLE'
                            ? 'Alur pelepasan perangkat pelanggan berhenti berlangganan, jadwal teknisi, retur barang masuk ke gudang, dan penonaktifan pelanggan.'
                            : currentType === 'REQUEST_VISIT'
                              ? 'Alur kunjungan berbayar (Request Visit) pelanggan, jadwal & penugasan tim teknis, serta laporan hasil visit.'
                              : 'Integrasi pendaftaran pelanggan baru, jadwal & penugasan teknisi, pengeluaran barang gudang, serta verifikasi hasil instalasi.' }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-semibold text-foreground transition-all hover:border-[#fb4f00]/40 hover:bg-[#fb4f00]/5 active:scale-95"
                        @click="applyFilters"
                    >
                        <RefreshCw class="size-3.5 text-muted-foreground" />
                        <span>Refresh</span>
                    </button>

                    <button
                        v-if="canManage"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-bold text-white shadow-xs transition-all hover:brightness-105 active:scale-95"
                        @click="openCreateModal"
                    >
                        <Plus class="size-4" />
                        <span>Buat WO Manual</span>
                    </button>
                </div>
            </div>

            <!-- Type Switcher Tabs (Semua / Instalasi / Dismantle) -->
            <div class="relative z-10 mt-6 flex flex-wrap items-center gap-2 border-t border-border/60 pt-4">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition-all active:scale-95"
                    :class="!currentType ? 'bg-[#fb4f00] text-white shadow-xs' : 'bg-muted/60 text-muted-foreground hover:bg-muted hover:text-foreground'"
                    @click="currentType = ''; applyFilters()"
                >
                    <ClipboardList class="size-3.5" />
                    <span>Semua Work Order</span>
                    <span class="rounded-full bg-black/20 dark:bg-white/20 px-1.5 py-0.2 text-[10px] font-extrabold">{{ stats.total }}</span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition-all active:scale-95"
                    :class="currentType === 'INSTALASI' ? 'bg-[#fb4f00] text-white shadow-xs' : 'bg-muted/60 text-muted-foreground hover:bg-muted hover:text-foreground'"
                    @click="currentType = 'INSTALASI'; applyFilters()"
                >
                    <Wrench class="size-3.5" />
                    <span>Instalasi Baru</span>
                    <span v-if="stats.instalasi_count !== undefined" class="rounded-full bg-black/20 dark:bg-white/20 px-1.5 py-0.2 text-[10px] font-extrabold">{{ stats.instalasi_count }}</span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition-all active:scale-95"
                    :class="currentType === 'DISMANTLE' ? 'bg-[#fb4f00] text-white shadow-xs' : 'bg-muted/60 text-muted-foreground hover:bg-muted hover:text-foreground'"
                    @click="currentType = 'DISMANTLE'; applyFilters()"
                >
                    <Unplug class="size-3.5" />
                    <span>Dismantle</span>
                    <span v-if="stats.dismantle_count !== undefined" class="rounded-full bg-black/20 dark:bg-white/20 px-1.5 py-0.2 text-[10px] font-extrabold">{{ stats.dismantle_count }}</span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition-all active:scale-95"
                    :class="currentType === 'REQUEST_VISIT' ? 'bg-[#fb4f00] text-white shadow-xs' : 'bg-muted/60 text-muted-foreground hover:bg-muted hover:text-foreground'"
                    @click="currentType = 'REQUEST_VISIT'; applyFilters()"
                >
                    <UserCheck class="size-3.5" />
                    <span>Request Visit</span>
                    <span v-if="stats.request_visit_count !== undefined" class="rounded-full bg-black/20 dark:bg-white/20 px-1.5 py-0.2 text-[10px] font-extrabold">{{ stats.request_visit_count }}</span>
                </button>
            </div>
        </div>

        <!-- Metric Stat Cards -->
        <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-4 lg:grid-cols-7">
            <button
                type="button"
                class="flex flex-col justify-between rounded-2xl border p-4 text-left transition-all hover:scale-[1.02] active:scale-95"
                :class="selectedStatus === '' && !myTasks ? 'border-[#fb4f00] bg-[#fb4f00]/5 ring-2 ring-[#fb4f00]/20' : 'border-border/80 bg-card'"
                @click="selectedStatus = ''; myTasks = false; applyFilters()"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-muted-foreground">Total WO</span>
                    <ClipboardList class="size-4 text-muted-foreground" />
                </div>
                <p class="mt-2 text-2xl font-extrabold text-foreground">{{ stats.total }}</p>
            </button>

            <button
                type="button"
                class="flex flex-col justify-between rounded-2xl border p-4 text-left transition-all hover:scale-[1.02] active:scale-95"
                :class="selectedStatus === 'PENDING_SCHEDULE' ? 'border-amber-500 bg-amber-500/10 ring-2 ring-amber-500/20' : 'border-border/80 bg-card'"
                @click="selectedStatus = 'PENDING_SCHEDULE'; myTasks = false; applyFilters()"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">Butuh Jadwal</span>
                    <Clock class="size-4 text-amber-500" />
                </div>
                <p class="mt-2 text-2xl font-extrabold text-amber-600 dark:text-amber-400">{{ stats.pending_schedule }}</p>
            </button>

            <button
                type="button"
                class="flex flex-col justify-between rounded-2xl border p-4 text-left transition-all hover:scale-[1.02] active:scale-95"
                :class="selectedStatus === 'SCHEDULED' ? 'border-blue-500 bg-blue-500/10 ring-2 ring-blue-500/20' : 'border-border/80 bg-card'"
                @click="selectedStatus = 'SCHEDULED'; myTasks = false; applyFilters()"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-blue-600 dark:text-blue-400">Terjadwal</span>
                    <Calendar class="size-4 text-blue-500" />
                </div>
                <p class="mt-2 text-2xl font-extrabold text-blue-600 dark:text-blue-400">{{ stats.scheduled }}</p>
            </button>

            <button
                type="button"
                class="flex flex-col justify-between rounded-2xl border p-4 text-left transition-all hover:scale-[1.02] active:scale-95"
                :class="selectedStatus === 'IN_PROGRESS' ? 'border-indigo-500 bg-indigo-500/10 ring-2 ring-indigo-500/20' : 'border-border/80 bg-card'"
                @click="selectedStatus = 'IN_PROGRESS'; myTasks = false; applyFilters()"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-indigo-600 dark:text-indigo-400">Dikerjakan</span>
                    <Wrench class="size-4 text-indigo-500" />
                </div>
                <p class="mt-2 text-2xl font-extrabold text-indigo-600 dark:text-indigo-400">{{ stats.in_progress }}</p>
            </button>

            <button
                type="button"
                class="flex flex-col justify-between rounded-2xl border p-4 text-left transition-all hover:scale-[1.02] active:scale-95"
                :class="selectedStatus === 'PENDING_CONTINUATION' ? 'border-amber-500 bg-amber-500/10 ring-2 ring-amber-500/20' : 'border-border/80 bg-card'"
                @click="selectedStatus = 'PENDING_CONTINUATION'; myTasks = false; applyFilters()"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">Lanjut Besok</span>
                    <CalendarClock class="size-4 text-amber-500" />
                </div>
                <p class="mt-2 text-2xl font-extrabold text-amber-600 dark:text-amber-400">{{ stats.pending_continuation || 0 }}</p>
            </button>

            <button
                type="button"
                class="flex flex-col justify-between rounded-2xl border p-4 text-left transition-all hover:scale-[1.02] active:scale-95"
                :class="selectedStatus === 'WAITING_VERIFICATION' ? 'border-purple-500 bg-purple-500/10 ring-2 ring-purple-500/20' : 'border-border/80 bg-card'"
                @click="selectedStatus = 'WAITING_VERIFICATION'; myTasks = false; applyFilters()"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-purple-600 dark:text-purple-400">Verifikasi</span>
                    <ShieldCheck class="size-4 text-purple-500" />
                </div>
                <p class="mt-2 text-2xl font-extrabold text-purple-600 dark:text-purple-400">{{ stats.waiting_verification }}</p>
            </button>

            <button
                type="button"
                class="flex flex-col justify-between rounded-2xl border p-4 text-left transition-all hover:scale-[1.02] active:scale-95"
                :class="selectedStatus === 'COMPLETED' ? 'border-emerald-500 bg-emerald-500/10 ring-2 ring-emerald-500/20' : 'border-border/80 bg-card'"
                @click="selectedStatus = 'COMPLETED'; myTasks = false; applyFilters()"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">Selesai</span>
                    <CheckCircle2 class="size-4 text-emerald-500" />
                </div>
                <p class="mt-2 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">{{ stats.completed }}</p>
            </button>
        </div>

        <!-- Filter & Search Controls -->
        <div class="flex flex-col gap-3 rounded-2xl border border-border/80 bg-card p-4 shadow-xs lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-1 flex-col gap-3 sm:flex-row sm:items-center">
                <!-- Search Box -->
                <div class="relative flex-1">
                    <Search class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari No. WO, nama pelanggan, CID, catatan..."
                        class="h-10 w-full rounded-xl border border-border bg-background pr-4 pl-9 text-xs font-medium text-foreground placeholder:text-muted-foreground focus:border-[#fb4f00] focus:outline-none focus:ring-2 focus:ring-[#fb4f00]/20"
                        @keydown.enter="applyFilters"
                    />
                </div>

                <!-- Status Filter -->
                <select
                    v-model="selectedStatus"
                    class="h-10 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                    @change="applyFilters"
                >
                    <option value="">Semua Status</option>
                    <option v-for="st in statuses" :key="st.value" :value="st.value">
                        {{ st.label }}
                    </option>
                </select>

                <!-- Technician Filter (Khusus SPV/Manager/Admin) -->
                <select
                    v-if="canManage"
                    v-model="selectedTech"
                    class="h-10 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                    @change="applyFilters"
                >
                    <option value="">Semua Teknisi</option>
                    <option v-for="t in technicians" :key="t.id" :value="String(t.id)">
                        {{ t.name }}
                    </option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <!-- Toggle Tugas Saya untuk Teknisi -->
                <button
                    v-if="isTeknisi"
                    type="button"
                    class="inline-flex h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold transition-all active:scale-95"
                    :class="myTasks ? 'border-[#fb4f00] bg-[#fb4f00] text-white shadow-xs' : 'border-border bg-background text-foreground hover:border-[#fb4f00]/40'"
                    @click="myTasks = !myTasks; applyFilters()"
                >
                    <UserCheck class="size-4" />
                    <span>Tugas Saya ({{ stats.my_tasks_count }})</span>
                </button>

                <button
                    type="button"
                    class="inline-flex h-10 items-center gap-1 rounded-xl border border-border bg-background px-3 text-xs font-semibold text-muted-foreground hover:text-foreground"
                    @click="resetFilters"
                >
                    Reset
                </button>
            </div>
        </div>

        <!-- Work Orders List / Cards -->
        <div v-if="workOrders.data.length === 0" class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border/80 bg-card py-16 text-center">
            <ClipboardList class="size-12 text-muted-foreground/40" />
            <h3 class="mt-4 text-base font-bold text-foreground">Tidak Ada Work Order</h3>
            <p class="mt-1 text-xs text-muted-foreground">Tidak ada data Work Order yang sesuai dengan filter pencarian.</p>
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div
                v-for="wo in workOrders.data"
                :key="wo.id"
                class="group relative flex flex-col justify-between overflow-hidden rounded-2xl border border-border/80 bg-card p-5 shadow-xs transition-all duration-200 hover:border-[#fb4f00]/40 hover:shadow-md"
            >
                <div class="space-y-4">
                    <!-- Card Top Header -->
                    <div class="flex items-start justify-between gap-2 border-b border-border/60 pb-3">
                        <div>
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono text-xs font-bold text-foreground">{{ wo.wo_number }}</span>
                                <span
                                    v-if="wo.type === 'DISMANTLE' || wo.is_dismantle"
                                    class="inline-flex items-center gap-1 rounded-md bg-rose-500/10 border border-rose-500/30 px-1.5 py-0.5 text-[9px] font-extrabold text-rose-700 dark:text-rose-400"
                                >
                                    <Unplug class="size-2.5" />
                                    DISMANTLE
                                </span>
                                <span
                                    v-else-if="wo.type === 'REQUEST_VISIT' || wo.is_request_visit"
                                    class="inline-flex items-center gap-1 rounded-md bg-sky-500/10 border border-sky-500/30 px-1.5 py-0.5 text-[9px] font-extrabold text-sky-700 dark:text-sky-400"
                                >
                                    <UserCheck class="size-2.5" />
                                    REQUEST VISIT
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 rounded-md bg-blue-500/10 border border-blue-500/30 px-1.5 py-0.5 text-[9px] font-extrabold text-blue-700 dark:text-blue-400"
                                >
                                    <Wrench class="size-2.5" />
                                    INSTALASI
                                </span>
                            </div>
                            <p class="text-[10px] text-muted-foreground">Dibuat {{ formatDateTime(wo.created_at) }}</p>
                        </div>
                        <span class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-bold" :class="statusBadge(wo.status).class">
                            <span class="size-1.5 rounded-full bg-current"></span>
                            {{ statusBadge(wo.status).label }}
                        </span>
                    </div>

                    <!-- Customer Info Box -->
                    <div class="space-y-1.5 rounded-xl bg-muted/40 p-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-extrabold text-foreground">{{ wo.customer?.nama_pelanggan }}</span>
                            <span class="rounded bg-background px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground uppercase border border-border/60">
                                {{ wo.customer?.tipe_pelanggan }}
                            </span>
                        </div>
                        <p v-if="wo.customer?.cid" class="font-mono text-[11px] text-muted-foreground">CID: {{ wo.customer.cid }}</p>
                        <p v-if="wo.customer?.alamat" class="flex items-start gap-1 text-[11px] text-muted-foreground line-clamp-2">
                            <MapPin class="size-3.5 shrink-0 text-muted-foreground/80 mt-0.5" />
                            <span>{{ wo.customer.alamat }}</span>
                        </p>
                        <p v-if="wo.customer?.kontak" class="flex items-center gap-1 text-[11px] text-muted-foreground">
                            <Phone class="size-3.5 shrink-0 text-muted-foreground/80" />
                            <span>{{ wo.customer.kontak }}</span>
                        </p>
                    </div>

                    <!-- Scheduling & Assignment Details -->
                    <div class="space-y-2 text-xs">
                        <div class="flex items-start justify-between">
                            <span class="text-muted-foreground">Teknisi:</span>
                            <div class="text-right">
                                <div v-if="wo.assigned_technician" class="font-bold text-foreground flex items-center justify-end gap-1">
                                    <User class="size-3 text-[#fb4f00]" />
                                    <span>{{ wo.assigned_technician.name }}</span>
                                </div>
                                <div v-else class="font-semibold text-amber-600 dark:text-amber-400">Belum Ditugaskan</div>
                                <div v-if="wo.team_technicians && wo.team_technicians.length > 0" class="mt-0.5 text-[11px] text-muted-foreground flex items-center justify-end gap-1">
                                    <Users class="size-3 text-blue-500" />
                                    <span>Tim: {{ wo.team_technicians.map(t => t.name).join(', ') }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-muted-foreground">Jadwal:</span>
                            <span class="font-semibold text-foreground">{{ formatDateTime(wo.scheduled_at) }}</span>
                        </div>
                        <div v-if="wo.notes" class="rounded-lg border border-border/60 bg-background p-2 text-[11px] text-muted-foreground">
                            <strong>Catatan:</strong> {{ wo.notes }}
                        </div>
                    </div>

                    <!-- Linked Stock Status (Barang Masuk Retur untuk Dismantle, Barang Keluar untuk Instalasi; Opsional untuk Request Visit) -->
                    <div
                        v-if="!wo.is_request_visit || wo.has_outgoing_stock || (wo.warehouse_outgoing_items && wo.warehouse_outgoing_items.length > 0)"
                        class="rounded-xl border p-2.5 text-xs"
                        :class="wo.is_dismantle
                            ? (wo.has_incoming_stock || (wo.warehouse_incoming_items && wo.warehouse_incoming_items.length > 0)
                                ? 'border-emerald-500/30 bg-emerald-500/5'
                                : 'border-amber-500/30 bg-amber-500/5')
                            : (wo.has_outgoing_stock || (wo.warehouse_outgoing_items && wo.warehouse_outgoing_items.length > 0)
                                ? 'border-emerald-500/30 bg-emerald-500/5'
                                : 'border-amber-500/30 bg-amber-500/5')"
                    >
                        <div class="flex items-center justify-between text-[11px] font-bold">
                            <span
                                class="flex items-center gap-1.5"
                                :class="wo.is_dismantle
                                    ? (wo.has_incoming_stock || (wo.warehouse_incoming_items && wo.warehouse_incoming_items.length > 0)
                                        ? 'text-emerald-700 dark:text-emerald-400'
                                        : 'text-amber-700 dark:text-amber-400')
                                    : (wo.has_outgoing_stock || (wo.warehouse_outgoing_items && wo.warehouse_outgoing_items.length > 0)
                                        ? 'text-emerald-700 dark:text-emerald-400'
                                        : 'text-amber-700 dark:text-amber-400')"
                            >
                                <Package class="size-3.5" />
                                <span>{{ wo.is_dismantle ? 'Status Barang Masuk (Retur):' : 'Status Barang Keluar:' }}</span>
                            </span>
                            <template v-if="wo.is_dismantle">
                                <span
                                    v-if="wo.has_incoming_stock || (wo.warehouse_incoming_items && wo.warehouse_incoming_items.length > 0)"
                                    class="text-emerald-600 dark:text-emerald-400 font-extrabold flex items-center gap-1"
                                >
                                    <CheckCircle2 class="size-3" />
                                    <span>Sudah Ada ({{ wo.warehouse_incoming_items?.length ?? 1 }} item)</span>
                                </span>
                                <Link
                                    v-else
                                    :href="`/barang-masuk?work_order_id=${wo.id}&customer_id=${wo.customer_id}&activity=Dismantle`"
                                    class="text-amber-600 dark:text-amber-400 font-extrabold hover:underline flex items-center gap-1"
                                >
                                    <AlertCircle class="size-3" />
                                    <span>Belum Ada (Masuk Retur Dulu &rarr;)</span>
                                </Link>
                            </template>
                            <template v-else>
                                <span
                                    v-if="wo.has_outgoing_stock || (wo.warehouse_outgoing_items && wo.warehouse_outgoing_items.length > 0)"
                                    class="text-emerald-600 dark:text-emerald-400 font-extrabold flex items-center gap-1"
                                >
                                    <CheckCircle2 class="size-3" />
                                    <span>Sudah Ada ({{ wo.warehouse_outgoing_items?.length ?? 1 }} item)</span>
                                </span>
                                <Link
                                    v-else
                                    :href="`/barang-keluar?work_order_id=${wo.id}`"
                                    class="text-amber-600 dark:text-amber-400 font-extrabold hover:underline flex items-center gap-1"
                                >
                                    <AlertCircle class="size-3" />
                                    <span>Belum Ada (Keluarkan Dulu &rarr;)</span>
                                </Link>
                            </template>
                        </div>
                    </div>

                    <!-- Latest Report Status Banner if Available -->
                    <div v-if="wo.latest_installation_report" class="rounded-xl border p-2.5 text-xs" :class="wo.latest_installation_report.verification_status === 'APPROVED' ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : (wo.latest_installation_report.verification_status === 'REJECTED' ? 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300' : 'border-purple-500/30 bg-purple-500/10 text-purple-700 dark:text-purple-300')">
                        <div class="flex items-center justify-between font-bold">
                            <span>Laporan Hasil Instalasi</span>
                            <span class="uppercase text-[10px]">{{ wo.latest_installation_report.verification_status }}</span>
                        </div>
                        <p v-if="wo.latest_installation_report.technical_summary" class="mt-1 text-[11px] line-clamp-2">
                            {{ wo.latest_installation_report.technical_summary }}
                        </p>
                        <p v-if="wo.latest_installation_report.verification_notes" class="mt-1 font-semibold text-[11px] text-rose-600 dark:text-rose-400">
                            Catatan Revisi: {{ wo.latest_installation_report.verification_notes }}
                        </p>
                    </div>

                    <!-- Pending Continuation Banner (Lanjut Besok) -->
                    <div v-if="wo.status === 'PENDING_CONTINUATION'" class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-xs space-y-1.5">
                        <div class="flex items-center justify-between font-bold text-amber-700 dark:text-amber-400">
                            <span class="inline-flex items-center gap-1.5">
                                <CalendarClock class="size-4" />
                                Ditunda & Lanjut Besok
                            </span>
                            <span v-if="wo.continuation_scheduled_at" class="text-[11px] font-semibold">
                                Rencana: {{ formatDateTime(wo.continuation_scheduled_at) }}
                            </span>
                        </div>
                        <p v-if="wo.continuation_reason" class="text-[11px] text-foreground">
                            <span class="font-semibold text-amber-600 dark:text-amber-400">Kendala:</span> {{ wo.continuation_reason }}
                        </p>
                        <div class="flex items-center justify-between text-[10px] text-muted-foreground pt-1 border-t border-amber-500/20">
                            <span v-if="wo.continuation_acknowledged_by" class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-semibold">
                                <CheckCircle2 class="size-3" />
                                Dikonfirmasi SPV/Manager ({{ wo.continuation_acknowledged_by?.name ?? 'SPV' }})
                            </span>
                            <span v-else class="inline-flex items-center gap-1 text-amber-600 dark:text-amber-400 font-semibold">
                                <AlertCircle class="size-3" />
                                Menunggu konfirmasi / diketahui SPV/Manager
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Card Actions by Role -->
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-border/60 pt-3">
                    <!-- SPV / Manager Actions -->
                    <template v-if="canManage">
                        <!-- Konfirmasi Lanjut Besok SPV/Manager/Coordinator -->
                        <button
                            v-if="canSchedule && wo.status === 'PENDING_CONTINUATION'"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-amber-600 px-3 py-2 text-xs font-bold text-white shadow-2xs hover:bg-amber-500 active:scale-95"
                            @click="openAcknowledgeModal(wo)"
                        >
                            <ShieldCheck class="size-3.5" />
                            <span>{{ wo.continuation_acknowledged_by ? 'Ubah Catatan SPV' : 'Ketahui & Konfirmasi' }}</span>
                        </button>

                        <!-- Jadwalkan / Ganti Jadwal -->
                        <button
                            v-if="canSchedule && (wo.status === 'PENDING_SCHEDULE' || wo.status === 'SCHEDULED' || wo.status === 'REVISION_NEEDED')"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-blue-600 px-3 py-2 text-xs font-bold text-white shadow-2xs hover:bg-blue-500 active:scale-95"
                            @click="openScheduleModal(wo)"
                        >
                            <CalendarClock class="size-3.5" />
                            <span>{{ wo.status === 'PENDING_SCHEDULE' ? 'Jadwalkan' : 'Ubah Jadwal' }}</span>
                        </button>

                        <!-- Verifikasi Laporan SPV/Manager -->
                        <button
                            v-if="wo.status === 'WAITING_VERIFICATION' && canApprove"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-purple-600 px-3 py-2 text-xs font-bold text-white shadow-2xs hover:bg-purple-500 active:scale-95"
                            @click="openVerifyModal(wo)"
                        >
                            <ShieldCheck class="size-3.5" />
                            <span>Verifikasi Hasil</span>
                        </button>
                    </template>

                    <!-- Teknisi Actions -->
                    <template v-if="isTeknisi || canManage">
                        <!-- Mulai Eksekusi -->
                        <button
                            v-if="wo.status === 'SCHEDULED'"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-indigo-600 px-3 py-2 text-xs font-bold text-white shadow-2xs hover:bg-indigo-500 active:scale-95"
                            @click="startWork(wo)"
                        >
                            <Wrench class="size-3.5" />
                            <span>Mulai Eksekusi</span>
                        </button>

                        <!-- Lanjutkan Pekerjaan (Dari Status Lanjut Besok) -->
                        <button
                            v-if="wo.status === 'PENDING_CONTINUATION'"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-indigo-600 px-3 py-2 text-xs font-bold text-white shadow-2xs hover:bg-indigo-500 active:scale-95"
                            @click="resumeWork(wo)"
                        >
                            <Wrench class="size-3.5" />
                            <span>Lanjutkan Pekerjaan</span>
                        </button>

                        <!-- Lanjut Besok Step (Jika proses yang sedang berjalan tidak bisa selesai hari ini) -->
                        <button
                            v-if="wo.status === 'IN_PROGRESS'"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-amber-600 px-3 py-2 text-xs font-bold text-white shadow-2xs hover:bg-amber-500 active:scale-95"
                            @click="openPostponeModal(wo)"
                        >
                            <CalendarClock class="size-3.5" />
                            <span>Lanjut Besok</span>
                        </button>

                        <!-- Isi / Kirim Form Penyelesaian (Wajib Mulai Eksekusi Dahulu) -->
                        <button
                            v-if="wo.status === 'IN_PROGRESS' || wo.status === 'REVISION_NEEDED'"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white shadow-2xs hover:bg-emerald-500 active:scale-95"
                            @click="handleReportClick(wo)"
                        >
                            <CheckCircle2 class="size-3.5" />
                            <span>{{ wo.status === 'REVISION_NEEDED' ? 'Revisi Laporan' : (wo.is_dismantle ? 'Lapor Dismantle' : wo.is_request_visit ? 'Lapor Request Visit' : 'Lapor Selesai') }}</span>
                        </button>
                    </template>

                    <!-- Unduh Dokumen Word (.docx) Tersimpan -->
                    <a
                        v-if="wo.docx_url"
                        :href="wo.docx_url"
                        class="inline-flex items-center gap-1 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-2 text-xs font-bold text-sky-700 hover:bg-sky-600 hover:text-white transition-colors dark:text-sky-300"
                        title="Unduh Berita Acara Word (.docx) tersimpan"
                    >
                        <FileDown class="size-3.5" />
                        <span>Word</span>
                    </a>

                    <!-- Gudang Shortcut Link -->
                    <Link
                        v-if="wo.status !== 'COMPLETED' && wo.status !== 'CANCELLED'"
                        :href="wo.is_dismantle ? `/barang-masuk?work_order_id=${wo.id}&customer_id=${wo.customer_id}&activity=Dismantle` : `/barang-keluar?work_order_id=${wo.id}`"
                        class="inline-flex items-center justify-center rounded-xl border border-border bg-background px-3 py-2 text-xs font-bold text-foreground hover:border-[#fb4f00]/40 hover:text-[#fb4f00] active:scale-95"
                        :title="wo.is_dismantle ? (wo.has_incoming_stock ? 'Lihat / Tambah Barang Masuk Retur' : 'Wajib: Lakukan Penerimaan Barang Masuk Retur Dulu') : (wo.has_outgoing_stock ? 'Lihat / Tambah Barang Keluar' : 'Wajib: Lakukan Pengeluaran Barang Gudang Dulu')"
                    >
                        <Package class="size-3.5" :class="(wo.is_dismantle ? wo.has_incoming_stock : wo.has_outgoing_stock) ? 'text-emerald-500' : 'text-amber-500'" />
                    </Link>
                </div>
            </div>
        </div>

        <!-- ----------------------------------------------------------------- -->
        <!-- MODAL: Penjadwalan & Penugasan Teknisi                             -->
        <!-- ----------------------------------------------------------------- -->
        <Teleport to="body">
            <div v-if="showScheduleModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div class="relative w-full max-w-md rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                        <div class="flex items-center gap-2">
                            <CalendarClock class="size-5 text-blue-600" />
                            <h3 class="text-base font-bold text-foreground">Jadwal & Penugasan Teknisi</h3>
                        </div>
                        <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showScheduleModal = false">
                            <X class="size-5" />
                        </button>
                    </div>

                    <form class="mt-4 space-y-4" @submit.prevent="submitSchedule">
                        <div class="rounded-xl bg-muted/40 p-3 text-xs">
                            <p class="font-bold text-foreground">{{ activeWoForSchedule?.wo_number }}</p>
                            <p class="text-muted-foreground">Pelanggan: {{ activeWoForSchedule?.customer?.nama_pelanggan }}</p>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Teknisi Utama (Lead) *</label>
                            <select
                                v-model="scheduleForm.assigned_technician_id"
                                required
                                class="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                                @change="scheduleForm.team_technician_ids = scheduleForm.team_technician_ids.filter(id => id !== Number(scheduleForm.assigned_technician_id))"
                            >
                                <option value="" disabled>Pilih Teknisi Utama...</option>
                                <option v-for="t in technicians" :key="t.id" :value="t.id">
                                    {{ t.name }} ({{ t.active_tasks_count ?? 0 }} tugas aktif)
                                </option>
                            </select>
                        </div>

                        <div>
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold text-foreground">Tim Pendamping / Teknisi Tambahan (Opsional)</label>
                                <span class="text-[10px] text-muted-foreground">{{ scheduleForm.team_technician_ids.length }} dipilih</span>
                            </div>
                            <div class="mt-1.5 max-h-36 overflow-y-auto space-y-1.5 rounded-xl border border-border/80 bg-background/50 p-2">
                                <div
                                    v-for="t in availableTeamTechnicians"
                                    :key="t.id"
                                    class="flex items-center justify-between rounded-lg p-2 text-xs transition-colors cursor-pointer"
                                    :class="scheduleForm.team_technician_ids.includes(t.id) ? 'bg-[#fb4f00]/10 border border-[#fb4f00]/30 font-semibold text-[#fb4f00]' : 'hover:bg-muted text-foreground'"
                                    @click="toggleTeamTechnician(t.id)"
                                >
                                    <div class="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            :checked="scheduleForm.team_technician_ids.includes(t.id)"
                                            class="size-3.5 rounded border-border text-[#fb4f00] focus:ring-[#fb4f00]"
                                            @click.stop="toggleTeamTechnician(t.id)"
                                        />
                                        <span>{{ t.name }}</span>
                                    </div>
                                    <span class="rounded bg-muted px-1.5 py-0.5 text-[10px] text-muted-foreground">
                                        {{ t.active_tasks_count ?? 0 }} aktif
                                    </span>
                                </div>
                                <p v-if="availableTeamTechnicians.length === 0" class="text-center text-[11px] text-muted-foreground py-2">
                                    Pilih teknisi utama terlebih dahulu
                                </p>
                            </div>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Tanggal & Waktu Instalasi *</label>
                            <input
                                v-model="scheduleForm.scheduled_at"
                                type="datetime-local"
                                required
                                class="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Catatan / Instruksi Kerja</label>
                            <textarea
                                v-model="scheduleForm.notes"
                                rows="3"
                                placeholder="Masukkan instruksi khusus perangkat, akses lokasi, dll..."
                                class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2">
                            <button
                                type="button"
                                class="rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                @click="showScheduleModal = false"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="scheduleForm.processing"
                                class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-blue-500 disabled:opacity-50"
                            >
                                {{ scheduleForm.processing ? 'Menyimpan...' : 'Simpan Jadwal' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ----------------------------------------------------------------- -->
        <!-- MODAL: Form Penyelesaian Instalasi (Teknisi)                       -->
        <!-- ----------------------------------------------------------------- -->
        <Teleport to="body">
            <div v-if="showReportModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div class="relative max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                        <div class="flex items-center gap-2">
                            <CheckCircle2 class="size-5 text-emerald-600" />
                            <div>
                                <h3 class="text-base font-bold text-foreground">
                                    {{ activeWoForReport?.is_dismantle ? 'Laporan Penyelesaian Dismantle' : activeWoForReport?.is_request_visit ? 'Laporan Penyelesaian Request Visit' : 'Form Penyelesaian Instalasi' }}
                                </h3>
                                <p class="text-xs text-muted-foreground">{{ activeWoForReport?.wo_number }} - {{ activeWoForReport?.customer?.nama_pelanggan }}</p>
                            </div>
                        </div>
                        <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showReportModal = false">
                            <X class="size-5" />
                        </button>
                    </div>

                    <form class="mt-4 space-y-4" @submit.prevent="submitReport">
                        <div>
                            <label class="text-xs font-bold text-foreground">Waktu Selesai Aktual *</label>
                            <input
                                v-model="reportForm.actual_finished_at"
                                type="datetime-local"
                                required
                                class="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Ringkasan Teknis & Hasil Uji *</label>
                            <textarea
                                v-model="reportForm.technical_summary"
                                rows="3"
                                required
                                placeholder="Contoh: Redaman ODP -18 dBm, ping 12ms, speed test sesuai paket 50 Mbps, router ZTE F609 & Mikrotik terkonfigurasi normal."
                                class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>

                        <!-- Data Perangkat & Jaringan Terpasang di Lokasi Pelanggan -->
                        <div class="space-y-3 rounded-2xl border border-blue-500/30 bg-blue-500/5 p-4">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <Radio class="size-4 text-blue-600 dark:text-blue-400" />
                                    <span class="text-xs font-bold text-foreground">Data Perangkat & Jaringan Terpasang di Lokasi</span>
                                </div>
                                <span class="rounded-full bg-blue-500/10 px-2.5 py-0.5 text-[10px] font-semibold text-blue-600 dark:text-blue-400">
                                    Sinkronisasi ke Pelanggan
                                </span>
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                Data teknis berikut diisi oleh Teknisi saat instalasi dan disinkronkan dengan data perangkat yang dikeluarkan dari Gudang serta master pelanggan.
                            </p>

                            <!-- Kotak Deteksi Barang Gudang yang Dibawa Teknisi -->
                            <div v-if="warehouseOutgoingItems.length > 0" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-1.5 font-bold text-emerald-800 dark:text-emerald-300">
                                        <Package class="size-4" />
                                        <span>Perangkat dari Gudang ({{ warehouseOutgoingItems.length }} Item Terdeteksi)</span>
                                    </div>
                                    <button
                                        type="button"
                                        class="rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-bold text-white shadow-2xs hover:bg-emerald-500 active:scale-95 transition-all"
                                        @click="autoSyncAllWarehouseItems"
                                    >
                                        ⚡ Sinkronkan Semua ke Form
                                    </button>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="(wItem, wIdx) in warehouseOutgoingItems"
                                        :key="wIdx"
                                        class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-2 py-0.5 text-[11px]"
                                    >
                                        <span class="font-bold text-foreground">{{ wItem.item_name }}</span>
                                        <span v-if="wItem.serial_numbers.length" class="text-muted-foreground font-mono text-[10px]">
                                            (SN: {{ wItem.serial_numbers.join(', ') }})
                                        </span>
                                    </span>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 pt-1">
                                <div class="grid gap-1">
                                    <label class="text-xs font-medium text-foreground">BTS/BSC <span class="text-rose-500">*</span></label>
                                    <select
                                        v-model="reportForm.network_details.bts_bsc_id"
                                        required
                                        class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs font-medium text-foreground focus:border-[#fb4f00]"
                                    >
                                        <option :value="null">Pilih BTS/BSC tujuan...</option>
                                        <option v-for="b in btsOptions" :key="b.id" :value="b.id">
                                            {{ b.nama }} ({{ b.status }})
                                        </option>
                                    </select>
                                </div>
                                <div class="grid gap-1">
                                    <div class="flex items-center justify-between">
                                        <label class="text-xs font-medium text-foreground">Jenis Router <span class="text-rose-500">*</span></label>
                                        <span v-if="warehouseRouters.length > 0" class="text-[10px] text-emerald-600 font-semibold">Bawaan Gudang:</span>
                                    </div>
                                    <input
                                        v-model="reportForm.network_details.jenis_router"
                                        type="text"
                                        required
                                        list="warehouse-routers-list"
                                        placeholder="Contoh: Mikrotik RB750Gr3 / ZTE"
                                        class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-[#fb4f00]"
                                    />
                                    <datalist id="warehouse-routers-list">
                                        <option v-for="r in warehouseRouters" :key="r.item_id" :value="r.item_name" />
                                    </datalist>
                                    <div v-if="warehouseRouters.length > 0" class="flex flex-wrap gap-1 pt-0.5">
                                        <button
                                            v-for="r in warehouseRouters"
                                            :key="r.item_id"
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded bg-blue-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700 dark:text-blue-300 border border-blue-500/20 hover:bg-blue-500/20"
                                            @click="selectRouterFromWarehouse(r)"
                                            :title="r.serial_numbers.length ? 'SN: ' + r.serial_numbers.join(', ') : 'Gunakan Router ini'"
                                        >
                                            <Package class="size-2.5" />
                                            <span>{{ r.item_name }}</span>
                                        </button>
                                    </div>
                                </div>
                                <!-- KHUSUS LASTMILE FO: Tampilkan ONU/ONT, ODP, PON Port (Radio Station & AP Sektor Dihilangkan) -->
                                <template v-if="activeWoForReport?.customer?.lastmile?.toUpperCase() === 'FO' || (!activeWoForReport?.customer?.lastmile)">
                                    <div class="grid gap-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-xs font-medium text-foreground">ONU / ONT <span class="text-rose-500">*</span></label>
                                            <span v-if="warehouseOnus.length > 0" class="text-[10px] text-emerald-600 font-semibold">Bawaan Gudang:</span>
                                        </div>
                                        <input
                                            v-model="reportForm.network_details.onu_ont"
                                            type="text"
                                            required
                                            list="warehouse-onus-list"
                                            placeholder="Contoh: ZTE F609 / Huawei HG8245"
                                            class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-[#fb4f00]"
                                        />
                                        <datalist id="warehouse-onus-list">
                                            <option v-for="o in warehouseOnus" :key="o.item_id" :value="o.item_name" />
                                        </datalist>
                                        <div v-if="warehouseOnus.length > 0" class="flex flex-wrap gap-1 pt-0.5">
                                            <button
                                                v-for="o in warehouseOnus"
                                                :key="o.item_id"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded bg-emerald-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300 border border-emerald-500/20 hover:bg-emerald-500/20"
                                                @click="selectOnuFromWarehouse(o)"
                                                :title="o.serial_numbers.length ? 'SN: ' + o.serial_numbers.join(', ') : 'Gunakan ONT ini'"
                                            >
                                                <Package class="size-2.5" />
                                                <span>{{ o.item_name }}</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-xs font-medium text-foreground">ODP <span class="text-rose-500">*</span></label>
                                        <input
                                            v-model="reportForm.network_details.odp"
                                            type="text"
                                            required
                                            placeholder="Contoh: ODP-DPS-01/12"
                                            class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-[#fb4f00]"
                                        />
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-xs font-medium text-foreground">PON Port <span class="text-rose-500">*</span></label>
                                        <input
                                            v-model="reportForm.network_details.pon_port"
                                            type="text"
                                            required
                                            placeholder="Contoh: Port 3"
                                            class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-[#fb4f00]"
                                        />
                                    </div>
                                </template>

                                <!-- KHUSUS LASTMILE WIRELESS: Tampilkan Radio Station & AP Sektor (ONU/ONT, ODP, PON Port Dihilangkan) -->
                                <template v-if="activeWoForReport?.customer?.lastmile?.toUpperCase() === 'WIRELESS'">
                                    <div class="grid gap-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-xs font-medium text-foreground">Radio Station <span class="text-rose-500">*</span></label>
                                            <span v-if="warehouseRadios.length > 0" class="text-[10px] text-amber-600 font-semibold">Bawaan Gudang:</span>
                                        </div>
                                        <input
                                            v-model="reportForm.network_details.radio_station"
                                            type="text"
                                            required
                                            list="warehouse-radios-list"
                                            placeholder="Contoh: LHG 5 / PowerBeam"
                                            class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-[#fb4f00]"
                                        />
                                        <datalist id="warehouse-radios-list">
                                            <option v-for="rad in warehouseRadios" :key="rad.item_id" :value="rad.item_name" />
                                        </datalist>
                                        <div v-if="warehouseRadios.length > 0" class="flex flex-wrap gap-1 pt-0.5">
                                            <button
                                                v-for="rad in warehouseRadios"
                                                :key="rad.item_id"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300 border border-amber-500/20 hover:bg-amber-500/20"
                                                @click="selectRadioFromWarehouse(rad)"
                                                :title="rad.serial_numbers.length ? 'SN: ' + rad.serial_numbers.join(', ') : 'Gunakan Radio ini'"
                                            >
                                                <Radio class="size-2.5" />
                                                <span>{{ rad.item_name }}</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-xs font-medium text-foreground">AP Sektor <span class="text-rose-500">*</span></label>
                                        <input
                                            v-model="reportForm.network_details.ap_sektor"
                                            type="text"
                                            required
                                            placeholder="Contoh: Sektor Utara / AP-01"
                                            class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-[#fb4f00]"
                                        />
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Perangkat & Material Terpasang -->
                        <div class="space-y-3 rounded-2xl border border-border/80 bg-muted/30 p-4">
                            <div class="flex items-center justify-between">
                                <div>
                                    <span class="text-xs font-bold text-foreground">Perangkat & Material Terpasang</span>
                                    <p class="text-[11px] text-muted-foreground mt-0.5">
                                        Input seluruh perangkat yang dipasang. Item bertipe Serial otomatis masuk <strong>Perangkat Aktif</strong>, item Non-Serial otomatis masuk <strong>Perangkat Pasif</strong> pada rekap pelanggan.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600/10 px-2.5 py-1 text-xs font-bold text-emerald-600 hover:bg-emerald-600/20"
                                    @click="addMaterialLine"
                                >
                                    <Plus class="size-3.5" /> Tambah Item
                                </button>
                            </div>

                            <div v-for="(line, idx) in reportForm.materials" :key="idx" class="space-y-2 rounded-xl border border-border/60 bg-background p-3">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1">
                                        <select
                                            :value="line.item_id"
                                            required
                                            class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs font-medium text-foreground focus:border-[#fb4f00]"
                                            @change="onItemSelect(idx, Number(($event.target as HTMLSelectElement).value))"
                                        >
                                            <option value="" disabled>Pilih Barang / Material...</option>
                                            <option v-for="it in items" :key="it.id" :value="it.id">
                                                {{ it.name }} ({{ it.type === 'serial' ? 'Perangkat Aktif (Serial)' : 'Perangkat Pasif' }})
                                            </option>
                                        </select>
                                    </div>
                                    <div class="w-24">
                                        <input
                                            v-model.number="line.quantity"
                                            type="number"
                                            min="0.1"
                                            step="any"
                                            required
                                            placeholder="Qty"
                                            class="h-9 w-full rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-[#fb4f00]"
                                        />
                                    </div>
                                    <button
                                        v-if="reportForm.materials.length > 1"
                                        type="button"
                                        class="rounded-lg p-2 text-rose-500 hover:bg-rose-500/10"
                                        @click="removeMaterialLine(idx)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </button>
                                </div>

                                <!-- SN input if serial item -->
                                <div v-if="items.find(i => i.id === line.item_id)?.type === 'serial'" class="pt-1">
                                    <div class="flex items-center justify-between">
                                        <label class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">Nomor Seri / Serial Number (Wajib):</label>
                                        <span class="text-[10px] text-muted-foreground">Otomatis masuk Rekap Perangkat Aktif</span>
                                    </div>
                                    <input
                                        type="text"
                                        :value="line.serial_numbers.join(', ')"
                                        placeholder="Ketik SN (pisahkan koma jika lebih dari 1, contoh: SN-12345, SN-67890)"
                                        class="mt-1 h-8 w-full rounded-lg border border-border bg-background px-2.5 font-mono text-xs text-foreground focus:border-[#fb4f00]"
                                        @input="line.serial_numbers = ($event.target as HTMLInputElement).value.split(',').map(s => s.trim()).filter(Boolean)"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Bukti Foto Pemasangan -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold text-foreground">
                                    Dokumentasi Foto <span class="text-rose-500">*</span>
                                </label>
                                <span
                                    class="text-[11px] font-semibold"
                                    :class="reportForm.attachments.length > 0 ? 'text-emerald-600' : 'text-rose-500'"
                                >
                                    {{ reportForm.attachments.length > 0 ? `${reportForm.attachments.length} foto terlampir` : 'Wajib unggah minimal 1 foto' }}
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="flex size-20 cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/40 text-muted-foreground transition-all hover:border-[#fb4f00] hover:text-[#fb4f00]">
                                    <Camera class="size-5" />
                                    <span class="mt-1 text-[10px] font-bold">Foto</span>
                                    <input type="file" accept="image/*" multiple class="hidden" @change="handlePhotoUpload" />
                                </label>

                                <div v-for="(photo, pIdx) in reportForm.attachments" :key="pIdx" class="relative size-20 overflow-hidden rounded-xl border border-border">
                                    <img :src="photo" alt="Bukti" class="h-full w-full object-cover" />
                                    <button
                                        type="button"
                                        class="absolute top-1 right-1 rounded-full bg-black/60 p-1 text-white hover:bg-rose-600"
                                        @click="removePhoto(pIdx)"
                                    >
                                        <X class="size-3" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Checklist Kelengkapan Form -->
                        <div
                            v-if="!isReportFormComplete"
                            class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2.5 text-[11px] text-amber-800 dark:text-amber-300"
                        >
                            <p class="font-bold">Lengkapi seluruh data berikut sebelum mengirim laporan:</p>
                            <p class="mt-0.5 leading-relaxed">{{ missingReportFields.join(' • ') }}</p>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-border/70">
                            <button
                                type="button"
                                class="rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                @click="showReportModal = false"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="reportForm.processing || !isReportFormComplete"
                                class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {{ reportForm.processing ? 'Mengirim...' : 'Kirim Laporan Penyelesaian' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ----------------------------------------------------------------- -->
        <!-- MODAL: Verifikasi Penyelesaian (SPV / Manager)                     -->
        <!-- ----------------------------------------------------------------- -->
        <Teleport to="body">
            <div v-if="showVerifyModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div class="relative max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                        <div class="flex items-center gap-2">
                            <ShieldCheck class="size-5 text-purple-600" />
                            <div>
                                <h3 class="text-base font-bold text-foreground">
                                    {{ activeWoForVerify?.is_dismantle ? 'Verifikasi Penyelesaian Dismantle' : activeWoForVerify?.is_request_visit ? 'Verifikasi Penyelesaian Request Visit' : 'Verifikasi Penyelesaian Instalasi' }}
                                </h3>
                                <p class="text-xs text-muted-foreground">{{ activeWoForVerify?.wo_number }} - {{ activeWoForVerify?.customer?.nama_pelanggan }}</p>
                            </div>
                        </div>
                        <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showVerifyModal = false">
                            <X class="size-5" />
                        </button>
                    </div>

                    <div class="mt-4 space-y-4">
                        <!-- Review Detail -->
                        <div class="rounded-xl bg-muted/40 p-3.5 space-y-2 text-xs">
                            <div class="flex justify-between">
                                <span class="text-muted-foreground">Pelanggan:</span>
                                <span class="font-bold text-foreground">{{ activeWoForVerify?.customer?.nama_pelanggan }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-muted-foreground">Teknisi Pelaksana:</span>
                                <span class="font-bold text-foreground">{{ activeWoForVerify?.assigned_technician?.name }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-muted-foreground">Waktu Selesai:</span>
                                <span class="font-semibold text-foreground">{{ formatDateTime(activeWoForVerify?.latest_installation_report?.actual_finished_at ?? null) }}</span>
                            </div>
                            <div class="border-t border-border/60 pt-2">
                                <span class="font-bold text-foreground">Ringkasan Hasil Uji:</span>
                                <p class="mt-0.5 text-muted-foreground whitespace-pre-wrap">{{ activeWoForVerify?.latest_installation_report?.technical_summary || '-' }}</p>
                            </div>
                        </div>

                        <!-- Data Perangkat & Jaringan Review -->
                        <div v-if="activeWoForVerify?.latest_installation_report?.network_details" class="rounded-xl border border-blue-500/30 bg-blue-500/5 p-3.5 space-y-2">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <Radio class="size-4 text-blue-600 dark:text-blue-400" />
                                    <span class="text-xs font-bold text-foreground">Data Perangkat & Jaringan Terpasang (Laporan Teknisi)</span>
                                </div>
                                <span class="text-[10px] font-semibold text-blue-600 dark:text-blue-400">Sinkron ke Master Pelanggan</span>
                            </div>
                            <div class="grid grid-cols-2 gap-x-4 gap-y-1.5 text-xs">
                                <div v-if="activeWoForVerify.latest_installation_report.network_details.bts_bsc_id" class="flex justify-between">
                                    <span class="text-muted-foreground">BTS/BSC:</span>
                                    <span class="font-medium text-foreground">
                                        {{ btsOptions.find(b => b.id === activeWoForVerify?.latest_installation_report?.network_details?.bts_bsc_id)?.nama || 'ID ' + activeWoForVerify.latest_installation_report.network_details.bts_bsc_id }}
                                    </span>
                                </div>
                                <div v-if="activeWoForVerify.latest_installation_report.network_details.jenis_router" class="flex justify-between">
                                    <span class="text-muted-foreground">Router:</span>
                                    <span class="font-medium text-foreground">{{ activeWoForVerify.latest_installation_report.network_details.jenis_router }}</span>
                                </div>

                                <!-- Review Parameter FO -->
                                <template v-if="activeWoForVerify.customer?.lastmile?.toUpperCase() === 'FO' || (!activeWoForVerify.customer?.lastmile)">
                                    <div v-if="activeWoForVerify.latest_installation_report.network_details.onu_ont" class="flex justify-between">
                                        <span class="text-muted-foreground">ONU/ONT:</span>
                                        <span class="font-medium text-foreground">{{ activeWoForVerify.latest_installation_report.network_details.onu_ont }}</span>
                                    </div>
                                    <div v-if="activeWoForVerify.latest_installation_report.network_details.odp" class="flex justify-between">
                                        <span class="text-muted-foreground">ODP:</span>
                                        <span class="font-medium text-foreground">{{ activeWoForVerify.latest_installation_report.network_details.odp }}</span>
                                    </div>
                                    <div v-if="activeWoForVerify.latest_installation_report.network_details.pon_port" class="flex justify-between">
                                        <span class="text-muted-foreground">PON Port:</span>
                                        <span class="font-medium text-foreground">{{ activeWoForVerify.latest_installation_report.network_details.pon_port }}</span>
                                    </div>
                                </template>

                                <!-- Review Parameter Wireless -->
                                <template v-if="activeWoForVerify.customer?.lastmile?.toUpperCase() === 'WIRELESS'">
                                    <div v-if="activeWoForVerify.latest_installation_report.network_details.radio_station" class="flex justify-between">
                                        <span class="text-muted-foreground">Radio Station:</span>
                                        <span class="font-medium text-foreground">{{ activeWoForVerify.latest_installation_report.network_details.radio_station }}</span>
                                    </div>
                                    <div v-if="activeWoForVerify.latest_installation_report.network_details.ap_sektor" class="flex justify-between">
                                        <span class="text-muted-foreground">AP Sektor:</span>
                                        <span class="font-medium text-foreground">{{ activeWoForVerify.latest_installation_report.network_details.ap_sektor }}</span>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Perangkat & Material Terpasang Review -->
                        <div v-if="activeWoForVerify?.latest_installation_report?.materials && activeWoForVerify.latest_installation_report.materials.length > 0" class="rounded-xl border border-border/80 p-3 space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-bold text-foreground">Perangkat & Material yang Dilaporkan:</p>
                                <span class="rounded-md bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-600">
                                    Otomatis Rekap Tahunan
                                </span>
                            </div>

                            <!-- List Active Devices (with SN) -->
                            <div v-if="activeWoForVerify.latest_installation_report.materials.filter(m => m.serial_numbers && m.serial_numbers.length > 0).length > 0" class="space-y-1.5">
                                <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">● Perangkat Aktif (Serial):</span>
                                <ul class="space-y-1 text-xs">
                                    <li v-for="(m, mIdx) in activeWoForVerify.latest_installation_report.materials.filter(m => m.serial_numbers && m.serial_numbers.length > 0)" :key="mIdx" class="flex items-center justify-between rounded-lg bg-emerald-500/5 px-2.5 py-1.5">
                                        <span class="font-medium text-foreground">{{ m.item_name }} ({{ m.quantity }} unit)</span>
                                        <span class="font-mono text-[11px] text-[#fb4f00] font-semibold">
                                            SN: {{ m.serial_numbers.join(', ') }}
                                        </span>
                                    </li>
                                </ul>
                            </div>

                            <!-- List Passive Devices (no SN) -->
                            <div v-if="activeWoForVerify.latest_installation_report.materials.filter(m => !m.serial_numbers || m.serial_numbers.length === 0).length > 0" class="space-y-1.5">
                                <span class="text-[11px] font-semibold text-sky-600 dark:text-sky-400">● Perangkat Pasif (Material):</span>
                                <ul class="space-y-1 text-xs">
                                    <li v-for="(m, mIdx) in activeWoForVerify.latest_installation_report.materials.filter(m => !m.serial_numbers || m.serial_numbers.length === 0)" :key="mIdx" class="flex items-center justify-between rounded-lg bg-sky-500/5 px-2.5 py-1.5">
                                        <span class="font-medium text-foreground">{{ m.item_name }}</span>
                                        <span class="text-muted-foreground font-semibold">{{ m.quantity }} unit</span>
                                    </li>
                                </ul>
                            </div>

                            <div class="rounded-lg bg-muted/60 p-2 text-[10px] text-muted-foreground">
                                <template v-if="activeWoForVerify?.is_dismantle">
                                    ℹ️ Persetujuan ini akan mengubah status pelanggan menjadi <strong>Non Aktif</strong>, menandai perangkat sebagai <strong>Dismantle</strong>, dan melepaskan nomor seri kembali menjadi tersedia di gudang.
                                </template>
                                <template v-else-if="activeWoForVerify?.is_request_visit">
                                    ℹ️ Persetujuan ini akan menyelesaikan Work Order <strong>Request Visit (Visit Berbayar)</strong> tanpa mengubah status aktif pelanggan.
                                </template>
                                <template v-else>
                                    ℹ️ Persetujuan ini akan mengubah status pelanggan menjadi <strong>Aktif</strong> dan otomatis mendaftarkan item di atas ke <strong>Rekap Perangkat Pelanggan</strong> tahun berjalan.
                                </template>
                            </div>
                        </div>

                        <!-- Bukti Foto Preview -->
                        <div v-if="activeWoForVerify?.latest_installation_report?.attachments && activeWoForVerify.latest_installation_report.attachments.length > 0" class="space-y-1.5">
                            <p class="text-xs font-bold text-foreground">Foto Bukti Lapangan:</p>
                            <div class="flex flex-wrap gap-2">
                                <img
                                    v-for="(att, aIdx) in activeWoForVerify.latest_installation_report.attachments"
                                    :key="aIdx"
                                    :src="att"
                                    alt="Bukti Lapangan"
                                    class="size-20 rounded-xl border border-border object-cover"
                                />
                            </div>
                        </div>

                        <!-- Notes input for revision / approval -->
                        <div>
                            <label class="text-xs font-bold text-foreground">Catatan Verifikasi (Wajib jika revisi/tolak):</label>
                            <textarea
                                v-model="verifyForm.notes"
                                rows="2"
                                placeholder="Masukkan catatan atau instruksi perbaikan teknisi..."
                                class="mt-1 w-full rounded-xl border border-border bg-background p-2.5 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex items-center justify-between gap-3 pt-3 border-t border-border/70">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-2 text-xs font-bold text-rose-600 hover:bg-rose-500/20 active:scale-95 dark:text-rose-400"
                                @click="submitVerification(false)"
                            >
                                <ShieldAlert class="size-4" />
                                <span>Minta Revisi / Tolak</span>
                            </button>

                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-500 active:scale-95"
                                @click="submitVerification(true)"
                            >
                                <CheckCircle2 class="size-4" />
                                <span>{{ activeWoForVerify?.is_dismantle ? 'Setujui & Nonaktifkan Pelanggan' : activeWoForVerify?.is_request_visit ? 'Setujui Request Visit' : 'Setujui & Aktifkan Pelanggan' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ----------------------------------------------------------------- -->
        <!-- MODAL: Buat Work Order Manual                                     -->
        <!-- ----------------------------------------------------------------- -->
        <Teleport to="body">
            <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div class="relative w-full max-w-lg rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                        <div class="flex items-center gap-2">
                            <Plus class="size-5 text-[#fb4f00]" />
                            <h3 class="text-base font-bold text-foreground">Terbitkan Work Order Baru</h3>
                        </div>
                        <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showCreateModal = false">
                            <X class="size-5" />
                        </button>
                    </div>

                    <form class="mt-4 space-y-4" @submit.prevent="submitCreate">
                        <div>
                            <label class="text-xs font-bold text-foreground">Tipe Work Order *</label>
                            <div class="mt-1 grid grid-cols-3 gap-2">
                                <label
                                    class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border p-2.5 text-xs font-bold transition-all"
                                    :class="createForm.type === 'INSTALASI' ? 'border-[#fb4f00] bg-[#fb4f00]/10 text-[#fb4f00] ring-1 ring-[#fb4f00]' : 'border-border bg-background text-muted-foreground hover:text-foreground'"
                                >
                                    <input type="radio" v-model="createForm.type" value="INSTALASI" class="sr-only" />
                                    <Wrench class="size-3.5 shrink-0" />
                                    <span>Instalasi Baru</span>
                                </label>
                                <label
                                    class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border p-2.5 text-xs font-bold transition-all"
                                    :class="createForm.type === 'DISMANTLE' ? 'border-rose-500 bg-rose-500/10 text-rose-600 ring-1 ring-rose-500 dark:text-rose-400' : 'border-border bg-background text-muted-foreground hover:text-foreground'"
                                >
                                    <input type="radio" v-model="createForm.type" value="DISMANTLE" class="sr-only" />
                                    <Unplug class="size-3.5 shrink-0" />
                                    <span>Dismantle</span>
                                </label>
                                <label
                                    class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border p-2.5 text-xs font-bold transition-all"
                                    :class="createForm.type === 'REQUEST_VISIT' ? 'border-sky-500 bg-sky-500/10 text-sky-600 ring-1 ring-sky-500 dark:text-sky-400' : 'border-border bg-background text-muted-foreground hover:text-foreground'"
                                >
                                    <input type="radio" v-model="createForm.type" value="REQUEST_VISIT" class="sr-only" />
                                    <UserCheck class="size-3.5 shrink-0" />
                                    <span>Request Visit</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Pilih Pelanggan *</label>
                            <select
                                v-model="createForm.customer_id"
                                required
                                class="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            >
                                <option value="" disabled>Pilih Pelanggan...</option>
                                <option
                                    v-for="c in customers"
                                    :key="c.id"
                                    :value="c.id"
                                    :disabled="createForm.type === 'INSTALASI' ? Boolean((c as any).has_active_instalasi_wo) : createForm.type === 'DISMANTLE' ? Boolean((c as any).has_active_dismantle_wo) : Boolean((c as any).has_active_request_visit_wo)"
                                >
                                    {{ c.nama_pelanggan }} ({{ c.tipe_pelanggan }} - Status: {{ c.status }}){{ (createForm.type === 'INSTALASI' ? (c as any).has_active_instalasi_wo : createForm.type === 'DISMANTLE' ? (c as any).has_active_dismantle_wo : (c as any).has_active_request_visit_wo) ? ' - [Sudah Ada WO Aktif]' : '' }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Catatan Work Order</label>
                            <textarea
                                v-model="createForm.notes"
                                rows="3"
                                :placeholder="createForm.type === 'DISMANTLE' ? 'Contoh: Berhenti berlangganan, tarik router Mikrotik & ONT...' : createForm.type === 'REQUEST_VISIT' ? 'Contoh: Request visit berbayar, rekonfigurasi router / pengecekan jaringan lokal...' : 'Tuliskan detail pekerjaan / kebutuhan instalasi...'"
                                class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-border/70">
                            <button
                                type="button"
                                class="rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                @click="showCreateModal = false"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="createForm.processing"
                                class="rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#ff6b26] disabled:opacity-50"
                            >
                                {{ createForm.processing ? 'Membuat...' : 'Terbitkan Work Order' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ----------------------------------------------------------------- -->
        <!-- MODAL: Lanjutkan Pekerjaan Besok (Teknisi)                        -->
        <!-- ----------------------------------------------------------------- -->
        <Teleport to="body">
            <div v-if="showPostponeModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div class="relative w-full max-w-md rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                        <div class="flex items-center gap-2">
                            <CalendarClock class="size-5 text-amber-500" />
                            <h3 class="text-base font-bold text-foreground">Lanjutkan Pekerjaan Besok</h3>
                        </div>
                        <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showPostponeModal = false">
                            <X class="size-5" />
                        </button>
                    </div>

                    <form class="mt-4 space-y-4" @submit.prevent="submitPostpone">
                        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs">
                            <p class="font-bold text-foreground">{{ activeWoForPostpone?.wo_number }}</p>
                            <p class="text-muted-foreground">Pelanggan: {{ activeWoForPostpone?.customer?.nama_pelanggan }}</p>
                            <p class="mt-1 text-[11px] text-amber-700 dark:text-amber-300">
                                Pekerjaan yang belum selesai hari ini akan dialihkan untuk dilanjutkan besok dan dilaporkan ke SPV / Manager.
                            </p>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Alasan / Kendala Belum Selesai Hari Ini *</label>
                            <textarea
                                v-model="postponeForm.reason"
                                required
                                rows="3"
                                placeholder="Contoh: Cuaca hujan lebat, penarikan kabel dihentikan demi keselamatan / Menunggu izin akses gedung besok pagi..."
                                class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                            <p v-if="postponeForm.errors.reason" class="mt-1 text-xs text-rose-500">{{ postponeForm.errors.reason }}</p>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Waktu Rencana Lanjutan *</label>
                            <input
                                v-model="postponeForm.continuation_scheduled_at"
                                type="datetime-local"
                                required
                                class="mt-1 h-10 w-full rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            />
                            <p v-if="postponeForm.errors.continuation_scheduled_at" class="mt-1 text-xs text-rose-500">{{ postponeForm.errors.continuation_scheduled_at }}</p>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Catatan Tambahan (Opsional)</label>
                            <textarea
                                v-model="postponeForm.notes"
                                rows="2"
                                placeholder="Catatan teknis atau progres yang sudah terselesaikan hari ini..."
                                class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-border/70">
                            <button
                                type="button"
                                class="rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                @click="showPostponeModal = false"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="postponeForm.processing"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-amber-500 disabled:opacity-50"
                            >
                                <CalendarClock class="size-4" />
                                <span>{{ postponeForm.processing ? 'Menyimpan...' : 'Simpan & Lanjut Besok' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ----------------------------------------------------------------- -->
        <!-- MODAL: Konfirmasi Kelanjutan oleh SPV / Manager                   -->
        <!-- ----------------------------------------------------------------- -->
        <Teleport to="body">
            <div v-if="showAcknowledgeModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div class="relative w-full max-w-md rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                        <div class="flex items-center gap-2">
                            <ShieldCheck class="size-5 text-purple-600" />
                            <h3 class="text-base font-bold text-foreground">Konfirmasi Kelanjutan Pekerjaan</h3>
                        </div>
                        <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showAcknowledgeModal = false">
                            <X class="size-5" />
                        </button>
                    </div>

                    <form class="mt-4 space-y-4" @submit.prevent="submitAcknowledge">
                        <div class="rounded-xl bg-muted/40 p-3 text-xs space-y-1">
                            <p class="font-bold text-foreground">{{ activeWoForAcknowledge?.wo_number }}</p>
                            <p class="text-muted-foreground">Pelanggan: {{ activeWoForAcknowledge?.customer?.nama_pelanggan }}</p>
                            <p class="text-muted-foreground">Teknisi: {{ activeWoForAcknowledge?.assigned_technician?.name ?? '-' }}</p>
                            <div class="mt-2 rounded-lg bg-amber-500/10 p-2 text-amber-700 dark:text-amber-300">
                                <p class="font-bold">Kendala dilaporkan:</p>
                                <p class="text-[11px]">{{ activeWoForAcknowledge?.continuation_reason }}</p>
                                <p class="mt-1 font-bold">Rencana Lanjutan: {{ formatDateTime(activeWoForAcknowledge?.continuation_scheduled_at ?? null) }}</p>
                            </div>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-foreground">Catatan / Arahan SPV (Opsional)</label>
                            <textarea
                                v-model="acknowledgeForm.notes"
                                rows="3"
                                placeholder="Tuliskan arahan atau verifikasi penyesuaian jadwal untuk teknisi..."
                                class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                            ></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-border/70">
                            <button
                                type="button"
                                class="rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                                @click="showAcknowledgeModal = false"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="acknowledgeForm.processing"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-600 to-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-xs hover:brightness-105 disabled:opacity-50"
                            >
                                <CheckCircle2 class="size-4" />
                                <span>{{ acknowledgeForm.processing ? 'Menyimpan...' : 'Ketahui & Konfirmasi' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ----------------------------------------------------------------- -->
        <!-- MODAL: Peringatan SOP Gudang (Barang Masuk / Keluar)               -->
        <!-- ----------------------------------------------------------------- -->
        <Teleport to="body">
            <div v-if="showStockRequiredModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div class="relative w-full max-w-md rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                        <div class="flex items-center gap-2.5">
                            <div class="flex size-9 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400">
                                <Package class="size-5" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-foreground">
                                    {{ activeWoForStockRequired?.is_dismantle ? 'SOP: Barang Masuk (Retur) Diperlukan' : 'SOP: Barang Keluar Diperlukan' }}
                                </h3>
                                <p class="text-[11px] text-muted-foreground">
                                    {{ activeWoForStockRequired?.is_dismantle ? 'Penerimaan Perangkat Tarikan ke Gudang' : 'Pengeluaran Perangkat dari Gudang' }}
                                </p>
                            </div>
                        </div>
                        <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="showStockRequiredModal = false">
                            <X class="size-5" />
                        </button>
                    </div>

                    <div class="mt-4 space-y-3">
                        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3.5 text-xs space-y-1.5">
                            <div class="flex items-center justify-between font-bold text-foreground">
                                <span>{{ activeWoForStockRequired?.wo_number }}</span>
                                <span class="rounded bg-amber-500/20 px-1.5 py-0.5 text-[10px] font-extrabold text-amber-700 dark:text-amber-300">
                                    {{ activeWoForStockRequired?.is_dismantle ? 'Belum Ada Barang Masuk' : 'Belum Ada Barang Keluar' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                Pelanggan: <span class="font-semibold text-foreground">{{ activeWoForStockRequired?.customer?.nama_pelanggan }}</span>
                            </p>
                            <p class="mt-2 text-[11px] text-amber-800 dark:text-amber-300 leading-relaxed">
                                <template v-if="activeWoForStockRequired?.is_dismantle">
                                    Sebelum tim teknis mengisi <strong>Laporan Penyelesaian Dismantle</strong>, sistem mewajibkan adanya <strong>proses barang masuk (retur dismantle)</strong> ke gudang terlebih dahulu agar perangkat yang ditarik dari pelanggan tercatat secara akurat di gudang.
                                </template>
                                <template v-else>
                                    Sebelum tim teknis mengisi <strong>Laporan Penyelesaian Instalasi</strong>, sistem mewajibkan adanya <strong>proses pengeluaran barang</strong> terlebih dahulu agar perangkat yang terpasang (Router, ONT/ONU, Radio, Material) tercatat dan tersinkronisasi dari Gudang.
                                </template>
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-border/70 mt-4">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                            @click="showStockRequiredModal = false"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-600 via-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-bold text-white shadow-xs hover:brightness-105 active:scale-95"
                            @click="proceedToStockTransaction"
                        >
                            <Package class="size-4" />
                            <span>{{ activeWoForStockRequired?.is_dismantle ? 'Lakukan Barang Masuk Dulu &rarr;' : 'Lakukan Barang Keluar Dulu &rarr;' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
        <!-- MODAL: Berita Acara & Dokumentasi Request Visit (Teknisi) -->
        <RequestVisitReportModal
            :open="showRequestVisitModal"
            :work-order="activeWoForRequestVisit"
            :warehouse-items="items"
            @close="showRequestVisitModal = false"
            @submitted="showRequestVisitModal = false"
        />
    </div>
</template>
