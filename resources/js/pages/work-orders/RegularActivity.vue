<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    Building2,
    Cable,
    Calendar,
    CalendarCheck2,
    CalendarPlus,
    CheckCircle2,
    Clock,
    ExternalLink,
    Eye,
    FileDown,
    Filter,
    MapPin,
    Phone,
    Play,
    RadioTower,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    User,
    Users,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import CustomerVisitReportModal from '@/components/CustomerVisitReportModal.vue';
import DocxPreviewModal from '@/components/DocxPreviewModal.vue';
import InfraPreventiveReportModal from '@/components/InfraPreventiveReportModal.vue';
import MaintenanceReportModal from '@/components/MaintenanceReportModal.vue';
import PreventiveReportModal from '@/components/PreventiveReportModal.vue';
import SignaturePad from '@/components/SignaturePad.vue';
import { useRole } from '@/composables/useRole';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Reguler Activity', href: '/work-orders/reguler-activity' },
        ],
    },
});

type MaintenanceTicketRow = {
    portego_ticket_id: string;
    ticket_number: string;
    subject: string;
    description: string;
    customer_name: string;
    customer_phone: string | null;
    customer_contact: string | null;
    sid: string | null;
    service_type: string | null;
    type_prefix: string;
    type_name: string;
    type_color: string;
    status_name: string;
    status_color: string;
    priority_name: string | null;
    priority_color: string | null;
    assignee_name: string | null;
    assignee_email: string | null;
    division_name: string | null;
    division_code: string | null;
    area_name: string | null;
    created_by_name: string | null;
    created_at: string | null;
    updated_at: string | null;
    taken_at: string | null;
    resolved_at: string | null;
    closed_at: string | null;
    portego_scheduled_date: string | null;
    portego_scheduled_time: string | null;
    is_pending: boolean;
    pending_reason: string | null;
    portego_url: string;
    local_id: number | null;
    local_status: string | null;
    local_status_label: string | null;
    local_badge_class: string | null;
    local_scheduled_date: string | null;
    assigned_technician_id: number | null;
    assigned_technician: { id: number; name: string; email: string } | null;
    team_technician_ids: number[];
    team_technicians: { id: number; name: string; email: string }[];
    local_notes: string | null;
    local_result_summary: string | null;
    matched_customer?: {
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
    } | null;
    assigner_name: string | null;
    completer_name: string | null;
    started_at: string | null;
    completed_at: string | null;
    can_execute: boolean;
};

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
    team_technician_ids?: number[];
    team_technicians: { id: number; name: string; email: string }[];
    status: string;
    status_label: string;
    badge_class: string;
    started_at: string | null;
    completed_at: string | null;
    notes: string | null;
    result_summary: string | null;
    attachments?: string[];
    assigner_name: string | null;
    completer_name: string | null;
    can_execute: boolean;
};

type CustomerVisitRow = {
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
    visit_cycle: '1_BULAN' | '3_BULAN';
    cycle_label: string;
    quarter_slot: number;
    period_month: string;
    target_week: number;
    is_carry_over: boolean;
    scheduled_date: string | null;
    assigned_technician_id: number | null;
    assigned_technician: { id: number; name: string; email: string } | null;
    team_technician_ids: number[];
    team_technicians: { id: number; name: string; email: string }[];
    status: string;
    status_label: string;
    badge_class: string;
    started_at: string | null;
    completed_at: string | null;
    notes: string | null;
    result_summary: string | null;
    assigner_name: string | null;
    completer_name: string | null;
    can_execute: boolean;
};

type InfraScheduleRow = {
    id: number;
    reference_code: string;
    fiber_optic_segment_id: number;
    segmen_id: string;
    nama_segmen: string;
    area_kota: string;
    klasifikasi: string;
    letak_kabel: string;
    jumlah_core: number;
    panjang_kabel: number;
    target_month: string;
    jumlah_tiang: number;
    jumlah_slack: number;
    odc: string | null;
    jb: string | null;
    odp: string | null;
    period_month: string;
    visit_sequence: number;
    monthly_quota: number;
    target_week: number;
    is_carry_over: boolean;
    scheduled_date: string | null;
    assigned_technician_id: number | null;
    assigned_technician: { id: number; name: string; email: string } | null;
    team_technician_ids: number[];
    team_technicians: { id: number; name: string; email: string }[];
    status: string;
    status_label: string;
    badge_class: string;
    started_at: string | null;
    completed_at: string | null;
    notes: string | null;
    result_summary: string | null;
    assigner_name: string | null;
    completer_name: string | null;
    can_execute: boolean;
};

type WorkingWeek = {
    week: number;
    label: string;
    start_date: string;
    end_date: string;
    range_label: string;
};

type WeeklySummaryRow = {
    week: number;
    label: string;
    range_label: string;
    start_date: string;
    end_date: string;
    is_current: boolean;
    total: number;
    carry_over: number;
    recommended_total: number;
    monthly_count?: number;
    quarterly_count?: number;
    pending: number;
    scheduled: number;
    in_progress: number;
    completed: number;
};

const props = defineProps<{
    schedules: ScheduleRow[];
    summary: {
        month: string;
        total: number;
        pending_schedule: number;
        scheduled: number;
        in_progress: number;
        completed: number;
    };
    btsWeeklySummary: WeeklySummaryRow[];
    customerVisits: CustomerVisitRow[];
    customerVisitSummary: {
        month: string;
        quarter_slot: number;
        quarter_months_label: string;
        total_1_bulan: number;
        total_3_bulan_all: number;
        total_3_bulan_this_month: number;
        total: number;
        pending_schedule: number;
        scheduled: number;
        in_progress: number;
        completed: number;
        monthly_count: number;
        quarterly_count: number;
    };
    customerWeeklySummary: WeeklySummaryRow[];
    infraSchedules: InfraScheduleRow[];
    infraSummary: {
        month: string;
        total_segments: number;
        backbone_slots: number;
        distribusi_slots: number;
        total: number;
        pending_schedule: number;
        scheduled: number;
        in_progress: number;
        completed: number;
    };
    infraWeeklySummary: WeeklySummaryRow[];
    maintenanceTickets: MaintenanceTicketRow[];
    maintenanceSummary: {
        total: number;
        open: number;
        in_progress: number;
        resolved: number;
        scheduled_local: number;
        synced_at: string | null;
        error: string | null;
        configured: boolean;
        types: string[];
        statuses: string[];
    };
    customerOptions?: Array<{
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
    }>;
    warehouseItems?: Array<{
        id: number;
        sku: string;
        name: string;
        type: 'serial' | 'non_serial';
        unit: string;
        remaining: number;
        available_serials: string[];
    }>;
    workingWeeks: WorkingWeek[];
    currentWeek: number;
    selectedWeek: number | null;
    btsOptions: { id: number; nama: string }[];
    technicians: { id: number; name: string }[];
    isTeknisi: boolean;
    filters: {
        tab: 'bts' | 'customers' | 'infra' | 'maintenance';
        month: string;
        status: string;
        visit_cycle: string;
        klasifikasi: string;
        week: string;
        bts_bsc_id: number | null;
        technician_id: number | null;
        q: string;
    };
}>();

const { isSpv, isManager, canSchedule } = useRole();
const page = usePage();
const currentUserName = computed(() => (page.props as any)?.auth?.user?.name || '');

type ValidationTarget = {
    kind: 'bts' | 'customers' | 'infra' | 'maintenance';
    id: number;
    referenceCode: string;
    title: string;
    technicianName: string;
    resultSummary: string | null;
    docxUrl: string | null;
    needsSupervisorSignature: boolean;
    endpoint: string;
};

const showValidationModal = ref(false);
const validationTarget = ref<ValidationTarget | null>(null);
const validationError = ref('');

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
const validationForm = useForm({
    approved: true as boolean,
    notes: '',
    supervisor_signer_name: '',
    supervisor_signature: '',
});

function openValidationModal(target: ValidationTarget) {
    validationTarget.value = target;
    validationError.value = '';
    validationForm.approved = true;
    validationForm.notes = '';
    validationForm.supervisor_signer_name = currentUserName.value;
    validationForm.supervisor_signature = '';
    validationForm.clearErrors();
    showValidationModal.value = true;
}

function submitValidation(approved: boolean) {
    if (!validationTarget.value) return;
    validationError.value = '';

    if (approved && validationTarget.value.needsSupervisorSignature) {
        if (!validationForm.supervisor_signer_name.trim()) {
            validationError.value = 'Nama Atasan wajib diisi.';
            return;
        }
        if (!validationForm.supervisor_signature) {
            validationError.value = 'Tanda Tangan Atasan wajib dibubuhkan untuk menyetujui kegiatan ini.';
            return;
        }
    }

    if (!approved && !validationForm.notes.trim()) {
        validationError.value = 'Tuliskan alasan / catatan revisi untuk tim teknis.';
        return;
    }

    validationForm.approved = approved;
    validationForm.post(validationTarget.value.endpoint, {
        preserveScroll: true,
        onSuccess: () => {
            showValidationModal.value = false;
            validationTarget.value = null;
        },
        onError: (errors) => {
            validationError.value =
                (Object.values(errors)[0] as string) || 'Gagal memproses validasi.';
        },
    });
}

const activeTab = ref<'bts' | 'customers' | 'infra' | 'maintenance'>(props.filters.tab || 'bts');
const month = ref(props.filters.month);
const status = ref(props.filters.status || 'semua');
const visitCycle = ref(props.filters.visit_cycle || 'semua');
const klasifikasi = ref(props.filters.klasifikasi || 'semua');
const targetWeek = ref(props.filters.week || String(props.currentWeek));
const btsId = ref(props.filters.bts_bsc_id ? String(props.filters.bts_bsc_id) : '');
const techId = ref(props.filters.technician_id ? String(props.filters.technician_id) : '');
const search = ref(props.filters.q || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

watch(search, (newVal, oldVal) => {
    if (newVal === oldVal) return;
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
    searchDebounceTimer = setTimeout(() => {
        applyFilters();
    }, 250);
});

onBeforeUnmount(() => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
});

const displayedBtsSchedules = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return props.schedules;
    return props.schedules.filter((s) =>
        [
            s.reference_code,
            s.bts_nama,
            s.bts_alamat,
            s.assigned_technician?.name ?? '',
            ...(s.team_technicians ?? []).map((m) => m.name),
            s.notes ?? '',
            s.result_summary ?? '',
        ].some((val) => String(val).toLowerCase().includes(term)),
    );
});

const displayedCustomerVisits = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return props.customerVisits;
    return props.customerVisits.filter((cv) =>
        [
            cv.reference_code,
            cv.customer_name,
            cv.customer_cid ?? '',
            cv.customer_alamat,
            cv.customer_type,
            cv.customer_bts ?? '',
            cv.assigned_technician?.name ?? '',
            ...(cv.team_technicians ?? []).map((m) => m.name),
            cv.notes ?? '',
            cv.result_summary ?? '',
        ].some((val) => String(val).toLowerCase().includes(term)),
    );
});

const displayedInfraSchedules = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return props.infraSchedules;
    return props.infraSchedules.filter((inf) =>
        [
            inf.reference_code,
            inf.segmen_id,
            inf.nama_segmen,
            inf.area_kota ?? '',
            inf.klasifikasi,
            inf.assigned_technician?.name ?? '',
            ...(inf.team_technicians ?? []).map((m) => m.name),
            inf.notes ?? '',
            inf.result_summary ?? '',
        ].some((val) => String(val).toLowerCase().includes(term)),
    );
});

// Infra Preventive Schedule & Report Modals
const showInfraScheduleModal = ref(false);
const showInfraCompleteModal = ref(false);
const activeInfra = ref<InfraScheduleRow | null>(null);
const scheduleInfraForm = useForm({
    scheduled_date: '',
    assigned_technician_id: '' as string | number,
    team_technician_ids: [] as number[],
    notes: '',
});

// BTS Preventive Schedule Modal (SPV / Manager)
const showBtsScheduleModal = ref(false);
const activeBtsToSchedule = ref<ScheduleRow | null>(null);
const scheduleBtsForm = useForm({
    scheduled_date: '',
    assigned_technician_id: '' as string | number,
    team_technician_ids: [] as number[],
    notes: '',
});

// BTS Preventive Complete Modal
const showCompleteModal = ref(false);
const activeSchedule = ref<ScheduleRow | null>(null);

// Customer Visit Schedule Modal (SPV / Manager)
const showCustomerScheduleModal = ref(false);
const activeCustomerVisit = ref<CustomerVisitRow | null>(null);
const scheduleVisitForm = useForm({
    scheduled_date: '',
    assigned_technician_id: '' as string | number,
    team_technician_ids: [] as number[],
    notes: '',
});

// Customer Visit Complete Modal (6-step Berita Acara + Conota + Word)
const showCustomerCompleteModal = ref(false);

// Maintenance (Portego Read-Only + Local Schedule/Execution)
const maintenanceSearch = ref('');
const maintenanceStatusFilter = ref('semua');
const maintenanceTypeFilter = ref('semua');
const isRefreshingTickets = ref(false);

const filteredMaintenanceTickets = computed(() => {
    const term = maintenanceSearch.value.trim().toLowerCase();
    return (props.maintenanceTickets ?? []).filter((t) => {
        if (maintenanceStatusFilter.value !== 'semua' && t.status_name !== maintenanceStatusFilter.value) {
            return false;
        }
        if (maintenanceTypeFilter.value !== 'semua' && t.type_name !== maintenanceTypeFilter.value) {
            return false;
        }
        if (!term) {
            return true;
        }
        return [
            t.ticket_number,
            t.subject,
            t.description,
            t.customer_name,
            t.sid ?? '',
            t.assignee_name ?? '',
            t.assigned_technician?.name ?? '',
            t.area_name ?? '',
        ].some((val) => val.toLowerCase().includes(term));
    });
});

function refreshPortegoTickets() {
    isRefreshingTickets.value = true;
    router.get(
        '/work-orders/reguler-activity',
        {
            tab: 'maintenance',
            month: month.value,
            refresh_tickets: 1,
        },
        {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                isRefreshingTickets.value = false;
            },
        },
    );
}

const showMaintenanceScheduleModal = ref(false);
const activeMaintenanceTicket = ref<MaintenanceTicketRow | null>(null);
const scheduleMaintenanceForm = useForm({
    portego_ticket_id: '',
    ticket_number: '',
    subject: '',
    customer_name: '',
    sid: '',
    scheduled_date: '',
    assigned_technician_id: '' as string | number,
    team_technician_ids: [] as number[],
    notes: '',
});

function openMaintenanceScheduleModal(t: MaintenanceTicketRow) {
    activeMaintenanceTicket.value = t;
    scheduleMaintenanceForm.portego_ticket_id = t.portego_ticket_id;
    scheduleMaintenanceForm.ticket_number = t.ticket_number;
    scheduleMaintenanceForm.subject = t.subject;
    scheduleMaintenanceForm.customer_name = t.customer_name;
    scheduleMaintenanceForm.sid = t.sid ?? '';
    scheduleMaintenanceForm.scheduled_date = t.local_scheduled_date || new Date().toISOString().slice(0, 10);
    scheduleMaintenanceForm.assigned_technician_id = t.assigned_technician_id ? String(t.assigned_technician_id) : '';
    scheduleMaintenanceForm.team_technician_ids = [...(t.team_technician_ids || [])];
    scheduleMaintenanceForm.notes = t.local_notes || '';
    scheduleMaintenanceForm.clearErrors();
    showMaintenanceScheduleModal.value = true;
}

function toggleMaintenanceTeamMember(techIdNum: number) {
    const idx = scheduleMaintenanceForm.team_technician_ids.indexOf(techIdNum);
    if (idx === -1) {
        scheduleMaintenanceForm.team_technician_ids.push(techIdNum);
    } else {
        scheduleMaintenanceForm.team_technician_ids.splice(idx, 1);
    }
}

function submitMaintenanceSchedule() {
    scheduleMaintenanceForm.post('/work-orders/maintenance/schedule', {
        preserveScroll: true,
        onSuccess: () => {
            showMaintenanceScheduleModal.value = false;
            activeMaintenanceTicket.value = null;
        },
    });
}

function startMaintenance(t: MaintenanceTicketRow) {
    if (!t.local_id) return;
    router.post(
        `/work-orders/maintenance/${t.local_id}/start`,
        {},
        { preserveScroll: true },
    );
}

const showMaintenanceCompleteModal = ref(false);

function openMaintenanceCompleteModal(t: MaintenanceTicketRow) {
    activeMaintenanceTicket.value = t;
    showMaintenanceCompleteModal.value = true;
}

function closeMaintenanceCompleteModal() {
    showMaintenanceCompleteModal.value = false;
    activeMaintenanceTicket.value = null;
}

function isPortegoTicketClosedOrResolved(t: MaintenanceTicketRow): boolean {
    const s = (t.status_name || '').trim().toLowerCase();
    return (
        s === 'resolved' ||
        s === 'closed' ||
        s === 'close' ||
        s === 'done' ||
        Boolean(t.resolved_at) ||
        Boolean(t.closed_at)
    );
}

function formatPortegoDate(val: string | null): string {
    if (!val) return '-';
    const d = new Date(val);
    if (Number.isNaN(d.getTime())) return val;
    return d.toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function switchTab(nextTab: 'bts' | 'customers' | 'infra' | 'maintenance') {
    activeTab.value = nextTab;
    applyFilters();
}

function selectWeek(weekVal: string) {
    targetWeek.value = weekVal;
    applyFilters();
}

function applyFilters() {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }
    router.get(
        '/work-orders/reguler-activity',
        {
            tab: activeTab.value,
            month: month.value,
            status: status.value,
            week: targetWeek.value || 'all',
            visit_cycle: activeTab.value === 'customers' ? visitCycle.value : undefined,
            klasifikasi: activeTab.value === 'infra' ? klasifikasi.value : undefined,
            bts_bsc_id: activeTab.value === 'bts' && btsId.value ? btsId.value : undefined,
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
    visitCycle.value = 'semua';
    klasifikasi.value = 'semua';
    targetWeek.value = String(props.currentWeek);
    btsId.value = '';
    techId.value = '';
    search.value = '';
    applyFilters();
}

// Infra Preventive Actions
function openInfraScheduleModal(inf: InfraScheduleRow) {
    activeInfra.value = inf;
    const defaultWeekObj = props.workingWeeks.find((w) => w.week === inf.target_week);
    scheduleInfraForm.scheduled_date = inf.scheduled_date || defaultWeekObj?.start_date || new Date().toISOString().slice(0, 10);
    scheduleInfraForm.assigned_technician_id = inf.assigned_technician_id ? String(inf.assigned_technician_id) : '';
    scheduleInfraForm.team_technician_ids = [...(inf.team_technician_ids || [])];
    scheduleInfraForm.notes = inf.notes || '';
    scheduleInfraForm.clearErrors();
    showInfraScheduleModal.value = true;
}

function toggleInfraTeamMember(id: number) {
    const idx = scheduleInfraForm.team_technician_ids.indexOf(id);
    if (idx >= 0) {
        scheduleInfraForm.team_technician_ids.splice(idx, 1);
    } else {
        scheduleInfraForm.team_technician_ids.push(id);
    }
}

function submitInfraSchedule() {
    if (!activeInfra.value) return;
    scheduleInfraForm.post(`/work-orders/infra-preventive/${activeInfra.value.id}/schedule`, {
        preserveScroll: true,
        onSuccess: () => {
            showInfraScheduleModal.value = false;
            activeInfra.value = null;
        },
    });
}

function startInfraPreventive(inf: InfraScheduleRow) {
    router.post(`/work-orders/infra-preventive/${inf.id}/start`, {}, { preserveScroll: true });
}

function openInfraCompleteModal(inf: InfraScheduleRow) {
    activeInfra.value = inf;
    showInfraCompleteModal.value = true;
}

function closeInfraCompleteModal() {
    showInfraCompleteModal.value = false;
    activeInfra.value = null;
}

function openBtsScheduleModal(s: ScheduleRow) {
    activeBtsToSchedule.value = s;
    const defaultWeekObj = props.workingWeeks.find((w) => w.week === s.target_week);
    scheduleBtsForm.scheduled_date = s.scheduled_date || defaultWeekObj?.start_date || new Date().toISOString().slice(0, 10);
    scheduleBtsForm.assigned_technician_id = s.assigned_technician_id ? String(s.assigned_technician_id) : '';
    scheduleBtsForm.team_technician_ids = [...(s.team_technician_ids || [])];
    scheduleBtsForm.notes = s.notes || '';
    scheduleBtsForm.clearErrors();
    showBtsScheduleModal.value = true;
}

function toggleBtsTeamMember(id: number) {
    const idx = scheduleBtsForm.team_technician_ids.indexOf(id);
    if (idx >= 0) {
        scheduleBtsForm.team_technician_ids.splice(idx, 1);
    } else {
        scheduleBtsForm.team_technician_ids.push(id);
    }
}

function submitBtsSchedule() {
    if (!activeBtsToSchedule.value) return;
    scheduleBtsForm.post(`/bts-bsc/preventive/${activeBtsToSchedule.value.id}/schedule`, {
        preserveScroll: true,
        onSuccess: () => {
            showBtsScheduleModal.value = false;
            activeBtsToSchedule.value = null;
        },
    });
}

function startActivity(s: ScheduleRow) {
    router.post(`/bts-bsc/preventive/${s.id}/start`, {}, { preserveScroll: true });
}

function openCompleteModal(s: ScheduleRow) {
    activeSchedule.value = s;
    showCompleteModal.value = true;
}

function closeCompleteModal() {
    showCompleteModal.value = false;
    activeSchedule.value = null;
}

// Customer Visit Actions
function openCustomerScheduleModal(cv: CustomerVisitRow) {
    activeCustomerVisit.value = cv;
    const defaultWeekObj = props.workingWeeks.find((w) => w.week === cv.target_week);
    scheduleVisitForm.scheduled_date = cv.scheduled_date || defaultWeekObj?.start_date || new Date().toISOString().slice(0, 10);
    scheduleVisitForm.assigned_technician_id = cv.assigned_technician_id ? String(cv.assigned_technician_id) : '';
    scheduleVisitForm.team_technician_ids = [...(cv.team_technician_ids || [])];
    scheduleVisitForm.notes = cv.notes || '';
    scheduleVisitForm.clearErrors();
    showCustomerScheduleModal.value = true;
}

function toggleTeamMember(id: number) {
    const idx = scheduleVisitForm.team_technician_ids.indexOf(id);
    if (idx >= 0) {
        scheduleVisitForm.team_technician_ids.splice(idx, 1);
    } else {
        scheduleVisitForm.team_technician_ids.push(id);
    }
}

function submitCustomerSchedule() {
    if (!activeCustomerVisit.value) return;
    scheduleVisitForm.post(`/work-orders/customer-visits/${activeCustomerVisit.value.id}/schedule`, {
        preserveScroll: true,
        onSuccess: () => {
            showCustomerScheduleModal.value = false;
            activeCustomerVisit.value = null;
        },
    });
}

function startCustomerVisit(cv: CustomerVisitRow) {
    router.post(`/work-orders/customer-visits/${cv.id}/start`, {}, { preserveScroll: true });
}

function openCustomerCompleteModal(cv: CustomerVisitRow) {
    activeCustomerVisit.value = cv;
    showCustomerCompleteModal.value = true;
}

function closeCustomerCompleteModal() {
    showCustomerCompleteModal.value = false;
    activeCustomerVisit.value = null;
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
                            ? 'Daftar jadwal preventive BTS/BSC dan regular visit pelanggan yang diberikan oleh SPV untuk Anda kerjakan.'
                            : 'Kelola jadwal preventive BTS/BSC serta regular visit pelanggan (/1 Bulan & /3 Bulan) pada bulan berjalan.'
                    }}
                </p>
            </div>

            <div v-if="canSchedule && activeTab === 'bts'" class="flex flex-wrap items-center gap-2">
                <Link
                    href="/bts-bsc"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-[#fb4f00]/25 transition-all hover:brightness-105 active:scale-95"
                >
                    <RadioTower class="size-4" />
                    <span>Atur Jadwal di BTS/BSC</span>
                </Link>
            </div>
        </div>

        <!-- Primary Navigation Tabs: Preventive BTS/BSC vs Regular Visit Pelanggan -->
        <div class="flex flex-wrap items-center gap-2 border-b border-border pb-3">
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-all"
                :class="
                    activeTab === 'bts'
                        ? 'bg-[#fb4f00] text-white shadow-xs'
                        : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                "
                @click="switchTab('bts')"
            >
                <RadioTower class="size-4" />
                <span>Preventive BTS / BSC</span>
                <span
                    class="rounded-full px-2 py-0.5 text-[10px]"
                    :class="activeTab === 'bts' ? 'bg-white/20 text-white' : 'bg-muted text-foreground'"
                >
                    {{ summary.total }}
                </span>
            </button>

            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-all"
                :class="
                    activeTab === 'customers'
                        ? 'bg-[#fb4f00] text-white shadow-xs'
                        : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                "
                @click="switchTab('customers')"
            >
                <Building2 class="size-4" />
                <span>Regular Visit Pelanggan</span>
                <span
                    class="rounded-full px-2 py-0.5 text-[10px]"
                    :class="activeTab === 'customers' ? 'bg-white/20 text-white' : 'bg-muted text-foreground'"
                >
                    {{ customerVisitSummary.total }}
                </span>
            </button>

            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-all"
                :class="
                    activeTab === 'infra'
                        ? 'bg-[#fb4f00] text-white shadow-xs'
                        : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                "
                @click="switchTab('infra')"
            >
                <Cable class="size-4" />
                <span>Preventive Infra</span>
                <span
                    class="rounded-full px-2 py-0.5 text-[10px]"
                    :class="activeTab === 'infra' ? 'bg-white/20 text-white' : 'bg-muted text-foreground'"
                >
                    {{ infraSummary.total }}
                </span>
            </button>

            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-all"
                :class="
                    activeTab === 'maintenance'
                        ? 'bg-[#fb4f00] text-white shadow-xs'
                        : 'border border-border bg-card text-muted-foreground hover:text-foreground'
                "
                @click="switchTab('maintenance')"
            >
                <Wrench class="size-4" />
                <span>Maintenance</span>
                <span
                    class="rounded-full px-2 py-0.5 text-[10px]"
                    :class="activeTab === 'maintenance' ? 'bg-white/20 text-white' : 'bg-muted text-foreground'"
                >
                    {{ maintenanceSummary.total }}
                </span>
            </button>
        </div>

        <!-- Rekomendasi Jadwal per Minggu (Senin - Jumat) -->
        <div v-if="activeTab !== 'maintenance'" class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <Calendar class="size-4 text-[#fb4f00]" />
                    <h2 class="text-xs font-bold text-foreground sm:text-sm">
                        Rekomendasi Jadwal per Minggu ({{ formatMonthLabel(summary.month) }} · Senin–Jumat)
                    </h2>
                </div>
                <button
                    type="button"
                    class="rounded-lg border px-2.5 py-1 text-[11px] font-bold transition-colors"
                    :class="
                        targetWeek === 'all'
                            ? 'border-[#fb4f00] bg-[#fb4f00] text-white'
                            : 'border-border bg-background text-muted-foreground hover:text-foreground'
                    "
                    @click="selectWeek('all')"
                >
                    Tampilkan Semua Minggu
                </button>
            </div>

            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                <button
                    v-for="w in activeTab === 'bts' ? btsWeeklySummary : activeTab === 'customers' ? customerWeeklySummary : infraWeeklySummary"
                    :key="w.week"
                    type="button"
                    class="flex flex-col rounded-xl border p-3 text-left transition-all hover:border-[#fb4f00]/50"
                    :class="
                        targetWeek === String(w.week)
                            ? 'border-[#fb4f00] bg-[#fb4f00]/[0.06] ring-1 ring-[#fb4f00]/30'
                            : 'border-border/80 bg-background/70 hover:bg-muted/30'
                    "
                    @click="selectWeek(String(w.week))"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-extrabold text-foreground">{{ w.label }}</span>
                        <span
                            v-if="w.is_current"
                            class="rounded-full bg-[#fb4f00] px-2 py-0.5 text-[9px] font-bold text-white"
                        >
                            Minggu Ini
                        </span>
                    </div>
                    <span class="mt-0.5 text-[11px] text-muted-foreground">{{ w.range_label }}</span>

                    <div class="mt-2.5 flex items-baseline justify-between border-t border-border/50 pt-2">
                        <div>
                            <span class="text-lg font-extrabold text-foreground">{{ w.recommended_total }}</span>
                            <span class="ml-1 text-[10px] text-muted-foreground">rekomendasi</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-1">
                            <span
                                v-if="!isTeknisi && w.pending > 0"
                                class="rounded bg-slate-500/15 px-1.5 py-0.5 text-[9px] font-bold text-slate-700 dark:text-slate-300"
                            >
                                {{ w.pending }} blm jadwal
                            </span>
                            <span
                                v-if="w.carry_over > 0"
                                class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[9px] font-bold text-amber-700 dark:text-amber-300"
                            >
                                +{{ w.carry_over }} lanjutan
                            </span>
                            <span
                                v-if="w.completed > 0"
                                class="rounded bg-emerald-500/15 px-1.5 py-0.5 text-[9px] font-bold text-emerald-700 dark:text-emerald-300"
                            >
                                {{ w.completed }} selesai
                            </span>
                        </div>
                    </div>
                </button>
            </div>
        </div>

        <!-- ================================================================ -->
        <!-- TAB 1: PREVENTIVE BTS / BSC                                      -->
        <!-- ================================================================ -->
        <template v-if="activeTab === 'bts'">
            <!-- KPI Cards -->
            <div class="grid grid-cols-2 gap-3" :class="isTeknisi ? 'sm:grid-cols-4' : 'sm:grid-cols-5'">
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-muted-foreground">Total Kuota Bulan Ini</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ summary.total }}</p>
                </div>
                <div v-if="!isTeknisi" class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-slate-600 dark:text-slate-300">Menunggu Jadwal SPV</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ summary.pending_schedule }}</p>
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
                        <option v-if="!isTeknisi" value="PENDING_SCHEDULE">Menunggu Jadwal SPV</option>
                        <option value="SCHEDULED">Terjadwal</option>
                        <option value="IN_PROGRESS">Sedang Dikerjakan</option>
                        <option value="WAITING_VALIDATION">Menunggu Validasi</option>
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

            <!-- Daftar Jadwal Preventive BTS/BSC -->
            <div class="grid gap-3">
                <div
                    v-for="s in displayedBtsSchedules"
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
                                <span v-if="s.scheduled_date" class="inline-flex items-center gap-1 font-semibold text-foreground">
                                    <Calendar class="size-3.5 text-[#fb4f00]" />
                                    Jadwal: {{ s.scheduled_date }}
                                </span>
                                <span v-else class="inline-flex items-center gap-1 font-medium text-slate-500">
                                    <Calendar class="size-3.5" />
                                    Rekomendasi Minggu {{ s.target_week }} (belum ditentukan tanggal)
                                </span>
                                <span v-if="s.assigned_technician" class="inline-flex items-center gap-1">
                                    <User class="size-3.5 text-[#fb4f00]" />
                                    Lead: <strong class="text-foreground">{{ s.assigned_technician.name }}</strong>
                                </span>
                                <span v-if="s.team_technicians.length > 0" class="inline-flex items-center gap-1">
                                    <Users class="size-3.5 text-sky-500" />
                                    Tim: {{ s.team_technicians.map((m) => m.name).join(', ') }}
                                </span>
                                <span v-if="s.assigner_name" class="inline-flex items-center gap-1 text-[11px]">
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
                                v-if="(s as any).validation_notes && s.status === 'IN_PROGRESS'"
                                class="mt-2 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-800 dark:text-rose-200"
                            >
                                <span class="font-bold">Catatan Revisi Atasan:</span>
                                {{ (s as any).validation_notes }}
                            </div>

                            <div
                                v-if="s.result_summary"
                                class="mt-2 rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-800 dark:text-emerald-200"
                            >
                                <span class="font-bold">Hasil Kegiatan ({{ s.completed_at }}):</span>
                                {{ s.result_summary }}
                                <div
                                    v-if="s.attachments && s.attachments.length > 0"
                                    class="mt-2 flex flex-wrap gap-2"
                                >
                                    <a
                                        v-for="(img, idx) in s.attachments"
                                        :key="idx"
                                        :href="img"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="overflow-hidden rounded-lg border border-emerald-500/30 bg-background"
                                    >
                                        <img :src="img" alt="Dokumentasi preventive" class="size-16 object-cover" />
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                            <button
                                v-if="canSchedule && (s.status === 'PENDING_SCHEDULE' || s.status === 'SCHEDULED')"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-3.5 py-2 text-xs font-semibold text-[#fb4f00] transition-colors hover:bg-[#fb4f00] hover:text-white"
                                @click="openBtsScheduleModal(s)"
                            >
                                <CalendarPlus class="size-3.5" />
                                {{ s.status === 'PENDING_SCHEDULE' ? 'Jadwalkan SPV' : 'Ubah Jadwal' }}
                            </button>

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
                                v-if="s.status === 'IN_PROGRESS' && s.can_execute"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-emerald-700"
                                @click="openCompleteModal(s)"
                            >
                                <CheckCircle2 class="size-3.5" />
                                Selesai &amp; Isi Hasil
                            </button>

                            <button
                                v-if="s.status === 'WAITING_VALIDATION' && canSchedule"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-purple-700"
                                @click="
                                    openValidationModal({
                                        kind: 'bts',
                                        id: s.id,
                                        referenceCode: s.reference_code,
                                        title: `Preventive BTS/BSC — ${s.bts_nama}`,
                                        technicianName: s.assigned_technician?.name || s.completer_name || '-',
                                        resultSummary: s.result_summary,
                                        docxUrl: (s as any).docx_url || null,
                                        needsSupervisorSignature: true,
                                        endpoint: `/bts-bsc/preventive/${s.id}/validate`,
                                    })
                                "
                            >
                                <ShieldCheck class="size-3.5" />
                                Validasi &amp; TTD Atasan
                            </button>

                            <span
                                v-else-if="s.status === 'WAITING_VALIDATION'"
                                class="inline-flex items-center gap-1 rounded-xl bg-purple-500/10 px-3 py-1.5 text-xs font-bold text-purple-700 dark:text-purple-300"
                            >
                                <ShieldCheck class="size-4" />
                                Menunggu Validasi Atasan
                            </span>

                            <span
                                v-if="s.status === 'COMPLETED'"
                                class="inline-flex items-center gap-1 rounded-xl bg-emerald-500/10 px-3 py-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                            >
                                <CheckCircle2 class="size-4" />
                                Tercatat di Rekap Kegiatan
                            </span>
                            <button
                                v-if="(s as any).docx_url"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3 py-1.5 text-xs font-bold text-indigo-700 hover:bg-indigo-600 hover:text-white transition-colors dark:text-indigo-300"
                                @click="openDocxPreview((s as any).docx_url, `Preview Report — Preventive BTS/BSC`, `${s.reference_code} · ${s.bts_nama}`)"
                            >
                                <Eye class="size-3.5" />
                                <span>Preview (.docx)</span>
                            </button>
                            <a
                                v-if="(s as any).docx_url"
                                :href="(s as any).docx_url"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-600 hover:text-white transition-colors dark:text-sky-300"
                            >
                                <FileDown class="size-3.5" />
                                <span>Unduh Word (.docx)</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div
                    v-if="displayedBtsSchedules.length === 0"
                    class="rounded-2xl border border-border bg-card p-10 text-center text-xs text-muted-foreground"
                >
                    <CalendarCheck2 class="mx-auto mb-2 size-8 text-muted-foreground/40" />
                    <p class="font-semibold text-foreground">
                        Belum ada jadwal Preventive BTS/BSC yang diberikan oleh SPV untuk periode ini.
                    </p>
                    <p class="mt-1">
                        Jadwal akan muncul otomatis di sini setelah SPV / Manager menentukan tanggal dan tim teknisi pada menu Data BTS/BSC.
                    </p>
                </div>
            </div>
        </template>

        <!-- ================================================================ -->
        <!-- TAB 2: REGULAR VISIT PELANGGAN (/1 BULAN & /3 BULAN)             -->
        <!-- ================================================================ -->
        <template v-else-if="activeTab === 'customers'">
            <!-- Info Pembagian Siklus Visit Pelanggan -->
            <div class="rounded-2xl border border-sky-500/30 bg-sky-500/[0.06] p-4 text-xs">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div class="space-y-1">
                        <div class="font-bold text-foreground">
                            Alokasi Regular Visit Pelanggan — {{ formatMonthLabel(customerVisitSummary.month) }}
                        </div>
                        <p class="text-muted-foreground">
                            <strong class="text-emerald-700 dark:text-emerald-300">/1 Bulan: {{ customerVisitSummary.total_1_bulan }} pelanggan</strong>
                            (seluruhnya tampil setiap bulan)
                            &nbsp;·&nbsp;
                            <strong class="text-violet-700 dark:text-violet-300">/3 Bulan: {{ customerVisitSummary.total_3_bulan_this_month }} pelanggan bulan ini</strong>
                            dari akumulasi <strong>{{ customerVisitSummary.total_3_bulan_all }}</strong> pelanggan aktif dibagi 3 bulan
                            (<strong>Kloter {{ customerVisitSummary.quarter_slot }}</strong>: {{ customerVisitSummary.quarter_months_label }}).
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <span class="rounded-full bg-emerald-500/15 px-2.5 py-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                            /1 Bln: {{ customerVisitSummary.monthly_count }}
                        </span>
                        <span class="rounded-full bg-violet-500/15 px-2.5 py-1 text-[11px] font-bold text-violet-700 dark:text-violet-300">
                            /3 Bln: {{ customerVisitSummary.quarterly_count }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- KPI Cards Visit Pelanggan -->
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-muted-foreground">Total Visit Bulan Ini</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ customerVisitSummary.total }}</p>
                </div>
                <div v-if="!isTeknisi" class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-slate-600 dark:text-slate-300">Menunggu Jadwal SPV</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ customerVisitSummary.pending_schedule }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-sky-600 dark:text-sky-400">Terjadwal</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ customerVisitSummary.scheduled }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-amber-600 dark:text-amber-400">Sedang Dikerjakan</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ customerVisitSummary.in_progress }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-emerald-600 dark:text-emerald-400">Selesai</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ customerVisitSummary.completed }}</p>
                </div>
            </div>

            <!-- Filter Bar Visit Pelanggan -->
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <form class="flex flex-wrap items-center gap-2.5" @submit.prevent="applyFilters">
                    <div class="relative min-w-[200px] flex-1">
                        <Search class="pointer-events-none absolute top-2.5 left-3 size-3.5 text-muted-foreground" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari nama pelanggan, CID, alamat, teknisi..."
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
                        v-model="visitCycle"
                        class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                        @change="applyFilters"
                    >
                        <option value="semua">Semua Siklus Visit</option>
                        <option value="1_BULAN">/1 Bulan (Rutin Bulanan)</option>
                        <option value="3_BULAN">/3 Bulan (Kloter Bulan Ini)</option>
                    </select>

                    <select
                        v-model="targetWeek"
                        class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                        @change="applyFilters"
                    >
                        <option value="all">Semua Minggu (M1–M4)</option>
                        <option v-for="w in workingWeeks" :key="w.week" :value="String(w.week)">
                            {{ w.label }} ({{ w.range_label }})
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
                        <option v-if="!isTeknisi" value="PENDING_SCHEDULE">Menunggu Jadwal SPV</option>
                        <option value="SCHEDULED">Terjadwal</option>
                        <option value="IN_PROGRESS">Sedang Dikerjakan</option>
                        <option value="WAITING_VALIDATION">Menunggu Validasi</option>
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

            <!-- Daftar Jadwal Regular Visit Pelanggan -->
            <div class="grid gap-3">
                <div
                    v-for="cv in displayedCustomerVisits"
                    :key="cv.id"
                    class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs transition-all hover:border-[#fb4f00]/30"
                    :class="cv.is_carry_over ? 'border-amber-500/40 bg-amber-500/[0.02]' : ''"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-[#fb4f00]">
                                    {{ cv.reference_code }}
                                </span>
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="cv.badge_class"
                                >
                                    {{ cv.status_label }}
                                </span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="
                                        cv.visit_cycle === '1_BULAN'
                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                            : 'bg-violet-500/15 text-violet-700 dark:text-violet-300'
                                    "
                                >
                                    {{ cv.cycle_label }}
                                </span>
                                <span class="rounded-full border border-border bg-muted/40 px-2 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                    Target Minggu {{ cv.target_week }}
                                </span>
                                <span
                                    v-if="cv.customer_type"
                                    class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold text-foreground"
                                >
                                    {{ cv.customer_type }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-baseline gap-2">
                                <h2 class="text-sm font-bold text-foreground">
                                    {{ cv.customer_name }}
                                </h2>
                                <span v-if="cv.customer_cid" class="font-mono text-[11px] text-muted-foreground">
                                    CID: {{ cv.customer_cid }}
                                </span>
                            </div>

                            <p class="flex items-start gap-1.5 text-xs text-muted-foreground">
                                <MapPin class="mt-0.5 size-3.5 shrink-0" />
                                <span>{{ cv.customer_alamat }}</span>
                            </p>

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 pt-1 text-xs text-muted-foreground">
                                <span v-if="cv.customer_kontak" class="inline-flex items-center gap-1">
                                    <Phone class="size-3.5 text-emerald-600" />
                                    {{ cv.customer_kontak }}
                                </span>
                                <span v-if="cv.customer_bts" class="inline-flex items-center gap-1">
                                    <RadioTower class="size-3.5 text-[#fb4f00]" />
                                    BTS: {{ cv.customer_bts }}
                                </span>
                                <span v-if="cv.scheduled_date" class="inline-flex items-center gap-1 font-semibold text-foreground">
                                    <Calendar class="size-3.5 text-[#fb4f00]" />
                                    Jadwal: {{ cv.scheduled_date }}
                                </span>
                                <span v-if="cv.assigned_technician" class="inline-flex items-center gap-1">
                                    <User class="size-3.5 text-[#fb4f00]" />
                                    Lead: <strong class="text-foreground">{{ cv.assigned_technician.name }}</strong>
                                </span>
                                <span v-if="cv.team_technicians.length > 0" class="inline-flex items-center gap-1">
                                    <Users class="size-3.5 text-sky-500" />
                                    Tim: {{ cv.team_technicians.map((m) => m.name).join(', ') }}
                                </span>
                            </div>

                            <div
                                v-if="cv.notes"
                                class="mt-2 rounded-xl border border-border/60 bg-muted/25 px-3 py-2 text-xs text-foreground"
                            >
                                <span class="font-semibold text-muted-foreground">Instruksi SPV:</span>
                                {{ cv.notes }}
                            </div>

                            <div
                                v-if="(cv as any).validation_notes && cv.status === 'IN_PROGRESS'"
                                class="mt-2 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-800 dark:text-rose-200"
                            >
                                <span class="font-bold">Catatan Revisi Atasan:</span>
                                {{ (cv as any).validation_notes }}
                            </div>

                            <div
                                v-if="cv.result_summary"
                                class="mt-2 rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-800 dark:text-emerald-200"
                            >
                                <span class="font-bold">Hasil Visit ({{ cv.completed_at }}):</span>
                                {{ cv.result_summary }}
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                            <button
                                v-if="canSchedule && (cv.status === 'PENDING_SCHEDULE' || cv.status === 'SCHEDULED')"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-3.5 py-2 text-xs font-semibold text-[#fb4f00] transition-colors hover:bg-[#fb4f00] hover:text-white"
                                @click="openCustomerScheduleModal(cv)"
                            >
                                <CalendarPlus class="size-3.5" />
                                {{ cv.status === 'PENDING_SCHEDULE' ? 'Jadwalkan SPV' : 'Ubah Jadwal' }}
                            </button>

                            <button
                                v-if="cv.status === 'SCHEDULED' && cv.can_execute"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2 text-xs font-semibold text-amber-700 transition-colors hover:bg-amber-500 hover:text-white dark:text-amber-300"
                                @click="startCustomerVisit(cv)"
                            >
                                <Play class="size-3.5" />
                                Mulai Visit
                            </button>

                            <button
                                v-if="cv.status === 'IN_PROGRESS' && cv.can_execute"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-emerald-700"
                                @click="openCustomerCompleteModal(cv)"
                            >
                                <CheckCircle2 class="size-3.5" />
                                Selesai &amp; Isi Hasil
                            </button>

                            <button
                                v-if="cv.status === 'WAITING_VALIDATION' && canSchedule"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-purple-700"
                                @click="
                                    openValidationModal({
                                        kind: 'customers',
                                        id: cv.id,
                                        referenceCode: cv.reference_code,
                                        title: `Regular Visit — ${cv.customer_name}`,
                                        technicianName: cv.assigned_technician?.name || cv.completer_name || '-',
                                        resultSummary: cv.result_summary,
                                        docxUrl: (cv as any).docx_url || null,
                                        needsSupervisorSignature: false,
                                        endpoint: `/work-orders/customer-visits/${cv.id}/validate`,
                                    })
                                "
                            >
                                <ShieldCheck class="size-3.5" />
                                Validasi Laporan
                            </button>

                            <span
                                v-else-if="cv.status === 'WAITING_VALIDATION'"
                                class="inline-flex items-center gap-1 rounded-xl bg-purple-500/10 px-3 py-1.5 text-xs font-bold text-purple-700 dark:text-purple-300"
                            >
                                <ShieldCheck class="size-4" />
                                Menunggu Validasi Atasan
                            </span>

                            <span
                                v-if="cv.status === 'COMPLETED'"
                                class="inline-flex items-center gap-1 rounded-xl bg-emerald-500/10 px-3 py-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                            >
                                <CheckCircle2 class="size-4" />
                                Visit Selesai
                            </span>
                            <button
                                v-if="(cv as any).docx_url"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3 py-1.5 text-xs font-bold text-indigo-700 hover:bg-indigo-600 hover:text-white transition-colors dark:text-indigo-300"
                                @click="openDocxPreview((cv as any).docx_url, `Preview Report — Regular Visit`, `${cv.reference_code} · ${cv.customer_name}`)"
                            >
                                <Eye class="size-3.5" />
                                <span>Preview (.docx)</span>
                            </button>
                            <a
                                v-if="(cv as any).docx_url"
                                :href="(cv as any).docx_url"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-600 hover:text-white transition-colors dark:text-sky-300"
                            >
                                <FileDown class="size-3.5" />
                                <span>Unduh Word (.docx)</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div
                    v-if="displayedCustomerVisits.length === 0"
                    class="rounded-2xl border border-border bg-card p-10 text-center text-xs text-muted-foreground"
                >
                    <Building2 class="mx-auto mb-2 size-8 text-muted-foreground/40" />
                    <p class="font-semibold text-foreground">
                        Tidak ada jadwal Regular Visit Pelanggan untuk filter saat ini.
                    </p>
                    <p class="mt-1">
                        {{
                            isTeknisi
                                ? 'Jadwal visit pelanggan akan muncul di sini setelah SPV / Manager menugaskan Anda.'
                                : 'Coba ubah filter siklus, minggu, status, atau bulan.'
                        }}
                    </p>
                </div>
            </div>
        </template>

        <!-- ================================================================ -->
        <!-- TAB 3: PREVENTIVE INFRA (INFRASTRUKTUR FIBER OPTIK)              -->
        <!-- ================================================================ -->
        <template v-else-if="activeTab === 'infra'">
            <!-- Info Target Visit Bulanan Infra FO -->
            <div class="rounded-2xl border border-indigo-500/30 bg-indigo-500/[0.06] p-4 text-xs">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div class="space-y-1">
                        <div class="font-bold text-foreground">
                            Target Preventive Infrastruktur FO — {{ formatMonthLabel(infraSummary.month) }}
                        </div>
                        <p class="text-muted-foreground">
                            Diambil otomatis dari <strong>Target Month (Visit)</strong> pada <strong>{{ infraSummary.total_segments }} segmen FO</strong>:
                            <strong class="text-[#fb4f00]">Backbone: {{ infraSummary.backbone_slots }} visit</strong>
                            &nbsp;·&nbsp;
                            <strong class="text-sky-600 dark:text-sky-400">Distribusi: {{ infraSummary.distribusi_slots }} visit</strong>
                            (total <strong>{{ infraSummary.total }}</strong> jadwal dibagi merata Minggu 1–4).
                        </p>
                    </div>
                </div>
            </div>

            <!-- KPI Cards Preventive Infra -->
            <div class="grid grid-cols-2 gap-3" :class="isTeknisi ? 'sm:grid-cols-4' : 'sm:grid-cols-5'">
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-muted-foreground">Total Visit Bulan Ini</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ infraSummary.total }}</p>
                </div>
                <div v-if="!isTeknisi" class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-slate-600 dark:text-slate-300">Menunggu Jadwal SPV</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ infraSummary.pending_schedule }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-sky-600 dark:text-sky-400">Terjadwal</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ infraSummary.scheduled }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-amber-600 dark:text-amber-400">Sedang Dikerjakan</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ infraSummary.in_progress }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <span class="text-xs font-medium text-emerald-600 dark:text-emerald-400">Selesai</span>
                    <p class="mt-1.5 text-2xl font-bold text-foreground">{{ infraSummary.completed }}</p>
                </div>
            </div>

            <!-- Filter Bar Preventive Infra -->
            <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                <form class="flex flex-wrap items-center gap-2.5" @submit.prevent="applyFilters">
                    <div class="relative min-w-[200px] flex-1">
                        <Search class="pointer-events-none absolute top-2.5 left-3 size-3.5 text-muted-foreground" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari segmen FO, area/kota, teknisi..."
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
                        v-model="klasifikasi"
                        class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden focus:border-[#fb4f00]"
                        @change="applyFilters"
                    >
                        <option value="semua">Semua Klasifikasi</option>
                        <option value="Backbone">Backbone</option>
                        <option value="Distribusi">Distribusi</option>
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
                        <option v-if="!isTeknisi" value="PENDING_SCHEDULE">Menunggu Jadwal SPV</option>
                        <option value="SCHEDULED">Terjadwal</option>
                        <option value="IN_PROGRESS">Sedang Dikerjakan</option>
                        <option value="WAITING_VALIDATION">Menunggu Validasi</option>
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

            <!-- Daftar Jadwal Preventive Infra -->
            <div class="grid gap-3">
                <div
                    v-for="inf in displayedInfraSchedules"
                    :key="inf.id"
                    class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs transition-all hover:border-[#fb4f00]/30"
                    :class="inf.is_carry_over ? 'border-amber-500/40 bg-amber-500/[0.02]' : ''"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-[#fb4f00]">
                                    {{ inf.reference_code }}
                                </span>
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="inf.badge_class"
                                >
                                    {{ inf.status_label }}
                                </span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="inf.klasifikasi === 'Backbone' ? 'bg-[#fb4f00]/15 text-[#fb4f00]' : 'bg-sky-500/15 text-sky-600 dark:text-sky-400'"
                                >
                                    {{ inf.klasifikasi }} · {{ inf.letak_kabel }}
                                </span>
                                <span class="rounded-full border border-border bg-muted/40 px-2 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                    Visit #{{ inf.visit_sequence }}/{{ inf.monthly_quota }} ({{ inf.target_month }}) · Minggu {{ inf.target_week }}
                                </span>
                                <span
                                    v-if="inf.is_carry_over"
                                    class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300"
                                >
                                    Lanjutan Minggu {{ inf.target_week }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-baseline gap-2">
                                <h2 class="text-sm font-bold text-foreground">
                                    {{ inf.segmen_id }} — {{ inf.nama_segmen }}
                                </h2>
                            </div>

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                <span class="inline-flex items-center gap-1">
                                    <MapPin class="size-3.5 shrink-0" />
                                    {{ inf.area_kota || '-' }}
                                </span>
                                <span>{{ inf.jumlah_core }} Core · {{ Math.round(inf.panjang_kabel).toLocaleString('id-ID') }} m</span>
                                <span v-if="inf.scheduled_date" class="inline-flex items-center gap-1 font-semibold text-foreground">
                                    <Calendar class="size-3.5 text-[#fb4f00]" />
                                    Jadwal: {{ inf.scheduled_date }}
                                </span>
                                <span v-if="inf.assigned_technician" class="inline-flex items-center gap-1">
                                    <User class="size-3.5 text-[#fb4f00]" />
                                    Lead: <strong class="text-foreground">{{ inf.assigned_technician.name }}</strong>
                                </span>
                                <span v-if="inf.team_technicians.length > 0" class="inline-flex items-center gap-1">
                                    <Users class="size-3.5 text-sky-500" />
                                    Tim: {{ inf.team_technicians.map((m) => m.name).join(', ') }}
                                </span>
                            </div>

                            <div
                                v-if="inf.notes"
                                class="mt-2 rounded-xl border border-border/60 bg-muted/25 px-3 py-2 text-xs text-foreground"
                            >
                                <span class="font-semibold text-muted-foreground">Instruksi SPV:</span>
                                {{ inf.notes }}
                            </div>

                            <div
                                v-if="(inf as any).validation_notes && inf.status === 'IN_PROGRESS'"
                                class="mt-2 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-800 dark:text-rose-200"
                            >
                                <span class="font-bold">Catatan Revisi Atasan:</span>
                                {{ (inf as any).validation_notes }}
                            </div>

                            <div
                                v-if="inf.result_summary"
                                class="mt-2 rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-800 dark:text-emerald-200"
                            >
                                <span class="font-bold">Hasil Preventive Infra ({{ inf.completed_at }}):</span>
                                {{ inf.result_summary }}
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                            <button
                                v-if="canSchedule && (inf.status === 'PENDING_SCHEDULE' || inf.status === 'SCHEDULED')"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-3.5 py-2 text-xs font-semibold text-[#fb4f00] transition-colors hover:bg-[#fb4f00] hover:text-white"
                                @click="openInfraScheduleModal(inf)"
                            >
                                <CalendarPlus class="size-3.5" />
                                {{ inf.status === 'PENDING_SCHEDULE' ? 'Jadwalkan SPV' : 'Ubah Jadwal' }}
                            </button>

                            <button
                                v-if="inf.status === 'SCHEDULED' && inf.can_execute"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2 text-xs font-semibold text-amber-700 transition-colors hover:bg-amber-500 hover:text-white dark:text-amber-300"
                                @click="startInfraPreventive(inf)"
                            >
                                <Play class="size-3.5" />
                                Mulai Preventive
                            </button>

                            <button
                                v-if="inf.status === 'IN_PROGRESS' && inf.can_execute"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-emerald-700"
                                @click="openInfraCompleteModal(inf)"
                            >
                                <CheckCircle2 class="size-3.5" />
                                Selesai &amp; Isi Hasil
                            </button>

                            <button
                                v-if="inf.status === 'WAITING_VALIDATION' && canSchedule"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-purple-700"
                                @click="
                                    openValidationModal({
                                        kind: 'infra',
                                        id: inf.id,
                                        referenceCode: inf.reference_code,
                                        title: `Preventive Infra FO — ${inf.segmen_id} (${inf.nama_segmen})`,
                                        technicianName: inf.assigned_technician?.name || inf.completer_name || '-',
                                        resultSummary: inf.result_summary,
                                        docxUrl: (inf as any).docx_url || null,
                                        needsSupervisorSignature: true,
                                        endpoint: `/work-orders/infra-preventive/${inf.id}/validate`,
                                    })
                                "
                            >
                                <ShieldCheck class="size-3.5" />
                                Validasi &amp; TTD Atasan
                            </button>

                            <span
                                v-else-if="inf.status === 'WAITING_VALIDATION'"
                                class="inline-flex items-center gap-1 rounded-xl bg-purple-500/10 px-3 py-1.5 text-xs font-bold text-purple-700 dark:text-purple-300"
                            >
                                <ShieldCheck class="size-4" />
                                Menunggu Validasi Atasan
                            </span>

                            <span
                                v-if="inf.status === 'COMPLETED'"
                                class="inline-flex items-center gap-1 rounded-xl bg-emerald-500/10 px-3 py-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                            >
                                <CheckCircle2 class="size-4" />
                                Preventive Selesai
                            </span>
                            <button
                                v-if="(inf as any).docx_url"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3 py-1.5 text-xs font-bold text-indigo-700 hover:bg-indigo-600 hover:text-white transition-colors dark:text-indigo-300"
                                @click="openDocxPreview((inf as any).docx_url, `Preview Report — Preventive Infra FO`, `${inf.reference_code} · ${inf.segmen_id}`)"
                            >
                                <Eye class="size-3.5" />
                                <span>Preview (.docx)</span>
                            </button>
                            <a
                                v-if="(inf as any).docx_url"
                                :href="(inf as any).docx_url"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-600 hover:text-white transition-colors dark:text-sky-300"
                            >
                                <FileDown class="size-3.5" />
                                <span>Unduh Word (.docx)</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div
                    v-if="displayedInfraSchedules.length === 0"
                    class="rounded-2xl border border-border bg-card p-10 text-center text-xs text-muted-foreground"
                >
                    <Cable class="mx-auto mb-2 size-8 text-muted-foreground/40" />
                    <p class="font-semibold text-foreground">
                        Tidak ada jadwal Preventive Infra untuk filter saat ini.
                    </p>
                    <p class="mt-1">
                        {{
                            isTeknisi
                                ? 'Jadwal Preventive Infra akan muncul setelah SPV / Manager menugaskan Anda.'
                                : 'Coba ubah filter minggu, klasifikasi, status, atau bulan.'
                        }}
                    </p>
                </div>
            </div>
        </template>

        <!-- TAB 4: MAINTENANCE (GET READ-ONLY DARI PORTEGO TICKETING) -->
        <template v-else-if="activeTab === 'maintenance'">
            <!-- Source Banner -->
            <div class="flex flex-col gap-3 rounded-2xl border border-sky-500/25 bg-sky-500/5 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-2.5 text-xs">
                    <div class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-600 dark:text-sky-400">
                        <Wrench class="size-4" />
                    </div>
                    <div>
                        <p class="font-bold text-foreground">
                            Tiket Maintenance · BLiP Ticketing System (Portego)
                            <span class="ml-1.5 rounded-full bg-sky-500/15 px-2 py-0.5 text-[10px] font-bold text-sky-600 dark:text-sky-400">
                                Read-Only GET
                            </span>
                        </p>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Data tiket ditarik langsung dari <span class="font-semibold text-foreground">portego.blip.co.id</span> tanpa mengubah atau mengambil tiket di Portego.
                            <span v-if="maintenanceSummary.synced_at" class="ml-1">
                                · Sinkron terakhir: <span class="font-medium text-foreground">{{ maintenanceSummary.synced_at }}</span>
                            </span>
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :disabled="isRefreshingTickets"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#fb4f00] px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-all hover:bg-[#e24600] active:scale-95 disabled:opacity-60"
                        @click="refreshPortegoTickets"
                    >
                        <RefreshCw class="size-3.5" :class="{ 'animate-spin': isRefreshingTickets }" />
                        <span>{{ isRefreshingTickets ? 'Menarik...' : 'Refresh Tiket' }}</span>
                    </button>
                    <a
                        href="https://portego.blip.co.id/tickets"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-card px-3 py-2 text-xs font-semibold text-foreground transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00]"
                    >
                        <span>Buka Portego</span>
                        <ExternalLink class="size-3.5" />
                    </a>
                </div>
            </div>

            <!-- Error Banner if Portego unreachable -->
            <div
                v-if="maintenanceSummary.error"
                class="flex items-start gap-2.5 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-300"
            >
                <AlertCircle class="mt-0.5 size-4 shrink-0" />
                <div>
                    <p class="font-bold">Gagal Menarik Data Tiket Portego</p>
                    <p class="mt-0.5">{{ maintenanceSummary.error }}</p>
                </div>
            </div>

            <!-- Maintenance KPI Cards -->
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <p class="text-[11px] font-medium text-muted-foreground">Total Tiket Portego</p>
                    <p class="mt-1 text-2xl font-extrabold text-foreground">{{ maintenanceSummary.total }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <p class="text-[11px] font-medium text-sky-600 dark:text-sky-400">Open / Pending</p>
                    <p class="mt-1 text-2xl font-extrabold text-foreground">{{ maintenanceSummary.open }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <p class="text-[11px] font-medium text-amber-600 dark:text-amber-400">In Progress</p>
                    <p class="mt-1 text-2xl font-extrabold text-foreground">{{ maintenanceSummary.in_progress }}</p>
                </div>
                <div class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs">
                    <p class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">Resolved / Closed</p>
                    <p class="mt-1 text-2xl font-extrabold text-foreground">{{ maintenanceSummary.resolved }}</p>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="flex flex-wrap items-center gap-2.5 rounded-2xl border border-border/80 bg-card p-3.5 shadow-2xs">
                <div class="relative min-w-[220px] flex-1">
                    <Search class="pointer-events-none absolute top-2.5 left-3 size-3.5 text-muted-foreground" />
                    <input
                        v-model="maintenanceSearch"
                        type="text"
                        placeholder="Cari nomor tiket, pelanggan, SID, subjek, assignee..."
                        class="w-full rounded-xl border border-border bg-background py-2 pr-3 pl-9 text-xs outline-hidden focus:border-[#fb4f00]"
                    />
                </div>

                <select
                    v-model="maintenanceStatusFilter"
                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium outline-hidden focus:border-[#fb4f00]"
                >
                    <option value="semua">Semua Status Portego</option>
                    <option v-for="st in maintenanceSummary.statuses" :key="st" :value="st">
                        {{ st }}
                    </option>
                </select>

                <select
                    v-model="maintenanceTypeFilter"
                    class="rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium outline-hidden focus:border-[#fb4f00]"
                >
                    <option value="semua">Semua Tipe Tiket</option>
                    <option v-for="tp in maintenanceSummary.types" :key="tp" :value="tp">
                        {{ tp }}
                    </option>
                </select>

                <button
                    v-if="maintenanceSearch || maintenanceStatusFilter !== 'semua' || maintenanceTypeFilter !== 'semua'"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-xl border border-border bg-background px-3 py-2 text-xs font-medium text-muted-foreground hover:text-foreground"
                    @click="
                        maintenanceSearch = '';
                        maintenanceStatusFilter = 'semua';
                        maintenanceTypeFilter = 'semua';
                    "
                >
                    <RotateCcw class="size-3.5" />
                    <span>Reset</span>
                </button>
            </div>

            <!-- Ticket Cards List -->
            <div class="space-y-3">
                <div
                    v-for="t in filteredMaintenanceTickets"
                    :key="t.portego_ticket_id"
                    class="rounded-2xl border border-border/80 bg-card p-4 shadow-2xs transition-colors hover:border-[#fb4f00]/30"
                >
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <!-- Top Badges -->
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-mono text-xs font-extrabold text-[#fb4f00]">
                                    {{ t.ticket_number }}
                                </span>
                                <span
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-bold text-white"
                                    :style="{ backgroundColor: t.status_color || '#3b82f6' }"
                                >
                                    {{ t.status_name }}
                                </span>
                                <span
                                    class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                    :style="{ borderColor: (t.type_color || '#64748b') + '55', color: t.type_color || '#64748b' }"
                                >
                                    {{ t.type_name }}
                                </span>
                                <span
                                    v-if="t.area_name"
                                    class="inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold text-muted-foreground"
                                >
                                    {{ t.area_name }}<template v-if="t.division_code"> · {{ t.division_code }}</template>
                                </span>
                                <span
                                    v-if="t.local_status"
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-bold"
                                    :class="t.local_badge_class"
                                >
                                    Lokal: {{ t.local_status_label }}
                                </span>
                                <span
                                    v-if="t.matched_customer"
                                    class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300"
                                >
                                    ✓ Sinkron DB<template v-if="t.matched_customer.cid"> · CID {{ t.matched_customer.cid }}</template>
                                </span>
                                <span
                                    v-else-if="t.sid"
                                    class="inline-flex items-center rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300"
                                >
                                    SID belum di Data Pelanggan
                                </span>
                            </div>

                            <!-- Customer & Subject -->
                            <div>
                                <h3 class="text-sm font-bold text-foreground">
                                    {{ t.matched_customer?.nama_pelanggan || t.customer_name }}
                                    <span v-if="t.sid" class="ml-1.5 font-mono text-[11px] font-medium text-muted-foreground">
                                        SID: {{ t.sid }}
                                    </span>
                                </h3>
                                <p v-if="t.matched_customer?.alamat" class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <MapPin class="size-3 shrink-0 text-[#fb4f00]" />
                                    <span>{{ t.matched_customer.alamat }}</span>
                                    <span v-if="t.matched_customer.bandwidth_main" class="ml-1 font-semibold text-foreground">
                                        · {{ t.matched_customer.bandwidth_main }} Mbps
                                    </span>
                                    <span v-if="(t.matched_customer.existing_devices?.length ?? 0) > 0" class="ml-1 font-semibold text-sky-600 dark:text-sky-400">
                                        · {{ t.matched_customer.existing_devices?.length }} aset terdaftar
                                    </span>
                                </p>
                                <p class="text-xs font-semibold text-foreground/90">
                                    {{ t.subject }}
                                    <span v-if="t.service_type" class="ml-1.5 font-normal text-muted-foreground">
                                        · {{ t.service_type }}
                                    </span>
                                </p>
                                <p v-if="t.description" class="mt-1 line-clamp-3 text-xs text-muted-foreground">
                                    {{ t.description }}
                                </p>
                            </div>

                            <!-- Metadata Row -->
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-0.5 text-[11px] text-muted-foreground">
                                <span v-if="t.assignee_name" class="inline-flex items-center gap-1 font-medium text-foreground">
                                    <User class="size-3.5 text-sky-500" />
                                    PIC Portego: {{ t.assignee_name }}
                                </span>
                                <span v-if="t.customer_phone" class="inline-flex items-center gap-1">
                                    <Phone class="size-3.5 text-emerald-500" />
                                    {{ t.customer_phone }}
                                </span>
                                <span v-if="t.created_at" class="inline-flex items-center gap-1">
                                    <Clock class="size-3.5" />
                                    Dibuat: {{ formatPortegoDate(t.created_at) }}
                                </span>
                                <span v-if="t.local_scheduled_date" class="inline-flex items-center gap-1 font-semibold text-[#fb4f00]">
                                    <Calendar class="size-3.5" />
                                    Jadwal Tim: {{ t.local_scheduled_date }}
                                </span>
                                <span v-if="t.assigned_technician" class="inline-flex items-center gap-1 font-semibold text-foreground">
                                    <Users class="size-3.5 text-[#fb4f00]" />
                                    Lead: {{ t.assigned_technician.name }}
                                    <template v-if="t.team_technicians.length">
                                        (+{{ t.team_technicians.map((m) => m.name).join(', ') }})
                                    </template>
                                </span>
                            </div>

                            <!-- Local Notes / Result -->
                            <div
                                v-if="t.local_notes"
                                class="rounded-xl bg-muted/50 px-3 py-2 text-[11px] text-muted-foreground"
                            >
                                <span class="font-semibold text-foreground">Catatan Penjadwalan:</span> {{ t.local_notes }}
                            </div>
                            <div
                                v-if="(t as any).validation_notes && t.local_status === 'IN_PROGRESS'"
                                class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-[11px] text-rose-800 dark:text-rose-200"
                            >
                                <span class="font-bold">Catatan Revisi Atasan:</span> {{ (t as any).validation_notes }}
                            </div>
                            <div
                                v-if="t.local_result_summary"
                                class="rounded-xl border border-emerald-500/20 bg-emerald-500/5 px-3 py-2 text-[11px] text-emerald-700 dark:text-emerald-300"
                            >
                                <span class="font-bold">Hasil Maintenance:</span> {{ t.local_result_summary }}
                            </div>
                        </div>

                        <!-- Actions (Read-only link + Local Schedule / Execute) -->
                        <div class="flex shrink-0 flex-wrap items-center gap-2 lg:flex-col lg:items-end">
                            <a
                                :href="t.portego_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00]"
                            >
                                <span>Detail Portego</span>
                                <ExternalLink class="size-3.5" />
                            </a>

                            <button
                                v-if="canSchedule && t.local_status !== 'COMPLETED' && t.local_status !== 'WAITING_VALIDATION' && !isPortegoTicketClosedOrResolved(t)"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-[#fb4f00]/40 bg-[#fb4f00]/10 px-3 py-1.5 text-xs font-bold text-[#fb4f00] transition-colors hover:bg-[#fb4f00] hover:text-white"
                                @click="openMaintenanceScheduleModal(t)"
                            >
                                <CalendarPlus class="size-3.5" />
                                <span>{{ t.local_id ? 'Ubah Jadwal Tim' : 'Jadwalkan Tim' }}</span>
                            </button>

                            <button
                                v-if="t.local_id && t.local_status === 'WAITING_VALIDATION' && canSchedule"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-3.5 py-1.5 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-purple-700"
                                @click="
                                    openValidationModal({
                                        kind: 'maintenance',
                                        id: t.local_id,
                                        referenceCode: t.ticket_number,
                                        title: `Maintenance — ${t.matched_customer?.nama_pelanggan || t.customer_name}`,
                                        technicianName: t.assigned_technician?.name || t.completer_name || '-',
                                        resultSummary: t.local_result_summary,
                                        docxUrl: (t as any).docx_url || null,
                                        needsSupervisorSignature: false,
                                        endpoint: `/work-orders/maintenance/${t.local_id}/validate`,
                                    })
                                "
                            >
                                <ShieldCheck class="size-3.5" />
                                <span>Validasi Laporan</span>
                            </button>

                            <span
                                v-else-if="t.local_status === 'WAITING_VALIDATION'"
                                class="inline-flex items-center gap-1 rounded-xl bg-purple-500/10 px-3 py-1.5 text-xs font-bold text-purple-700 dark:text-purple-300"
                            >
                                <ShieldCheck class="size-4" />
                                Menunggu Validasi Atasan
                            </span>

                            <button
                                v-if="t.local_id && t.local_status === 'SCHEDULED' && t.can_execute"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-indigo-700"
                                @click="startMaintenance(t)"
                            >
                                <Play class="size-3.5" />
                                <span>Mulai Maintenance</span>
                            </button>

                            <button
                                v-if="t.local_id && t.local_status === 'IN_PROGRESS' && t.can_execute"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-emerald-700"
                                @click="openMaintenanceCompleteModal(t)"
                            >
                                <CheckCircle2 class="size-3.5" />
                                <span>Selesai &amp; Isi Hasil</span>
                            </button>

                            <button
                                v-if="(t as any).docx_url"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3 py-1.5 text-xs font-bold text-indigo-700 hover:bg-indigo-600 hover:text-white transition-colors dark:text-indigo-300"
                                @click="openDocxPreview((t as any).docx_url, `Preview Report — Maintenance`, `${t.ticket_number} · ${t.matched_customer?.nama_pelanggan || t.customer_name}`)"
                            >
                                <Eye class="size-3.5" />
                                <span>Preview (.docx)</span>
                            </button>
                            <a
                                v-if="(t as any).docx_url"
                                :href="(t as any).docx_url"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-600 hover:text-white transition-colors dark:text-sky-300"
                            >
                                <FileDown class="size-3.5" />
                                <span>Unduh Word (.docx)</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div
                    v-if="filteredMaintenanceTickets.length === 0"
                    class="rounded-2xl border border-border bg-card p-10 text-center text-xs text-muted-foreground"
                >
                    <Wrench class="mx-auto mb-2 size-8 text-muted-foreground/40" />
                    <p class="font-semibold text-foreground">
                        Tidak ada tiket Maintenance yang sesuai filter.
                    </p>
                    <p class="mt-1">
                        {{
                            isTeknisi
                                ? 'Tiket akan tampil jika PIC Portego sesuai email Anda atau sudah dijadwalkan oleh SPV/Coordinator.'
                                : 'Klik Refresh Tiket untuk menarik data terbaru dari BLiP Ticketing System.'
                        }}
                    </p>
                </div>
            </div>
        </template>
    </div>

    <!-- Modal Penjadwalan Tim Maintenance (Lokal) -->
    <div
        v-if="showMaintenanceScheduleModal && activeMaintenanceTicket"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
    >
        <div class="w-full max-w-lg rounded-2xl border border-border bg-card shadow-xl">
            <div class="flex items-center justify-between border-b border-border px-5 py-4">
                <div>
                    <h3 class="text-sm font-bold text-foreground">
                        Jadwalkan Tim Maintenance — {{ activeMaintenanceTicket.ticket_number }}
                    </h3>
                    <p class="text-[11px] text-muted-foreground">
                        {{ activeMaintenanceTicket.customer_name }} · Penjadwalan lokal (tidak mengubah tiket Portego)
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                    @click="showMaintenanceScheduleModal = false"
                >
                    <X class="size-4" />
                </button>
            </div>
            <form class="space-y-4 p-5" @submit.prevent="submitMaintenanceSchedule">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-foreground">Tanggal Penjadwalan *</label>
                    <input
                        v-model="scheduleMaintenanceForm.scheduled_date"
                        type="date"
                        required
                        class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                    />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-foreground">Teknisi Lead *</label>
                    <select
                        v-model="scheduleMaintenanceForm.assigned_technician_id"
                        required
                        class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                    >
                        <option value="">-- Pilih Teknisi Lead --</option>
                        <option v-for="tech in technicians" :key="tech.id" :value="tech.id">
                            {{ tech.name }}
                        </option>
                    </select>
                </div>
                <div v-if="technicians.length > 1">
                    <label class="mb-1.5 block text-xs font-semibold text-foreground">Anggota Tim Tambahan (Opsional)</label>
                    <div class="flex max-h-32 flex-wrap gap-1.5 overflow-y-auto rounded-xl border border-border bg-background p-2">
                        <button
                            v-for="tech in technicians.filter((t) => String(t.id) !== String(scheduleMaintenanceForm.assigned_technician_id))"
                            :key="tech.id"
                            type="button"
                            class="rounded-lg px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                scheduleMaintenanceForm.team_technician_ids.includes(tech.id)
                                    ? 'bg-[#fb4f00] text-white'
                                    : 'bg-muted text-muted-foreground hover:text-foreground'
                            "
                            @click="toggleMaintenanceTeamMember(tech.id)"
                        >
                            {{ tech.name }}
                        </button>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-foreground">Instruksi / Catatan</label>
                    <textarea
                        v-model="scheduleMaintenanceForm.notes"
                        rows="3"
                        placeholder="Catatan penanganan untuk tim teknis..."
                        class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-[#fb4f00]"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2 border-t border-border pt-3">
                    <button
                        type="button"
                        class="rounded-xl border border-border px-4 py-2 text-xs font-semibold text-foreground hover:bg-muted"
                        @click="showMaintenanceScheduleModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="scheduleMaintenanceForm.processing"
                        class="rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-bold text-white hover:bg-[#e24600] disabled:opacity-60"
                    >
                        {{ scheduleMaintenanceForm.processing ? 'Menyimpan...' : 'Simpan Jadwal' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Form Maintenance (Perbaikan Gangguan & Laporan RFO + Conota + TTD + Word) -->
    <MaintenanceReportModal
        :open="showMaintenanceCompleteModal"
        :ticket="activeMaintenanceTicket"
        :customer-options="customerOptions"
        :warehouse-items="warehouseItems"
        @close="closeMaintenanceCompleteModal"
    />

    <!-- Modal Checklist & Photo Dokumentasi Preventive BTS/BSC -->
    <PreventiveReportModal
        :open="showCompleteModal"
        :schedule="activeSchedule"
        @close="closeCompleteModal"
    />

    <!-- Modal Penjadwalan Preventive BTS/BSC (SPV / Manager) -->
    <div
        v-if="showBtsScheduleModal && activeBtsToSchedule"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
    >
        <div class="w-full max-w-lg rounded-2xl border border-border bg-card shadow-xl">
            <div class="flex items-center justify-between border-b border-border px-5 py-4">
                <div>
                    <h3 class="text-sm font-bold text-foreground">
                        Atur Jadwal Preventive — {{ activeBtsToSchedule.bts_nama }}
                    </h3>
                    <p class="text-[11px] text-muted-foreground">
                        {{ activeBtsToSchedule.reference_code }} · Visit #{{ activeBtsToSchedule.visit_sequence }}/{{ activeBtsToSchedule.bts_quota }} · Rekomendasi Minggu {{ activeBtsToSchedule.target_week }} (Senin–Jumat)
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-muted-foreground hover:bg-muted"
                    @click="showBtsScheduleModal = false"
                >
                    <X class="size-4" />
                </button>
            </div>

            <form class="space-y-4 p-5 text-xs" @submit.prevent="submitBtsSchedule">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="font-semibold text-foreground">Tanggal Preventive (Senin–Jumat) *</label>
                        <input
                            v-model="scheduleBtsForm.scheduled_date"
                            type="date"
                            required
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        />
                        <p v-if="scheduleBtsForm.errors.scheduled_date" class="mt-1 text-[11px] text-rose-600">
                            {{ scheduleBtsForm.errors.scheduled_date }}
                        </p>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">Teknisi Utama (Lead) *</label>
                        <select
                            v-model="scheduleBtsForm.assigned_technician_id"
                            required
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        >
                            <option value="">-- Pilih Teknisi --</option>
                            <option v-for="t in technicians" :key="t.id" :value="String(t.id)">
                                {{ t.name }}
                            </option>
                        </select>
                        <p v-if="scheduleBtsForm.errors.assigned_technician_id" class="mt-1 text-[11px] text-rose-600">
                            {{ scheduleBtsForm.errors.assigned_technician_id }}
                        </p>
                    </div>
                </div>

                <div v-if="technicians.length > 1">
                    <label class="font-semibold text-foreground">Anggota Tim Pendamping (Opsional)</label>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <button
                            v-for="t in technicians.filter((u) => String(u.id) !== String(scheduleBtsForm.assigned_technician_id))"
                            :key="t.id"
                            type="button"
                            class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                scheduleBtsForm.team_technician_ids.includes(t.id)
                                    ? 'border-[#fb4f00] bg-[#fb4f00]/15 text-[#fb4f00]'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            "
                            @click="toggleBtsTeamMember(t.id)"
                        >
                            {{ t.name }}
                        </button>
                    </div>
                </div>

                <div>
                    <label class="font-semibold text-foreground">Instruksi / Catatan SPV</label>
                    <textarea
                        v-model="scheduleBtsForm.notes"
                        rows="2"
                        placeholder="Mis: Cek kelistrikan, UPS, grounding, suhu ruangan, dan dokumentasi..."
                        class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                    ></textarea>
                </div>

                <div class="flex justify-end gap-2 border-t border-border pt-3">
                    <button
                        type="button"
                        class="rounded-xl border border-border px-4 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted"
                        @click="showBtsScheduleModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#e54800] disabled:opacity-50"
                        :disabled="scheduleBtsForm.processing"
                    >
                        {{ scheduleBtsForm.processing ? 'Menyimpan...' : 'Simpan Jadwal' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Penjadwalan Regular Visit Pelanggan (SPV / Manager) -->
    <div
        v-if="showCustomerScheduleModal && activeCustomerVisit"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
    >
        <div class="w-full max-w-lg rounded-2xl border border-border bg-card shadow-xl">
            <div class="flex items-center justify-between border-b border-border px-5 py-4">
                <div>
                    <h3 class="text-sm font-bold text-foreground">
                        Atur Jadwal Regular Visit — {{ activeCustomerVisit.customer_name }}
                    </h3>
                    <p class="text-[11px] text-muted-foreground">
                        {{ activeCustomerVisit.reference_code }} · {{ activeCustomerVisit.cycle_label }} · Target Minggu {{ activeCustomerVisit.target_week }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-muted-foreground hover:bg-muted"
                    @click="showCustomerScheduleModal = false"
                >
                    <X class="size-4" />
                </button>
            </div>

            <form class="space-y-4 p-5 text-xs" @submit.prevent="submitCustomerSchedule">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="font-semibold text-foreground">Tanggal Kunjungan *</label>
                        <input
                            v-model="scheduleVisitForm.scheduled_date"
                            type="date"
                            required
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        />
                        <p v-if="scheduleVisitForm.errors.scheduled_date" class="mt-1 text-[11px] text-rose-600">
                            {{ scheduleVisitForm.errors.scheduled_date }}
                        </p>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">Teknisi Utama (Lead) *</label>
                        <select
                            v-model="scheduleVisitForm.assigned_technician_id"
                            required
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        >
                            <option value="">-- Pilih Teknisi --</option>
                            <option v-for="t in technicians" :key="t.id" :value="String(t.id)">
                                {{ t.name }}
                            </option>
                        </select>
                        <p v-if="scheduleVisitForm.errors.assigned_technician_id" class="mt-1 text-[11px] text-rose-600">
                            {{ scheduleVisitForm.errors.assigned_technician_id }}
                        </p>
                    </div>
                </div>

                <div v-if="technicians.length > 1">
                    <label class="font-semibold text-foreground">Anggota Tim Pendamping (Opsional)</label>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <button
                            v-for="t in technicians.filter((u) => String(u.id) !== String(scheduleVisitForm.assigned_technician_id))"
                            :key="t.id"
                            type="button"
                            class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                scheduleVisitForm.team_technician_ids.includes(t.id)
                                    ? 'border-[#fb4f00] bg-[#fb4f00]/15 text-[#fb4f00]'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            "
                            @click="toggleTeamMember(t.id)"
                        >
                            {{ t.name }}
                        </button>
                    </div>
                </div>

                <div>
                    <label class="font-semibold text-foreground">Instruksi / Catatan SPV</label>
                    <textarea
                        v-model="scheduleVisitForm.notes"
                        rows="2"
                        placeholder="Mis: Cek kualitas redaman, perangkat ONT/router, kebersihan rack..."
                        class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                    ></textarea>
                </div>

                <div class="flex justify-end gap-2 border-t border-border pt-3">
                    <button
                        type="button"
                        class="rounded-xl border border-border px-4 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted"
                        @click="showCustomerScheduleModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#e54800] disabled:opacity-50"
                        :disabled="scheduleVisitForm.processing"
                    >
                        {{ scheduleVisitForm.processing ? 'Menyimpan...' : 'Simpan Jadwal' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Berita Acara 6-Langkah & Dokumentasi Word Regular Visit Pelanggan -->
    <CustomerVisitReportModal
        :open="showCustomerCompleteModal"
        :schedule="activeCustomerVisit"
        @close="closeCustomerCompleteModal"
    />

    <!-- Modal Penjadwalan Preventive Infra (SPV / Manager) -->
    <div
        v-if="showInfraScheduleModal && activeInfra"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
    >
        <div class="w-full max-w-lg rounded-2xl border border-border bg-card shadow-xl">
            <div class="flex items-center justify-between border-b border-border px-5 py-4">
                <div>
                    <h3 class="text-sm font-bold text-foreground">
                        Atur Jadwal Preventive Infra — {{ activeInfra.segmen_id }}
                    </h3>
                    <p class="text-[11px] text-muted-foreground">
                        {{ activeInfra.nama_segmen }} · Visit #{{ activeInfra.visit_sequence }}/{{ activeInfra.monthly_quota }} · Minggu {{ activeInfra.target_week }} (Senin–Jumat)
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-muted-foreground hover:bg-muted"
                    @click="showInfraScheduleModal = false"
                >
                    <X class="size-4" />
                </button>
            </div>

            <form class="space-y-4 p-5 text-xs" @submit.prevent="submitInfraSchedule">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="font-semibold text-foreground">Tanggal Preventive (Senin–Jumat) *</label>
                        <input
                            v-model="scheduleInfraForm.scheduled_date"
                            type="date"
                            required
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        />
                        <p v-if="scheduleInfraForm.errors.scheduled_date" class="mt-1 text-[11px] text-rose-600">
                            {{ scheduleInfraForm.errors.scheduled_date }}
                        </p>
                    </div>

                    <div>
                        <label class="font-semibold text-foreground">Teknisi Utama (Lead) *</label>
                        <select
                            v-model="scheduleInfraForm.assigned_technician_id"
                            required
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                        >
                            <option value="">-- Pilih Teknisi --</option>
                            <option v-for="t in technicians" :key="t.id" :value="String(t.id)">
                                {{ t.name }}
                            </option>
                        </select>
                        <p v-if="scheduleInfraForm.errors.assigned_technician_id" class="mt-1 text-[11px] text-rose-600">
                            {{ scheduleInfraForm.errors.assigned_technician_id }}
                        </p>
                    </div>
                </div>

                <div v-if="technicians.length > 1">
                    <label class="font-semibold text-foreground">Anggota Tim Pendamping (Opsional)</label>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <button
                            v-for="t in technicians.filter((u) => String(u.id) !== String(scheduleInfraForm.assigned_technician_id))"
                            :key="t.id"
                            type="button"
                            class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                scheduleInfraForm.team_technician_ids.includes(t.id)
                                    ? 'border-[#fb4f00] bg-[#fb4f00]/15 text-[#fb4f00]'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            "
                            @click="toggleInfraTeamMember(t.id)"
                        >
                            {{ t.name }}
                        </button>
                    </div>
                </div>

                <div>
                    <label class="font-semibold text-foreground">Instruksi / Catatan SPV</label>
                    <textarea
                        v-model="scheduleInfraForm.notes"
                        rows="2"
                        placeholder="Mis: Cek kelayakan kabel, tiang, slack, ODC/JB/ODP, dan ukur redaman..."
                        class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:outline-none"
                    ></textarea>
                </div>

                <div class="flex justify-end gap-2 border-t border-border pt-3">
                    <button
                        type="button"
                        class="rounded-xl border border-border px-4 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted"
                        @click="showInfraScheduleModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#e54800] disabled:opacity-50"
                        :disabled="scheduleInfraForm.processing"
                    >
                        {{ scheduleInfraForm.processing ? 'Menyimpan...' : 'Simpan Jadwal' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Laporan Preventive Infra (Checklist + Conota + TTD + Word .docx) -->
    <InfraPreventiveReportModal
        :open="showInfraCompleteModal"
        :schedule="activeInfra"
        @close="closeInfraCompleteModal"
    />

    <!-- Modal Validasi Kegiatan & Tanda Tangan Atasan (Coordinator / SPV / Manager) -->
    <div
        v-if="showValidationModal && validationTarget"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
    >
        <div class="flex max-h-[92vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-border bg-purple-500/10 px-5 py-4">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <ShieldCheck class="size-4 shrink-0 text-purple-600 dark:text-purple-400" />
                        <h3 class="truncate text-sm font-bold text-foreground">
                            Validasi Kegiatan{{ validationTarget.needsSupervisorSignature ? ' & Tanda Tangan Atasan' : '' }}
                        </h3>
                    </div>
                    <p class="mt-0.5 truncate text-[11px] text-muted-foreground">
                        {{ validationTarget.referenceCode }} · {{ validationTarget.title }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                    @click="showValidationModal = false"
                >
                    <X class="size-4" />
                </button>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto p-5 text-xs">
                <div class="rounded-xl border border-border bg-muted/25 p-3.5 space-y-1.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-muted-foreground">
                            Teknisi Pelaksana: <strong class="text-foreground">{{ validationTarget.technicianName }}</strong>
                        </span>
                        <div v-if="validationTarget.docxUrl" class="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-500/40 bg-indigo-500/10 px-2.5 py-1 text-[11px] font-bold text-indigo-700 hover:bg-indigo-600 hover:text-white transition-colors dark:text-indigo-300"
                                @click="openDocxPreview(validationTarget.docxUrl, `Preview Report`, `${validationTarget.referenceCode} · ${validationTarget.title}`)"
                            >
                                <Eye class="size-3.5" />
                                <span>Preview (.docx)</span>
                            </button>
                            <a
                                :href="validationTarget.docxUrl"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-sky-500/40 bg-sky-500/10 px-2.5 py-1 text-[11px] font-bold text-sky-700 hover:bg-sky-600 hover:text-white transition-colors dark:text-sky-300"
                            >
                                <FileDown class="size-3.5" />
                                <span>Unduh .docx</span>
                            </a>
                        </div>
                    </div>
                    <div v-if="validationTarget.resultSummary" class="pt-1 text-foreground">
                        <span class="font-semibold text-muted-foreground">Ringkasan Hasil Teknisi:</span>
                        {{ validationTarget.resultSummary }}
                    </div>
                </div>

                <!-- Tanda Tangan Atasan (wajib untuk Preventive BTS/BSC & Preventive Infra FO) -->
                <div v-if="validationTarget.needsSupervisorSignature" class="space-y-2">
                    <div class="rounded-xl border border-purple-500/30 bg-purple-500/5 px-3 py-2 text-[11px] text-purple-800 dark:text-purple-200">
                        Tanda tangan dan nama Atasan yang dibubuhkan di bawah ini akan otomatis disisipkan ke dalam dokumen Word (.docx) Berita Acara saat Anda klik <strong>Setujui &amp; Selesaikan</strong>.
                    </div>
                    <SignaturePad
                        v-model="validationForm.supervisor_signature"
                        v-model:signer-name="validationForm.supervisor_signer_name"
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
                        v-model="validationForm.notes"
                        rows="3"
                        placeholder="Tuliskan catatan persetujuan atau detail bagian yang perlu direvisi oleh tim teknis..."
                        class="w-full rounded-xl border border-border bg-background px-3 py-2 text-xs outline-hidden focus:border-purple-600"
                    ></textarea>
                </div>

                <div
                    v-if="validationError"
                    class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
                >
                    {{ validationError }}
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-muted/20 px-5 py-3.5">
                <button
                    type="button"
                    class="rounded-xl border border-border bg-background px-3.5 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted"
                    @click="showValidationModal = false"
                >
                    Batal
                </button>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :disabled="validationForm.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-rose-500/40 bg-rose-500/10 px-3.5 py-2 text-xs font-bold text-rose-700 hover:bg-rose-600 hover:text-white disabled:opacity-50 dark:text-rose-300"
                        @click="submitValidation(false)"
                    >
                        <RotateCcw class="size-3.5" />
                        <span>Minta Revisi</span>
                    </button>
                    <button
                        type="button"
                        :disabled="validationForm.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-purple-700 disabled:opacity-50"
                        @click="submitValidation(true)"
                    >
                        <ShieldCheck class="size-3.5" />
                        <span>
                            {{
                                validationForm.processing
                                    ? 'Memproses...'
                                    : validationTarget.needsSupervisorSignature
                                      ? 'Setujui & Bubuhkan TTD Atasan'
                                      : 'Setujui & Selesaikan'
                            }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Live Preview Word (.docx) Modal -->
    <DocxPreviewModal
        :open="showDocxPreview"
        :url="previewDocxUrl"
        :title="previewDocxTitle"
        :subtitle="previewDocxSubtitle"
        @close="showDocxPreview = false"
    />
</template>
