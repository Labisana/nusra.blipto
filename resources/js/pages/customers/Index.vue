<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    Boxes,
    ChevronDown,
    ChevronUp,
    FileSpreadsheet,
    Filter,
    Info,
    Layers,
    Lock,
    Pencil,
    Plus,
    RotateCcw,
    Search,
    Trash2,
    Unplug,
    UserRound,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRole } from '@/composables/useRole';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Pelanggan', href: '/pelanggan' },
        ],
    },
});

type BtsOption = {
    id: number;
    nama: string;
    alamat: string;
    status: string;
};

type CustomerDeviceItem = {
    id: number;
    customer_id: number;
    category: 'aktif' | 'pasif';
    jenis_perangkat: string;
    merk: string | null;
    tipe_model: string | null;
    serial_number: string | null;
    mac_address: string | null;
    spesifikasi: string | null;
    jumlah: number;
    satuan: string;
    tahun_pasang: number;
    tanggal_pasang: string | null;
    kondisi: string;
    status: string;
    lokasi_titik: string | null;
    keterangan: string | null;
};

type CustomerRow = {
    id: number;
    cabang: string | null;
    item: string | null;
    tipe_pelanggan: string;
    cid: string | null;
    sid: string | null;
    status: string;
    nama_pelanggan: string;
    area: string | null;
    sales: string | null;
    alamat: string | null;
    koordinat: string | null;
    pic: string | null;
    kontak: string | null;
    email: string | null;
    lastmile: string | null;
    produk: string | null;
    bandwidth_main: string | null;
    bandwidth_2nd: string | null;
    bandwidth_3rd: string | null;
    service: string | null;
    aplikasi: string | null;
    main_link: string | null;
    backup_link: string | null;
    segment: string | null;
    klasifikasi_pelanggan: string | null;
    visit: string | null;
    bts_bsc_id: number | null;
    bts_bsc: BtsOption | null;
    jenis_router: string | null;
    onu_ont: string | null;
    odp: string | null;
    pon_port: string | null;
    radio_station: string | null;
    ap_sektor: string | null;
    latest_work_order?: {
        id: number;
        wo_number: string;
        status: string;
        status_label: string;
        badge_class: string;
    } | null;
    devices?: CustomerDeviceItem[];
    active_devices_count?: number;
    passive_devices_count?: number;
};

type CustomerForm = {
    nama_pelanggan: string;
    tipe_pelanggan: string;
    status: string;
    auto_create_wo: boolean;
    wo_notes: string;
    bts_bsc_id: number | null;
    cabang: string;
    item: string;
    cid: string;
    sid: string;
    area: string;
    sales: string;
    alamat: string;
    koordinat: string;
    pic: string;
    kontak: string;
    email: string;
    lastmile: string;
    produk: string;
    bandwidth_main: string;
    bandwidth_2nd: string;
    bandwidth_3rd: string;
    service: string;
    aplikasi: string;
    main_link: string;
    backup_link: string;
    segment: string;
    klasifikasi_pelanggan: string;
    visit: string;
    jenis_router: string;
    onu_ont: string;
    odp: string;
    pon_port: string;
    radio_station: string;
    ap_sektor: string;
};

const props = withDefaults(
    defineProps<{
        customers?: CustomerRow[] | Record<string, CustomerRow>;
        btsOptions?: BtsOption[] | Record<string, BtsOption>;
        filters?: { q?: string };
        options?: { statuses?: string[]; types?: string[] };
    }>(),
    {
        customers: () => [],
        btsOptions: () => [],
        filters: () => ({ q: '' }),
        options: () => ({ statuses: [], types: [] }),
    },
);

const { roleLabel, canManage, isTeknisi, isCoordinatorTs } = useRole();
const expanded = ref<number | null>(null);
const showForm = ref(false);
const editingId = ref<number | null>(null);
const editingCustomer = ref<CustomerRow | null>(null);
const search = ref(props.filters?.q ?? '');
const filterTipe = ref('');
const filterStatus = ref('');
const filterLastmile = ref('');
const filterBts = ref('');
const filterArea = ref('');
const filterKlasifikasi = ref('');
const filterService = ref('');

const customerList = computed<CustomerRow[]>(() => {
    const raw = props.customers;
    if (!raw) return [];
    if (Array.isArray(raw)) return raw;
    if (typeof raw === 'object') {
        if (Array.isArray((raw as any).data)) {
            return (raw as any).data;
        }
        return Object.values(raw) as CustomerRow[];
    }
    return [];
});

const btsList = computed<BtsOption[]>(() => {
    const raw = props.btsOptions;
    if (!raw) return [];
    if (Array.isArray(raw)) return raw;
    if (typeof raw === 'object') {
        if (Array.isArray((raw as any).data)) {
            return (raw as any).data;
        }
        return Object.values(raw) as BtsOption[];
    }
    return [];
});

const statusOptions = computed<string[]>(() => {
    const raw = props.options?.statuses;
    if (Array.isArray(raw) && raw.length > 0) return raw;
    return ['Pending Instalasi', 'Aktif', 'Pending Dismantle', 'Suspend', 'Non Aktif'];
});

const typeOptions = computed<string[]>(() => {
    const raw = props.options?.types;
    if (Array.isArray(raw) && raw.length > 0) return raw;
    return ['Busol', 'Broadband', 'Metro', 'Dark Fiber', 'Collocation', 'Other'];
});

function getCustomerDevices(c: CustomerRow | null | undefined): CustomerDeviceItem[] {
    if (!c || !c.devices) return [];
    if (Array.isArray(c.devices)) return c.devices;
    if (typeof c.devices === 'object') {
        return Object.values(c.devices) as CustomerDeviceItem[];
    }
    return [];
}

function visitByKlasifikasi(
    klasifikasi: string | null | undefined,
    tipePelanggan?: string | null,
): string {
    if (tipePelanggan === 'Broadband') {
        return '';
    }

    return String(klasifikasi ?? '')
        .trim()
        .toLowerCase() === 'platinum'
        ? '/1Bulan'
        : '/3Bulan';
}

const form = useForm<CustomerForm>({
    nama_pelanggan: '',
    tipe_pelanggan: 'Busol',
    status: 'Pending Instalasi',
    auto_create_wo: true,
    wo_notes: '',
    bts_bsc_id: null,
    cabang: '',
    item: '',
    cid: '',
    sid: '',
    area: '',
    sales: '',
    alamat: '',
    koordinat: '',
    pic: '',
    kontak: '',
    email: '',
    lastmile: 'FO',
    produk: '',
    bandwidth_main: '',
    bandwidth_2nd: '',
    bandwidth_3rd: '',
    service: 'MANAGE SERVICE',
    aplikasi: '',
    main_link: '',
    backup_link: '',
    segment: '',
    klasifikasi_pelanggan: '',
    visit: '/3Bulan',
    jenis_router: '',
    onu_ont: '',
    odp: '',
    pon_port: '',
    radio_station: '',
    ap_sektor: '',
});

watch(
    [() => form.klasifikasi_pelanggan, () => form.tipe_pelanggan],
    ([klasifikasi, tipe]) => {
        form.visit = visitByKlasifikasi(klasifikasi, tipe);
    },
);

const detailFields: { key: keyof CustomerRow; label: string }[] = [
    { key: 'id', label: 'ID' },
    { key: 'cabang', label: 'Cabang' },
    { key: 'item', label: 'Item' },
    { key: 'tipe_pelanggan', label: 'Tipe Pelanggan' },
    { key: 'cid', label: 'CID' },
    { key: 'sid', label: 'SID' },
    { key: 'status', label: 'Status' },
    { key: 'nama_pelanggan', label: 'Nama Pelanggan' },
    { key: 'area', label: 'Area' },
    { key: 'sales', label: 'Sales' },
    { key: 'alamat', label: 'Alamat' },
    { key: 'koordinat', label: 'Koordinat' },
    { key: 'pic', label: 'PIC' },
    { key: 'kontak', label: 'Kontak' },
    { key: 'email', label: 'Email' },
    { key: 'lastmile', label: 'Lastmile' },
    { key: 'produk', label: 'Produk' },
    { key: 'bandwidth_main', label: 'Bandwidth Main' },
    { key: 'bandwidth_2nd', label: 'Bandwidth 2nd' },
    { key: 'bandwidth_3rd', label: 'Bandwidth 3rd' },
    { key: 'service', label: 'Service' },
    { key: 'aplikasi', label: 'Aplikasi' },
    { key: 'main_link', label: 'Main Link' },
    { key: 'backup_link', label: 'Backup Link' },
    { key: 'segment', label: 'Segment' },
    { key: 'klasifikasi_pelanggan', label: 'Klasifikasi' },
    { key: 'visit', label: 'Visit' },
    { key: 'bts_bsc', label: 'BTS/BSC' },
    { key: 'jenis_router', label: 'Jenis Router' },
    { key: 'onu_ont', label: 'ONU/ONT' },
    { key: 'odp', label: 'ODP' },
    { key: 'pon_port', label: 'PON Port' },
    { key: 'radio_station', label: 'Radio Station' },
    { key: 'ap_sektor', label: 'AP Sektor' },
];

function getDetailFields(c: CustomerRow | null | undefined) {
    if (!c) return [];
    const isFo = c.lastmile?.toUpperCase() === 'FO';
    const isWireless = c.lastmile?.toUpperCase() === 'WIRELESS';

    return detailFields.filter((field) => {
        if (isFo && (field.key === 'radio_station' || field.key === 'ap_sektor')) {
            return false;
        }
        if (isWireless && (field.key === 'onu_ont' || field.key === 'odp' || field.key === 'pon_port')) {
            return false;
        }
        return true;
    });
}

function onLastmileChange() {
    if (form.lastmile === 'FO') {
        form.radio_station = '';
        form.ap_sektor = '';
        if (editingCustomer.value && !form.onu_ont) {
            form.onu_ont = getActiveOnt(editingCustomer.value);
        }
    } else if (form.lastmile === 'WIRELESS') {
        form.onu_ont = '';
        form.odp = '';
        form.pon_port = '';
        if (editingCustomer.value && !form.radio_station) {
            form.radio_station = getActiveRadio(editingCustomer.value);
        }
    }
}

function getActiveRouter(c: CustomerRow | null | undefined): string {
    const devices = getCustomerDevices(c);
    if (devices.length === 0) return '';
    const dev = devices.find(d => d.category === 'aktif' && /router|mikrotik/i.test((d.jenis_perangkat ?? '') + ' ' + (d.tipe_model ?? '')));
    if (!dev) return '';
    const sn = dev.serial_number ? ` (SN: ${dev.serial_number})` : '';
    return `${dev.merk ?? ''} ${dev.tipe_model ?? dev.jenis_perangkat ?? ''}${sn}`.trim();
}

function getActiveOnt(c: CustomerRow | null | undefined): string {
    const devices = getCustomerDevices(c);
    if (devices.length === 0) return '';
    const dev = devices.find(d => d.category === 'aktif' && /ont|onu|modem/i.test((d.jenis_perangkat ?? '') + ' ' + (d.tipe_model ?? '')));
    if (!dev) return '';
    const sn = dev.serial_number ? ` (SN: ${dev.serial_number})` : '';
    return `${dev.merk ?? ''} ${dev.tipe_model ?? dev.jenis_perangkat ?? ''}${sn}`.trim();
}

function getActiveRadio(c: CustomerRow | null | undefined): string {
    const devices = getCustomerDevices(c);
    if (devices.length === 0) return '';
    const dev = devices.find(d => d.category === 'aktif' && /radio|wireless|cpe|antena|dish|powerbeam|lhg/i.test((d.jenis_perangkat ?? '') + ' ' + (d.tipe_model ?? '')));
    if (!dev) return '';
    const sn = dev.serial_number ? ` (SN: ${dev.serial_number})` : '';
    return `${dev.merk ?? ''} ${dev.tipe_model ?? dev.jenis_perangkat ?? ''}${sn}`.trim();
}

function getPassiveOdp(c: CustomerRow | null | undefined): string {
    const devices = getCustomerDevices(c);
    if (devices.length === 0) return '';
    const dev = devices.find(d => d.category === 'pasif' && /odp/i.test((d.jenis_perangkat ?? '') + ' ' + (d.lokasi_titik ?? '')));
    if (!dev) return '';
    return dev.lokasi_titik ?? dev.jenis_perangkat ?? '';
}

const filterStatusOptions = computed<string[]>(() =>
    statusOptions.value.filter((s) => s !== 'Non Aktif'),
);

const areaOptions = computed<string[]>(() => {
    const set = new Set<string>();
    for (const c of customerList.value) {
        const area = c?.area?.trim();
        if (area) set.add(area);
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b));
});

const klasifikasiOptions = computed<string[]>(() => {
    const set = new Set<string>();
    for (const c of customerList.value) {
        const klas = c?.klasifikasi_pelanggan?.trim();
        if (klas) set.add(klas);
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b));
});

const typeCounts = computed<Record<string, number>>(() => {
    const counts: Record<string, number> = { all: customerList.value.length };
    for (const t of typeOptions.value) {
        counts[t] = 0;
    }
    for (const c of customerList.value) {
        const t = c?.tipe_pelanggan;
        if (t) {
            counts[t] = (counts[t] ?? 0) + 1;
        }
    }
    return counts;
});

const activeFilterCount = computed(() => {
    let count = 0;
    if (filterTipe.value) count++;
    if (filterStatus.value) count++;
    if (filterLastmile.value) count++;
    if (filterBts.value) count++;
    if (filterArea.value) count++;
    if (filterKlasifikasi.value) count++;
    if (filterService.value) count++;
    return count;
});

function resetFilters() {
    search.value = '';
    filterTipe.value = '';
    filterStatus.value = '';
    filterLastmile.value = '';
    filterBts.value = '';
    filterArea.value = '';
    filterKlasifikasi.value = '';
    filterService.value = '';
}

const filtered = computed(() => {
    const term = search.value?.trim().toLowerCase() ?? '';

    return customerList.value.filter((customer) => {
        if (!customer) return false;

        if (filterTipe.value && customer.tipe_pelanggan !== filterTipe.value) {
            return false;
        }
        if (filterStatus.value && customer.status !== filterStatus.value) {
            return false;
        }
        if (filterLastmile.value) {
            const lm = (customer.lastmile ?? '').toUpperCase();
            if (filterLastmile.value === 'none') {
                if (lm !== '') return false;
            } else if (lm !== filterLastmile.value) {
                return false;
            }
        }
        if (filterBts.value) {
            if (filterBts.value === 'none') {
                if (customer.bts_bsc_id !== null) return false;
            } else if (String(customer.bts_bsc_id ?? '') !== filterBts.value) {
                return false;
            }
        }
        if (filterArea.value && (customer.area?.trim() ?? '') !== filterArea.value) {
            return false;
        }
        if (
            filterKlasifikasi.value &&
            (customer.klasifikasi_pelanggan?.trim() ?? '') !== filterKlasifikasi.value
        ) {
            return false;
        }
        if (filterService.value && (customer.service ?? '') !== filterService.value) {
            return false;
        }

        if (!term) {
            return true;
        }

        return [
            customer.nama_pelanggan,
            customer.cid,
            customer.sid,
            customer.cabang,
            customer.area,
            customer.produk,
            customer.sales,
            customer.pic,
        ]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(term));
    });
});

const statusCounts = computed(() => ({
    aktif: filtered.value.filter((customer) => customer?.status === 'Aktif').length,
    suspend: filtered.value.filter((customer) => customer?.status === 'Suspend').length,
}));

function detailValue(customer: CustomerRow | null | undefined, key: keyof CustomerRow): string {
    if (!customer) return '-';

    if (key === 'bts_bsc') {
        return customer.bts_bsc?.nama ?? '-';
    }

    // 1.3: Gunakan relasi dengan perangkat aktif dan pasif untuk mengisi data tampilan
    if (key === 'onu_ont') {
        const ontDev = getActiveOnt(customer);
        if (ontDev) return ontDev;
    }

    if (key === 'radio_station') {
        const radDev = getActiveRadio(customer);
        if (radDev) return radDev;
    }

    if (key === 'jenis_router') {
        const routerDev = getActiveRouter(customer);
        if (routerDev) return routerDev;
    }

    if (key === 'odp') {
        const odpDev = getPassiveOdp(customer);
        if (odpDev) return odpDev;
    }

    const value = customer[key];

    if (value === null || value === undefined || value === '') {
        return '-';
    }

    return String(value);
}

function toggle(id: number) {
    expanded.value = expanded.value === id ? null : id;
}

function openAdd() {
    if (!canManage.value) return;
    editingId.value = null;
    editingCustomer.value = null;
    form.reset();
    form.clearErrors();
    form.tipe_pelanggan = 'Busol';
    form.status = 'Pending Instalasi';
    form.auto_create_wo = true;
    form.wo_notes = '';
    form.klasifikasi_pelanggan = '';
    form.visit = '/3Bulan';
    form.lastmile = 'FO';
    form.service = 'MANAGE SERVICE';
    showForm.value = true;
}

function openEdit(customer: CustomerRow) {
    if (!canManage.value) return;

    editingId.value = customer.id;
    editingCustomer.value = customer;
    form.clearErrors();
    form.nama_pelanggan = customer.nama_pelanggan;
    form.tipe_pelanggan = customer.tipe_pelanggan;
    form.status = customer.status;
    form.bts_bsc_id = customer.bts_bsc_id;
    form.cabang = customer.cabang ?? '';
    form.item = customer.item ?? '';
    form.cid = customer.cid ?? '';
    form.sid = customer.sid ?? '';
    form.area = customer.area ?? '';
    form.sales = customer.sales ?? '';
    form.alamat = customer.alamat ?? '';
    form.koordinat = customer.koordinat ?? '';
    form.pic = customer.pic ?? '';
    form.kontak = customer.kontak ?? '';
    form.email = customer.email ?? '';
    form.lastmile = customer.lastmile === 'WIRELESS' ? 'WIRELESS' : 'FO';
    form.produk = customer.produk ?? '';
    form.bandwidth_main = customer.bandwidth_main ?? '';
    form.bandwidth_2nd = customer.bandwidth_2nd ?? '';
    form.bandwidth_3rd = customer.bandwidth_3rd ?? '';
    form.service = customer.service === 'NON MANAGE SERVICE' ? 'NON MANAGE SERVICE' : 'MANAGE SERVICE';
    form.aplikasi = customer.aplikasi ?? '';
    form.main_link = customer.main_link ?? '';
    form.backup_link = customer.backup_link ?? '';
    form.segment = customer.segment ?? '';
    form.klasifikasi_pelanggan = customer.klasifikasi_pelanggan ?? '';
    form.visit = visitByKlasifikasi(
        customer.klasifikasi_pelanggan,
        customer.tipe_pelanggan,
    );
    form.jenis_router = customer.jenis_router ?? '';
    form.onu_ont = customer.onu_ont ?? '';
    form.odp = customer.odp ?? '';
    form.pon_port = customer.pon_port ?? '';
    form.radio_station = customer.radio_station ?? '';
    form.ap_sektor = customer.ap_sektor ?? '';
    showForm.value = true;
}

function closeForm() {
    showForm.value = false;
    editingId.value = null;
    editingCustomer.value = null;
}

function submit() {
    if (form.lastmile === 'FO') {
        form.radio_station = '';
        form.ap_sektor = '';
    } else if (form.lastmile === 'WIRELESS') {
        form.onu_ont = '';
        form.odp = '';
        form.pon_port = '';
    }

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showForm.value = false;
            editingId.value = null;
            editingCustomer.value = null;
            form.reset();
        },
    };

    if (editingId.value) {
        form.put(`/pelanggan/${editingId.value}`, options);
        return;
    }

    form.post('/pelanggan', options);
}

function destroy(customer: CustomerRow) {
    if (!canManage.value) return;

    if (confirm(`Hapus pelanggan ${customer.nama_pelanggan}?`)) {
        router.delete(`/pelanggan/${customer.id}`, { preserveScroll: true });
    }
}

// State dan method untuk Tab & Kelola Perangkat Aktif / Pasif
const activeCustomerTab = ref<Record<number, 'perangkat' | 'profil'>>({});

function getCustomerTab(customerId: number): 'perangkat' | 'profil' {
    return activeCustomerTab.value[customerId] ?? 'perangkat';
}

function setCustomerTab(customerId: number, tab: 'perangkat' | 'profil') {
    activeCustomerTab.value[customerId] = tab;
}

const showDeviceModal = ref(false);
const deviceEditingId = ref<number | null>(null);
const targetCustomer = ref<CustomerRow | null>(null);

type DeviceDraftRow = {
    uid: string;
    category: 'aktif' | 'pasif';
    jenis_perangkat: string;
    merk: string;
    tipe_model: string;
    serial_number: string;
    mac_address: string;
    spesifikasi: string;
    jumlah: number;
    satuan: string;
    tahun_pasang: number;
    tanggal_pasang: string;
    kondisi: string;
    status: string;
    lokasi_titik: string;
    keterangan: string;
};

function makeEmptyDeviceRow(category: 'aktif' | 'pasif' = 'aktif'): DeviceDraftRow {
    const today = new Date().toISOString().slice(0, 10);
    return {
        uid: `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
        category,
        jenis_perangkat: '',
        merk: '',
        tipe_model: '',
        serial_number: '',
        mac_address: '',
        spesifikasi: '',
        jumlah: 1,
        satuan: category === 'aktif' ? 'Unit' : 'Meter',
        tahun_pasang: new Date().getFullYear(),
        tanggal_pasang: today,
        kondisi: 'Baik',
        status: 'Terpasang',
        lokasi_titik: '',
        keterangan: '',
    };
}

const deviceRows = ref<DeviceDraftRow[]>([makeEmptyDeviceRow('aktif')]);
const deviceSubmitting = ref(false);
const deviceErrorMsg = ref('');

function onDeviceRowDateChange(row: DeviceDraftRow) {
    if (row.tanggal_pasang) {
        const yr = new Date(row.tanggal_pasang).getFullYear();
        if (!isNaN(yr) && yr >= 2000) {
            row.tahun_pasang = yr;
        }
    }
}

function onDeviceRowCategoryChange(row: DeviceDraftRow, cat: 'aktif' | 'pasif') {
    row.category = cat;
    if (cat === 'aktif') {
        row.jumlah = 1;
        row.satuan = 'Unit';
    } else {
        row.satuan = row.satuan === 'Unit' || !row.satuan ? 'Meter' : row.satuan;
    }
}

function addAnotherDeviceRow() {
    deviceRows.value.push(makeEmptyDeviceRow('aktif'));
}

function duplicateDeviceRow(row: DeviceDraftRow) {
    deviceRows.value.push({
        ...row,
        uid: `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
        serial_number: '',
        mac_address: '',
        lokasi_titik: '',
    });
}

function removeDeviceRow(uid: string) {
    if (deviceRows.value.length <= 1) return;
    deviceRows.value = deviceRows.value.filter((r) => r.uid !== uid);
}

function openAddDevice(customer: CustomerRow) {
    if (!canManage.value) return;

    if (customer.status === 'Pending Instalasi') {
        alert('Input data perangkat untuk pelanggan baru wajib mengikuti alur pengisian Work Order instalasi oleh tim teknis.');
        return;
    }

    targetCustomer.value = customer;
    deviceEditingId.value = null;
    deviceErrorMsg.value = '';
    deviceRows.value = [makeEmptyDeviceRow('aktif')];
    showDeviceModal.value = true;
}

function openEditDevice(customer: CustomerRow, device: CustomerDeviceItem) {
    if (!canManage.value) return;
    targetCustomer.value = customer;
    deviceEditingId.value = device.id;
    deviceErrorMsg.value = '';
    deviceRows.value = [
        {
            uid: `edit_${device.id}`,
            category: device.category === 'pasif' ? 'pasif' : 'aktif',
            jenis_perangkat: device.jenis_perangkat,
            merk: device.merk ?? '',
            tipe_model: device.tipe_model ?? '',
            serial_number: device.serial_number ?? '',
            mac_address: device.mac_address ?? '',
            spesifikasi: device.spesifikasi ?? '',
            jumlah: device.category === 'aktif' ? 1 : device.jumlah,
            satuan: device.satuan || (device.category === 'aktif' ? 'Unit' : 'Meter'),
            tahun_pasang: device.tahun_pasang,
            tanggal_pasang: device.tanggal_pasang ?? '',
            kondisi: device.kondisi,
            status: device.status,
            lokasi_titik: device.lokasi_titik ?? '',
            keterangan: device.keterangan ?? '',
        },
    ];
    showDeviceModal.value = true;
}

function closeDeviceModal() {
    showDeviceModal.value = false;
    deviceEditingId.value = null;
    targetCustomer.value = null;
    deviceErrorMsg.value = '';
}

function submitDevice() {
    if (!targetCustomer.value || deviceSubmitting.value) return;
    deviceErrorMsg.value = '';

    const customerId = targetCustomer.value.id;
    const normalized = deviceRows.value.map((r) => ({
        category: r.category,
        jenis_perangkat: r.jenis_perangkat,
        merk: r.merk || null,
        tipe_model: r.tipe_model || null,
        serial_number: r.serial_number || null,
        mac_address: r.category === 'aktif' ? (r.mac_address || null) : null,
        spesifikasi: r.spesifikasi || null,
        jumlah: r.category === 'aktif' || r.serial_number.trim() !== '' ? 1 : r.jumlah,
        satuan: r.category === 'aktif' ? 'Unit' : (r.satuan || 'Meter'),
        tahun_pasang: r.tahun_pasang,
        tanggal_pasang: r.tanggal_pasang || null,
        kondisi: r.kondisi,
        status: r.status,
        lokasi_titik: r.lokasi_titik || null,
        keterangan: r.keterangan || null,
    }));

    deviceSubmitting.value = true;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            deviceSubmitting.value = false;
            closeDeviceModal();
        },
        onError: (errors: Record<string, string>) => {
            deviceSubmitting.value = false;
            deviceErrorMsg.value = Object.values(errors)[0] || 'Gagal menyimpan data perangkat.';
        },
    };

    if (deviceEditingId.value) {
        router.put(`/pelanggan/${customerId}/perangkat/${deviceEditingId.value}`, normalized[0], options);
        return;
    }

    router.post(`/pelanggan/${customerId}/perangkat`, { devices: normalized }, options);
}

function destroyDevice(customer: CustomerRow, device: CustomerDeviceItem) {
    if (!canManage.value) return;

    if (confirm(`Hapus perangkat ${device.jenis_perangkat} (${device.serial_number ?? device.tipe_model ?? 'item'})?`)) {
        router.delete(`/pelanggan/${customer.id}/perangkat/${device.id}`, { preserveScroll: true });
    }
}

// -------------------------------------------------------------
// Pengajuan Berhenti Berlangganan / Dismantle
// -------------------------------------------------------------
const showDismantleModal = ref(false);
const activeCustomerForDismantle = ref<CustomerRow | null>(null);
const dismantleForm = useForm({
    notes: '',
});

function openDismantleModal(customer: CustomerRow) {
    activeCustomerForDismantle.value = customer;
    dismantleForm.notes = `Pelanggan ${customer.nama_pelanggan} mengajukan berhenti berlangganan. Mohon jadwalkan teknisi untuk penarikan/dismantle perangkat.`;
    showDismantleModal.value = true;
}

function closeDismantleModal() {
    showDismantleModal.value = false;
    activeCustomerForDismantle.value = null;
}

function submitDismantle() {
    if (!activeCustomerForDismantle.value) return;
    dismantleForm.post(`/pelanggan/${activeCustomerForDismantle.value.id}/dismantle`, {
        preserveScroll: true,
        onSuccess: () => {
            closeDismantleModal();
        },
    });
}
</script>

<template>
    <Head title="Pelanggan" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2">
                    <h1
                        class="text-2xl font-bold tracking-tight text-foreground"
                    >
                        Data Pelanggan
                    </h1>
                    <span
                        class="rounded-full bg-[#fb4f00]/10 px-2.5 py-0.5 text-xs font-semibold text-[#fb4f00]"
                    >
                        {{ customerList.length }} Pelanggan
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Master data pelanggan untuk relasi pergerakan barang
                    (Instalasi, Dismantle, Mutasi & Perangkat BTS).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <Link
                    v-if="!isTeknisi"
                    href="/pelanggan/rekap-perangkat"
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-card px-3.5 py-2 text-xs font-semibold text-foreground shadow-2xs transition-all hover:bg-muted active:scale-95"
                >
                    <Boxes class="size-4 text-[#fb4f00]" />
                    <span>Rekap Tahunan Perangkat</span>
                </Link>
                <span
                    class="rounded-xl border border-border bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground shadow-2xs"
                >
                    Peran:
                    <span class="font-semibold text-foreground">{{
                        roleLabel
                    }}</span>
                </span>
                <button
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#fb4f00] to-[#ff6b26] px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-[#fb4f00]/25 transition-all hover:brightness-105 active:scale-95 disabled:pointer-events-none disabled:opacity-50"
                    :disabled="!canManage"
                    @click="openAdd"
                >
                    <Plus class="size-4" /> Tambah Pelanggan
                </button>
            </div>
        </div>

        <div
            v-if="!canManage"
            class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-xs text-amber-700 dark:text-amber-300"
        >
            Peran Teknisi hanya memiliki izin baca data pelanggan (tanpa tambah,
            ubah, atau hapus).
        </div>

        <div
            class="flex flex-col gap-3 rounded-2xl border border-border/80 bg-card p-4 shadow-2xs"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex flex-1 flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative w-full sm:max-w-md">
                        <Search
                            class="pointer-events-none absolute top-2.5 left-3 size-3.5 text-muted-foreground"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari nama, CID, SID, cabang, area, produk, sales..."
                            class="w-full rounded-xl border border-border bg-background py-1.5 pr-8 pl-8.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00]/40"
                        />
                        <button
                            v-if="search"
                            class="absolute top-2.5 right-2.5 text-muted-foreground hover:text-foreground"
                            @click="search = ''"
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>
                    <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-border bg-background p-1 text-xs">
                        <button
                            type="button"
                            class="rounded-lg px-2.5 py-1 font-semibold transition-colors"
                            :class="
                                filterTipe === ''
                                    ? 'bg-[#fb4f00] text-white shadow-2xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="filterTipe = ''"
                        >
                            Semua ({{ typeCounts.all }})
                        </button>
                        <button
                            v-for="t in typeOptions"
                            :key="t"
                            type="button"
                            class="rounded-lg px-2.5 py-1 font-semibold transition-colors"
                            :class="
                                filterTipe === t
                                    ? 'bg-[#fb4f00] text-white shadow-2xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="filterTipe = t"
                        >
                            {{ t }} ({{ typeCounts[t] ?? 0 }})
                        </button>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span
                        class="rounded-full bg-emerald-500/15 px-3 py-1 font-bold text-emerald-600 dark:text-emerald-400"
                        >Aktif: {{ statusCounts.aktif }}</span
                    >
                    <span
                        class="rounded-full bg-amber-500/15 px-3 py-1 font-bold text-amber-600 dark:text-amber-400"
                        >Suspend: {{ statusCounts.suspend }}</span
                    >
                    <span
                        class="rounded-full border border-border bg-background px-3 py-1 font-medium text-muted-foreground"
                        >Ditampilkan: {{ filtered.length }} / {{ customerList.length }}</span
                    >
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 border-t border-border/60 pt-3">
                <div class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
                    <Filter class="size-3.5 text-[#fb4f00]" />
                    <span>Filter</span>
                    <span
                        v-if="activeFilterCount > 0"
                        class="rounded-full bg-[#fb4f00]/15 px-1.5 py-0.5 text-[10px] font-bold text-[#fb4f00]"
                    >
                        {{ activeFilterCount }}
                    </span>
                </div>

                <select
                    v-model="filterStatus"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00]"
                >
                    <option value="">Semua Status</option>
                    <option v-for="s in filterStatusOptions" :key="s" :value="s">
                        {{ s }}
                    </option>
                </select>

                <select
                    v-model="filterLastmile"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00]"
                >
                    <option value="">Semua Lastmile</option>
                    <option value="FO">FO</option>
                    <option value="WIRELESS">WIRELESS</option>
                    <option value="none">Tanpa Lastmile</option>
                </select>

                <select
                    v-model="filterBts"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00]"
                >
                    <option value="">Semua BTS/BSC</option>
                    <option v-for="b in btsList" :key="b.id" :value="String(b.id)">
                        {{ b.nama }}
                    </option>
                    <option value="none">Tanpa BTS/BSC</option>
                </select>

                <select
                    v-model="filterArea"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00]"
                >
                    <option value="">Semua Area</option>
                    <option v-for="area in areaOptions" :key="area" :value="area">
                        {{ area }}
                    </option>
                </select>

                <select
                    v-model="filterKlasifikasi"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00]"
                >
                    <option value="">Semua Klasifikasi</option>
                    <option v-for="k in klasifikasiOptions" :key="k" :value="k">
                        {{ k }}
                    </option>
                </select>

                <select
                    v-model="filterService"
                    class="rounded-xl border border-border bg-background px-2.5 py-1.5 text-xs outline-hidden transition-colors hover:border-[#fb4f00]/40 focus:border-[#fb4f00]"
                >
                    <option value="">Semua Service</option>
                    <option value="MANAGE SERVICE">MANAGE SERVICE</option>
                    <option value="NON MANAGE SERVICE">NON MANAGE SERVICE</option>
                </select>

                <button
                    v-if="activeFilterCount > 0 || search"
                    type="button"
                    class="ml-auto inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00]"
                    @click="resetFilters"
                >
                    <RotateCcw class="size-3.5" />
                    Reset Filter
                </button>
            </div>
        </div>

        <div class="grid gap-3">
            <div
                v-for="c in filtered"
                :key="c.id"
                class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xs transition-all duration-200 hover:border-[#fb4f00]/30 hover:shadow-sm"
            >
                <button
                    class="flex w-full items-start gap-3.5 p-4 text-left transition-colors hover:bg-[#fb4f00]/[0.02] dark:hover:bg-[#fb4f00]/[0.04]"
                    @click="toggle(c.id)"
                >
                    <div
                        class="mt-0.5 rounded-xl bg-[#fb4f00]/10 p-2.5 text-[#fb4f00]"
                    >
                        <UserRound class="size-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-bold text-foreground">
                                {{ c.nama_pelanggan }}
                            </h2>
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="
                                    c.status === 'Aktif'
                                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                        : (c.status === 'Pending Instalasi'
                                            ? 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border border-purple-500/20'
                                            : 'bg-amber-500/15 text-amber-600 dark:text-amber-400')
                                "
                                >{{ c.status }}</span
                            >
                            <Link
                                v-if="c.latest_work_order"
                                :href="'/work-orders?q=' + c.latest_work_order.wo_number"
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold border transition-colors hover:brightness-110"
                                :class="c.latest_work_order.badge_class"
                            >
                                WO: {{ c.latest_work_order.wo_number }} ({{ c.latest_work_order.status_label }})
                            </Link>
                            <span
                                class="inline-flex rounded-full border border-border bg-background px-2 py-0.5 text-[10px] font-medium"
                                >{{ c.klasifikasi_pelanggan ?? '-' }}</span
                            >
                            <span
                                class="inline-flex rounded-full border border-[#fb4f00]/30 bg-[#fb4f00]/10 px-2 py-0.5 text-[10px] font-bold text-[#fb4f00]"
                                >{{ c.tipe_pelanggan }}</span
                            >
                            <span
                                v-if="c.visit"
                                class="inline-flex rounded-full border border-border bg-muted/40 px-2 py-0.5 text-[10px] text-muted-foreground"
                                >Visit {{ c.visit }}</span
                            >
                            <span
                                v-if="c.active_devices_count && c.active_devices_count > 0"
                                class="inline-flex items-center gap-1 rounded-full border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400"
                            >
                                <Activity class="size-2.5" />
                                {{ c.active_devices_count }} Perangkat Aktif
                            </span>
                            <span
                                v-if="c.passive_devices_count && c.passive_devices_count > 0"
                                class="inline-flex items-center gap-1 rounded-full border border-sky-500/20 bg-sky-500/10 px-2 py-0.5 text-[10px] font-bold text-sky-600 dark:text-sky-400"
                            >
                                <Layers class="size-2.5" />
                                {{ c.passive_devices_count }} Perangkat Pasif
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            <span class="font-mono text-foreground"
                                >CID: {{ c.cid ?? '-' }}</span
                            >
                            ·
                            <span class="font-mono"
                                >SID: {{ c.sid ?? '-' }}</span
                            >
                            · {{ c.cabang ?? '-' }} · {{ c.area ?? '-' }}
                        </p>
                        <div
                            class="mt-2.5 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-muted-foreground"
                        >
                            <span
                                >PIC:
                                <span class="font-medium text-foreground">{{
                                    c.pic ?? '-'
                                }}</span></span
                            >
                            <span
                                >Kontak:
                                <span class="font-medium text-foreground">{{
                                    c.kontak ?? '-'
                                }}</span></span
                            >
                            <span
                                >Produk:
                                <span class="font-medium text-foreground">{{
                                    c.produk ?? '-'
                                }}</span></span
                            >
                            <span
                                >BW:
                                <span class="font-medium text-foreground">{{
                                    c.bandwidth_main ?? '-'
                                }}</span></span
                            >
                            <span>
                                BTS/BSC:
                                <span class="font-medium text-foreground">{{
                                    c.bts_bsc?.nama ?? '-'
                                }}</span>
                            </span>
                            <span>
                                Service:
                                <span
                                    class="font-medium"
                                    :class="
                                        c.service === 'MANAGE SERVICE'
                                            ? 'text-emerald-600 dark:text-emerald-400 font-semibold'
                                            : 'text-foreground'
                                    "
                                >{{ c.service ?? '-' }}</span>
                            </span>
                        </div>
                    </div>
                    <component
                        :is="expanded === c.id ? ChevronUp : ChevronDown"
                        class="mt-1 size-5 shrink-0 text-muted-foreground transition-transform"
                    />
                </button>

                <div
                    v-if="expanded === c.id"
                    class="border-t border-border/80 bg-muted/20 p-5 space-y-4"
                >
                    <!-- Detail Sub-Tabs & Actions Header -->
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 pb-3">
                        <div class="flex items-center gap-1.5 rounded-xl border border-border bg-background/90 p-1">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-all"
                                :class="
                                    getCustomerTab(c.id) === 'perangkat'
                                        ? 'bg-[#fb4f00] text-white shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click.stop="setCustomerTab(c.id, 'perangkat')"
                            >
                                <Boxes class="size-3.5" />
                                <span>Perangkat Aktif & Pasif ({{ getCustomerDevices(c).length }})</span>
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-all"
                                :class="
                                    getCustomerTab(c.id) === 'profil'
                                        ? 'bg-[#fb4f00] text-white shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click.stop="setCustomerTab(c.id, 'profil')"
                            >
                                <UserRound class="size-3.5" />
                                <span>Profil & Jaringan</span>
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <template v-if="getCustomerTab(c.id) === 'perangkat'">
                                <Link
                                    v-if="c.status === 'Pending Instalasi'"
                                    :href="`/work-orders?search=${encodeURIComponent(c.nama_pelanggan || c.id)}`"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500/10 border border-amber-500/30 px-3 py-1.5 text-xs font-semibold text-amber-700 dark:text-amber-300 transition-colors hover:bg-amber-500/20"
                                >
                                    <Wrench class="size-3.5" /> Input via Work Order
                                </Link>
                                <button
                                    v-else
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-primary/10 border border-primary/20 px-3 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/20 disabled:opacity-40"
                                    :disabled="!canManage"
                                    @click.stop="openAddDevice(c)"
                                >
                                    <Plus class="size-3.5" /> Tambah Perangkat
                                </button>
                            </template>
                            <button
                                class="inline-flex items-center gap-1 rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-medium transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00] disabled:opacity-40"
                                :disabled="!canManage"
                                @click.stop="openEdit(c)"
                            >
                                <Pencil class="size-3" /> Edit Pelanggan
                            </button>

                            <!-- Tombol Ajukan Berhenti / Dismantle -->
                            <button
                                v-if="!isCoordinatorTs && (c.status === 'Aktif' || c.status === 'Suspend')"
                                class="inline-flex items-center gap-1 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-semibold text-rose-600 dark:text-rose-400 transition-colors hover:bg-rose-500/20 disabled:opacity-40"
                                :disabled="!canManage"
                                @click.stop="openDismantleModal(c)"
                            >
                                <Unplug class="size-3" /> Berhenti / Dismantle
                            </button>
                            <Link
                                v-else-if="c.status === 'Pending Dismantle'"
                                :href="`/work-orders?type=dismantle&search=${encodeURIComponent(c.nama_pelanggan || c.id)}`"
                                class="inline-flex items-center gap-1 rounded-xl bg-rose-500/10 border border-rose-500/30 px-3 py-1.5 text-xs font-semibold text-rose-700 dark:text-rose-300 transition-colors hover:bg-rose-500/20"
                            >
                                <Unplug class="size-3" /> Lihat WO Dismantle
                            </Link>

                            <button
                                v-if="!isCoordinatorTs"
                                class="inline-flex items-center gap-1 rounded-xl border border-destructive/20 bg-background px-3 py-1.5 text-xs font-medium text-destructive transition-colors hover:bg-destructive/10 disabled:opacity-40"
                                :disabled="!canManage"
                                @click.stop="destroy(c)"
                            >
                                <Trash2 class="size-3" /> Hapus
                            </button>
                        </div>
                    </div>

                    <!-- TAB 1: PERANGKAT AKTIF & PASIF (REKAP TAHUNAN) -->
                    <div v-if="getCustomerTab(c.id) === 'perangkat'" class="space-y-4">
                        <!-- Rule Work Order Notice for Pending Installation -->
                        <div v-if="c.status === 'Pending Instalasi'" class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3.5 text-xs text-amber-900 dark:text-amber-200">
                            <div class="flex items-start gap-2.5">
                                <AlertTriangle class="size-4 shrink-0 text-amber-600 mt-0.5" />
                                <div class="flex-1 space-y-1">
                                    <p class="font-bold">Aturan Input Perangkat Pelanggan Baru (Pending Instalasi)</p>
                                    <p class="text-[11px] leading-relaxed text-muted-foreground">
                                        Data perangkat aktif (ONT, Router, AP) dan perangkat pasif (Kabel FO, Roset, Patch Cord, UTP) wajib diinput melalui
                                        <strong>Form Penyelesaian Work Order</strong> oleh teknisi lapangan. Setelah diverifikasi & disetujui SPV/Manager,
                                        perangkat akan otomatis tercatat ke rekap tahunan perangkat pelanggan ini.
                                    </p>
                                    <div class="pt-1.5">
                                        <Link
                                            :href="`/work-orders?search=${encodeURIComponent(c.nama_pelanggan || c.id)}`"
                                            class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3 py-1.5 text-[11px] font-bold text-white shadow-xs hover:bg-amber-700"
                                        >
                                            <Wrench class="size-3.5" />
                                            Buka Work Order Terkait
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Sub-section: Perangkat Aktif -->
                        <div class="rounded-xl border border-border/80 bg-background/80 p-4 shadow-2xs">
                            <div class="mb-3 flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="flex size-6 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600">
                                        <Activity class="size-3.5" />
                                    </div>
                                    <h4 class="text-xs font-bold uppercase tracking-wide text-foreground">
                                        Perangkat Aktif (ONT, Router, AP, Switch)
                                    </h4>
                                </div>
                                <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-600">
                                    {{ getCustomerDevices(c).filter(d => d.category === 'aktif').length }} Unit Terpasang
                                </span>
                            </div>

                            <div v-if="getCustomerDevices(c).filter(d => d.category === 'aktif').length === 0" class="py-4 text-center text-xs text-muted-foreground">
                                Belum ada data perangkat aktif yang tercatat untuk pelanggan ini.
                            </div>

                            <div v-else class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b bg-muted/30 text-[11px] font-semibold text-muted-foreground uppercase">
                                        <tr>
                                            <th class="pb-2">Jenis Perangkat</th>
                                            <th class="pb-2">Merk & Tipe</th>
                                            <th class="pb-2">Serial Number / MAC</th>
                                            <th class="pb-2">Tahun Pasang</th>
                                            <th class="pb-2">Kondisi</th>
                                            <th class="pb-2">Lokasi Titik</th>
                                            <th class="pb-2 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/60">
                                        <tr v-for="dev in getCustomerDevices(c).filter(d => d.category === 'aktif')" :key="dev.id" class="hover:bg-muted/20">
                                            <td class="py-2.5 font-bold text-foreground">{{ dev.jenis_perangkat }}</td>
                                            <td class="py-2.5 text-muted-foreground">{{ dev.merk ?? '-' }} {{ dev.tipe_model ? `(${dev.tipe_model})` : '' }}</td>
                                            <td class="py-2.5 font-mono text-[11px]">
                                                <span v-if="dev.serial_number" class="bg-muted px-1.5 py-0.5 rounded font-semibold text-foreground">{{ dev.serial_number }}</span>
                                                <span v-else class="text-muted-foreground">-</span>
                                                <div v-if="dev.mac_address" class="text-[10px] text-muted-foreground">MAC: {{ dev.mac_address }}</div>
                                            </td>
                                            <td class="py-2.5">
                                                <span class="rounded bg-purple-500/10 text-purple-700 dark:text-purple-300 font-bold px-1.5 py-0.5 border border-purple-500/20">
                                                    {{ dev.tahun_pasang }}
                                                </span>
                                            </td>
                                            <td class="py-2.5">
                                                <span class="rounded px-2 py-0.5 text-[10px] font-semibold border" :class="dev.kondisi === 'Baik' ? 'bg-emerald-500/10 text-emerald-600 border-emerald-500/20' : 'bg-rose-500/10 text-rose-600 border-rose-500/20'">
                                                    {{ dev.kondisi }}
                                                </span>
                                            </td>
                                            <td class="py-2.5 text-muted-foreground">{{ dev.lokasi_titik ?? '-' }}</td>
                                            <td class="py-2.5 text-right whitespace-nowrap">
                                                <button type="button" class="text-muted-foreground hover:text-foreground mr-2.5 p-1 hover:bg-muted rounded" @click.stop="openEditDevice(c, dev)">
                                                    <Pencil class="size-3.5 inline" />
                                                </button>
                                                <button type="button" class="text-rose-500 hover:text-rose-700 p-1 hover:bg-destructive/10 rounded" @click.stop="destroyDevice(c, dev)">
                                                    <Trash2 class="size-3.5 inline" />
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Sub-section: Perangkat Pasif -->
                        <div class="rounded-xl border border-border/80 bg-background/80 p-4 shadow-2xs">
                            <div class="mb-3 flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="flex size-6 items-center justify-center rounded-lg bg-sky-500/10 text-sky-600">
                                        <Layers class="size-3.5" />
                                    </div>
                                    <h4 class="text-xs font-bold uppercase tracking-wide text-foreground">
                                        Perangkat Pasif & Material (Drop FO, Roset, Patch Cord, UTP)
                                    </h4>
                                </div>
                                <span class="rounded-full bg-sky-500/10 px-2 py-0.5 text-[10px] font-bold text-sky-600">
                                    {{ getCustomerDevices(c).filter(d => d.category === 'pasif').length }} Item Terpasang
                                </span>
                            </div>

                            <div v-if="getCustomerDevices(c).filter(d => d.category === 'pasif').length === 0" class="py-4 text-center text-xs text-muted-foreground">
                                Belum ada data perangkat pasif/material yang tercatat untuk pelanggan ini.
                            </div>

                            <div v-else class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b bg-muted/30 text-[11px] font-semibold text-muted-foreground uppercase">
                                        <tr>
                                            <th class="pb-2">Material / Perangkat</th>
                                            <th class="pb-2">Spesifikasi / Merk</th>
                                            <th class="pb-2">Kuantitas</th>
                                            <th class="pb-2">Tahun Pasang</th>
                                            <th class="pb-2">Kondisi</th>
                                            <th class="pb-2">Jalur / Titik Terminasi</th>
                                            <th class="pb-2 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/60">
                                        <tr v-for="dev in getCustomerDevices(c).filter(d => d.category === 'pasif')" :key="dev.id" class="hover:bg-muted/20">
                                            <td class="py-2.5 font-bold text-foreground">{{ dev.jenis_perangkat }}</td>
                                            <td class="py-2.5 text-muted-foreground">{{ dev.spesifikasi ?? dev.tipe_model ?? '-' }}</td>
                                            <td class="py-2.5 font-bold text-foreground">{{ dev.jumlah }} {{ dev.satuan }}</td>
                                            <td class="py-2.5">
                                                <span class="rounded bg-purple-500/10 text-purple-700 dark:text-purple-300 font-bold px-1.5 py-0.5 border border-purple-500/20">
                                                    {{ dev.tahun_pasang }}
                                                </span>
                                            </td>
                                            <td class="py-2.5">
                                                <span class="rounded px-2 py-0.5 text-[10px] font-semibold border" :class="dev.kondisi === 'Baik' ? 'bg-emerald-500/10 text-emerald-600 border-emerald-500/20' : 'bg-rose-500/10 text-rose-600 border-rose-500/20'">
                                                    {{ dev.kondisi }}
                                                </span>
                                            </td>
                                            <td class="py-2.5 text-muted-foreground">{{ dev.lokasi_titik ?? '-' }}</td>
                                            <td class="py-2.5 text-right whitespace-nowrap">
                                                <button type="button" class="text-muted-foreground hover:text-foreground mr-2.5 p-1 hover:bg-muted rounded" @click.stop="openEditDevice(c, dev)">
                                                    <Pencil class="size-3.5 inline" />
                                                </button>
                                                <button type="button" class="text-rose-500 hover:text-rose-700 p-1 hover:bg-destructive/10 rounded" @click.stop="destroyDevice(c, dev)">
                                                    <Trash2 class="size-3.5 inline" />
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: PROFIL & SPESIFIKASI LENGKAP PELANGGAN -->
                    <div v-else>
                        <dl
                            class="grid grid-cols-1 gap-x-3 gap-y-2.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
                        >
                            <div
                                v-for="field in getDetailFields(c)"
                                :key="field.key"
                                class="min-w-0 rounded-xl border border-border/80 bg-background/80 p-3 shadow-2xs"
                            >
                                <dt
                                    class="text-[10px] font-bold tracking-wider text-muted-foreground uppercase"
                                >
                                    {{ field.label }}
                                </dt>
                                <dd
                                    class="mt-1 text-xs font-medium break-words text-foreground"
                                >
                                    {{ detailValue(c, field.key) }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <p class="mt-4 text-xs text-muted-foreground">
                        Relasi: pelanggan ini aktif terhubung ke transaksi
                        <strong>Barang Keluar</strong>, <strong>Work Order</strong>, dan rekap inventaris tahunan.
                    </p>
                </div>
            </div>
            <div
                v-if="!filtered.length"
                class="flex flex-col items-center gap-2 rounded-2xl border border-border bg-card p-8 text-center text-xs text-muted-foreground"
            >
                <p>
                    Tidak ada data pelanggan yang cocok dengan pencarian atau filter yang dipilih.
                </p>
                <button
                    v-if="activeFilterCount > 0 || search"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground transition-colors hover:border-[#fb4f00]/40 hover:text-[#fb4f00]"
                    @click="resetFilters"
                >
                    <RotateCcw class="size-3.5" />
                    Reset Filter
                </button>
            </div>
        </div>
    </div>

    <Teleport to="body">
        <div
            v-if="showForm"
            class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
        >
            <div class="absolute inset-0 bg-black/50" @click="closeForm"></div>
            <div
                class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border bg-card shadow-xl sm:max-w-4xl sm:rounded-xl"
            >
                <div
                    class="flex items-center justify-between border-b px-4 py-3"
                >
                    <div>
                        <h2 class="font-medium">
                            {{
                                editingId
                                    ? 'Edit Pelanggan'
                                    : 'Tambah Pelanggan'
                            }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Lengkapi data pelanggan. Field BTS/BSC diambil dari
                            Data BTS/BSC.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 hover:bg-muted"
                        @click="closeForm"
                        aria-label="Tutup"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <form class="overflow-y-auto p-4" @submit.prevent="submit">
                    <div class="grid gap-4">
                        <div>
                            <h3 class="mb-2 text-sm font-medium">
                                Identitas & Layanan
                            </h3>
                            <div
                                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                            >
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >ID</label
                                    >
                                    <input
                                        :value="editingId ?? 'Otomatis'"
                                        type="text"
                                        readonly
                                        class="rounded-md border bg-muted/40 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Nama Pelanggan
                                        <span class="text-destructive"
                                            >*</span
                                        ></label
                                    >
                                    <input
                                        v-model="form.nama_pelanggan"
                                        type="text"
                                        required
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                    <p
                                        v-if="form.errors.nama_pelanggan"
                                        class="text-xs text-destructive"
                                    >
                                        {{ form.errors.nama_pelanggan }}
                                    </p>
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Status</label
                                    >
                                    <select
                                        v-model="form.status"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option
                                            v-for="status in statusOptions"
                                            :key="status"
                                            :value="status"
                                        >
                                            {{ status }}
                                        </option>
                                    </select>
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Tipe Pelanggan
                                        <span class="text-destructive"
                                            >*</span
                                        ></label
                                    >
                                    <select
                                        v-model="form.tipe_pelanggan"
                                        required
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option
                                            v-for="type in typeOptions"
                                            :key="type"
                                            :value="type"
                                        >
                                            {{ type }}
                                        </option>
                                    </select>
                                    <p
                                        v-if="form.errors.tipe_pelanggan"
                                        class="text-xs text-destructive"
                                    >
                                        {{ form.errors.tipe_pelanggan }}
                                    </p>
                                </div>

                                <!-- Terbitkan Work Order Instalasi Otomatis (FR-01) -->
                                <div
                                    v-if="!editingId"
                                    class="sm:col-span-2 lg:col-span-3 rounded-2xl border border-indigo-500/30 bg-indigo-500/10 p-3.5 space-y-2"
                                >
                                    <label class="flex items-center gap-2 cursor-pointer font-bold text-xs text-foreground">
                                        <input
                                            v-model="form.auto_create_wo"
                                            type="checkbox"
                                            class="size-4 rounded accent-[#fb4f00]"
                                        />
                                        <span>Terbitkan Work Order Instalasi Otomatis (FR-01)</span>
                                    </label>
                                    <p class="text-[11px] text-muted-foreground">
                                        Menyimpan pelanggan baru akan otomatis menerbitkan 1 Work Order berstatus Menunggu Jadwal yang langsung tampil di antrean SPV/Manager.
                                    </p>
                                    <div v-if="form.auto_create_wo" class="pt-1">
                                        <input
                                            v-model="form.wo_notes"
                                            type="text"
                                            placeholder="Catatan instruksi instalasi khusus (opsional)..."
                                            class="h-9 w-full rounded-xl border border-border bg-background px-3 text-xs"
                                        />
                                    </div>
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >CID</label
                                    >
                                    <input
                                        v-model="form.cid"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >SID</label
                                    >
                                    <input
                                        v-model="form.sid"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Cabang</label
                                    >
                                    <input
                                        v-model="form.cabang"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Item</label
                                    >
                                    <input
                                        v-model="form.item"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Area</label
                                    >
                                    <input
                                        v-model="form.area"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Sales</label
                                    >
                                    <input
                                        v-model="form.sales"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Produk</label
                                    >
                                    <input
                                        v-model="form.produk"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Segment</label
                                    >
                                    <input
                                        v-model="form.segment"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Klasifikasi Pelanggan</label
                                    >
                                    <input
                                        v-model="form.klasifikasi_pelanggan"
                                        type="text"
                                        placeholder="Platinum / Gold / Silver / Bronze"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                    <p
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        Visit otomatis: Platinum = /1Bulan,
                                        selain itu = /3Bulan.
                                    </p>
                                </div>
                                <div
                                    class="grid gap-1 sm:col-span-2 lg:col-span-3"
                                >
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Alamat</label
                                    >
                                    <textarea
                                        v-model="form.alamat"
                                        rows="2"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    ></textarea>
                                </div>
                            </div>
                        </div>

                        <div>
                            <h3 class="mb-2 text-sm font-medium">
                                Kontak & Teknis
                            </h3>
                            <div
                                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                            >
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >PIC</label
                                    >
                                    <input
                                        v-model="form.pic"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Kontak</label
                                    >
                                    <input
                                        v-model="form.kontak"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Email</label
                                    >
                                    <input
                                        v-model="form.email"
                                        type="email"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                    <p
                                        v-if="form.errors.email"
                                        class="text-xs text-destructive"
                                    >
                                        {{ form.errors.email }}
                                    </p>
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Koordinat</label
                                    >
                                    <input
                                        v-model="form.koordinat"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Lastmile</label
                                    >
                                    <select
                                        v-model="form.lastmile"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                        @change="onLastmileChange"
                                    >
                                        <option value="FO">FO</option>
                                        <option value="WIRELESS">WIRELESS</option>
                                    </select>
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Service</label
                                    >
                                    <select
                                        v-model="form.service"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    >
                                        <option value="MANAGE SERVICE">MANAGE SERVICE</option>
                                        <option value="NON MANAGE SERVICE">NON MANAGE SERVICE</option>
                                    </select>
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Bandwidth Main</label
                                    >
                                    <input
                                        v-model="form.bandwidth_main"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Bandwidth 2nd</label
                                    >
                                    <input
                                        v-model="form.bandwidth_2nd"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Bandwidth 3rd</label
                                    >
                                    <input
                                        v-model="form.bandwidth_3rd"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Aplikasi</label
                                    >
                                    <input
                                        v-model="form.aplikasi"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Main Link</label
                                    >
                                    <input
                                        v-model="form.main_link"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Backup Link</label
                                    >
                                    <input
                                        v-model="form.backup_link"
                                        type="text"
                                        class="rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >Visit</label
                                    >
                                    <input
                                        v-model="form.visit"
                                        type="text"
                                        readonly
                                        class="rounded-md border bg-muted/40 px-3 py-2 text-sm"
                                    />
                                    <p
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        Otomatis sesuai klasifikasi pelanggan.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div>
                            <div class="mb-2 flex items-center justify-between">
                                <h3 class="text-sm font-medium flex items-center gap-1.5">
                                    <span>Perangkat & Jaringan</span>
                                    <span class="inline-flex items-center gap-1 rounded-full bg-blue-500/10 px-2 py-0.5 text-[10px] font-semibold text-blue-600 dark:text-blue-400">
                                        <Wrench class="size-3" /> Diisi oleh Teknisi
                                    </span>
                                </h3>
                                <span v-if="!editingId" class="inline-flex items-center gap-1 text-[11px] font-medium text-amber-600 dark:text-amber-400">
                                    <Lock class="size-3" /> Dikunci saat pendaftaran
                                </span>
                            </div>

                            <!-- Alert Box Info Kunci Input -->
                            <div
                                v-if="!editingId"
                                class="mb-3 rounded-xl border border-blue-500/30 bg-blue-500/10 p-3.5 text-xs text-blue-700 dark:text-blue-300"
                            >
                                <div class="flex items-start gap-2.5">
                                    <Lock class="mt-0.5 size-4 shrink-0 text-blue-600 dark:text-blue-400" />
                                    <div class="space-y-1">
                                        <p class="font-bold">Bagian ini dikunci untuk pendaftaran pelanggan baru</p>
                                        <p class="text-[11px] leading-relaxed text-blue-800/80 dark:text-blue-200/80">
                                            Sesuai SOP, parameter teknis jaringan & perangkat (BTS/BSC, Router, ONT/ONU, ODP, PON Port, Radio Station, AP Sektor, Jumlah/Merk/Tipe AP) <strong>tidak diisi oleh Admin</strong>. Data ini akan diinput secara aktual oleh <strong>Tim Teknis saat instalasi di lapangan</strong> melalui Work Order dan otomatis disinkronkan ke data pelanggan setelah diverifikasi SPV/Manager.
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <div
                                v-else
                                class="mb-3 rounded-xl border border-border/80 bg-muted/40 p-3 text-xs text-muted-foreground"
                            >
                                <div class="flex items-center gap-2">
                                    <Info class="size-4 shrink-0 text-foreground" />
                                    <span>Data di bawah ini tersinkronisasi otomatis dari laporan instalasi lapangan oleh Tim Teknis (Work Order).</span>
                                </div>
                            </div>

                            <div
                                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                                :class="{ 'opacity-60 pointer-events-none': !editingId }"
                            >
                                <div class="grid gap-1">
                                    <label
                                        class="text-xs font-medium text-muted-foreground"
                                        >BTS/BSC</label
                                    >
                                    <select
                                        v-model="form.bts_bsc_id"
                                        :disabled="!editingId"
                                        class="rounded-md border bg-background px-3 py-2 text-sm disabled:bg-muted/50 disabled:cursor-not-allowed"
                                    >
                                        <option :value="null">
                                            {{ !editingId ? 'Akan dipilih teknisi saat instalasi...' : 'Pilih BTS/BSC...' }}
                                        </option>
                                        <option
                                            v-for="b in btsList"
                                            :key="b.id"
                                            :value="b.id"
                                        >
                                            {{ b.nama }} ({{ b.status }})
                                        </option>
                                    </select>
                                    <p
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        Data BTS/BSC tujuan site.
                                    </p>
                                </div>
                                <div class="grid gap-1">
                                    <div class="flex items-center justify-between">
                                        <label class="text-xs font-medium text-muted-foreground">Jenis Router</label>
                                        <button
                                            v-if="editingCustomer && getActiveRouter(editingCustomer)"
                                            type="button"
                                            class="text-[10px] font-semibold text-emerald-600 hover:underline"
                                            @click="form.jenis_router = getActiveRouter(editingCustomer)"
                                        >
                                            + Dari Perangkat
                                        </button>
                                    </div>
                                    <input
                                        v-model="form.jenis_router"
                                        type="text"
                                        :disabled="!editingId"
                                        :placeholder="!editingId ? 'Diisi oleh teknisi saat instalasi...' : ''"
                                        class="rounded-md border bg-background px-3 py-2 text-sm disabled:bg-muted/50 disabled:cursor-not-allowed"
                                    />
                                </div>

                                <!-- KHUSUS LASTMILE FO: Tampilkan ONU/ONT, ODP, PON Port (Radio Station & AP Sektor Dihilangkan) -->
                                <template v-if="form.lastmile === 'FO' || (!form.lastmile && !editingId)">
                                    <div class="grid gap-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-xs font-medium text-muted-foreground">ONU/ONT</label>
                                            <button
                                                v-if="editingCustomer && getActiveOnt(editingCustomer)"
                                                type="button"
                                                class="text-[10px] font-semibold text-emerald-600 hover:underline"
                                                @click="form.onu_ont = getActiveOnt(editingCustomer)"
                                            >
                                                + Dari Perangkat
                                            </button>
                                        </div>
                                        <input
                                            v-model="form.onu_ont"
                                            type="text"
                                            :disabled="!editingId"
                                            :placeholder="!editingId ? 'Diisi oleh teknisi saat instalasi...' : ''"
                                            class="rounded-md border bg-background px-3 py-2 text-sm disabled:bg-muted/50 disabled:cursor-not-allowed"
                                        />
                                    </div>
                                    <div class="grid gap-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-xs font-medium text-muted-foreground">ODP</label>
                                            <button
                                                v-if="editingCustomer && getPassiveOdp(editingCustomer)"
                                                type="button"
                                                class="text-[10px] font-semibold text-sky-600 hover:underline"
                                                @click="form.odp = getPassiveOdp(editingCustomer)"
                                            >
                                                + Dari Perangkat
                                            </button>
                                        </div>
                                        <input
                                            v-model="form.odp"
                                            type="text"
                                            :disabled="!editingId"
                                            :placeholder="!editingId ? 'Diisi oleh teknisi saat instalasi...' : ''"
                                            class="rounded-md border bg-background px-3 py-2 text-sm disabled:bg-muted/50 disabled:cursor-not-allowed"
                                        />
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-xs font-medium text-muted-foreground">PON Port</label>
                                        <input
                                            v-model="form.pon_port"
                                            type="text"
                                            :disabled="!editingId"
                                            :placeholder="!editingId ? 'Diisi oleh teknisi saat instalasi...' : ''"
                                            class="rounded-md border bg-background px-3 py-2 text-sm disabled:bg-muted/50 disabled:cursor-not-allowed"
                                        />
                                    </div>
                                </template>

                                <!-- KHUSUS LASTMILE WIRELESS: Tampilkan Radio Station & AP Sektor (ONU/ONT, ODP, PON Port Dihilangkan) -->
                                <template v-if="form.lastmile === 'WIRELESS'">
                                    <div class="grid gap-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-xs font-medium text-muted-foreground">Radio Station</label>
                                            <button
                                                v-if="editingCustomer && getActiveRadio(editingCustomer)"
                                                type="button"
                                                class="text-[10px] font-semibold text-emerald-600 hover:underline"
                                                @click="form.radio_station = getActiveRadio(editingCustomer)"
                                            >
                                                + Dari Perangkat
                                            </button>
                                        </div>
                                        <input
                                            v-model="form.radio_station"
                                            type="text"
                                            :disabled="!editingId"
                                            :placeholder="!editingId ? 'Diisi oleh teknisi saat instalasi...' : ''"
                                            class="rounded-md border bg-background px-3 py-2 text-sm disabled:bg-muted/50 disabled:cursor-not-allowed"
                                        />
                                    </div>
                                    <div class="grid gap-1">
                                        <label class="text-xs font-medium text-muted-foreground">AP Sektor</label>
                                        <input
                                            v-model="form.ap_sektor"
                                            type="text"
                                            :disabled="!editingId"
                                            :placeholder="!editingId ? 'Diisi oleh teknisi saat instalasi...' : ''"
                                            class="rounded-md border bg-background px-3 py-2 text-sm disabled:bg-muted/50 disabled:cursor-not-allowed"
                                        />
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-4 flex flex-col-reverse gap-2 border-t pt-4 sm:flex-row sm:justify-end"
                    >
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-muted"
                            @click="closeForm"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:opacity-50"
                        >
                            {{
                                form.processing
                                    ? 'Menyimpan...'
                                    : editingId
                                      ? 'Simpan Perubahan'
                                      : 'Simpan Pelanggan'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Tambah / Edit Perangkat Pelanggan -->
        <div
            v-if="showDeviceModal && targetCustomer"
            class="fixed inset-0 z-50 flex items-end justify-center sm:items-center p-0 sm:p-4"
        >
            <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="closeDeviceModal"></div>

            <div
                class="relative z-10 flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl border border-border bg-card shadow-2xl sm:max-w-2xl sm:rounded-2xl"
            >
                <!-- Modal Header -->
                <div class="flex items-center justify-between border-b border-border px-5 py-4">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 items-center justify-center rounded-lg bg-[#fb4f00]/10 text-[#fb4f00]">
                            <Boxes class="size-4" />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-foreground">
                                {{ deviceEditingId ? 'Edit Perangkat Pelanggan' : 'Tambah Perangkat Pelanggan' }}
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Pelanggan: <strong class="text-foreground">{{ targetCustomer.nama_pelanggan }}</strong>
                                ({{ targetCustomer.cid ?? '-' }})
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-full bg-muted p-1.5 text-muted-foreground hover:text-foreground active:scale-95"
                        @click="closeDeviceModal"
                        aria-label="Tutup"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <!-- Modal Body Form -->
                <form class="overflow-y-auto p-5 space-y-4 text-xs" @submit.prevent="submitDevice">
                    <div
                        v-if="deviceErrorMsg"
                        class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
                    >
                        {{ deviceErrorMsg }}
                    </div>

                    <div
                        v-for="(row, idx) in deviceRows"
                        :key="row.uid"
                        class="rounded-2xl border border-border/80 bg-muted/15 p-4 space-y-3.5"
                    >
                        <!-- Card Header (tampil saat mode tambah multi-perangkat) -->
                        <div
                            v-if="!deviceEditingId"
                            class="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-2.5"
                        >
                            <span class="inline-flex items-center gap-1.5 text-xs font-bold text-foreground">
                                <span class="flex size-5 items-center justify-center rounded-full bg-[#fb4f00] text-[10px] font-extrabold text-white">
                                    {{ idx + 1 }}
                                </span>
                                <span>Perangkat #{{ idx + 1 }}</span>
                            </span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-[11px] font-semibold text-foreground hover:bg-muted"
                                    title="Duplikat merk/model untuk input SN berikutnya"
                                    @click="duplicateDeviceRow(row)"
                                >
                                    <Plus class="size-3 text-[#fb4f00]" />
                                    <span>Duplikat</span>
                                </button>
                                <button
                                    v-if="deviceRows.length > 1"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-rose-500/30 bg-rose-500/10 px-2.5 py-1 text-[11px] font-semibold text-rose-600 hover:bg-rose-600 hover:text-white"
                                    @click="removeDeviceRow(row.uid)"
                                >
                                    <Trash2 class="size-3" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </div>

                        <!-- Kategori Switch -->
                        <div class="grid gap-1.5">
                            <label class="font-bold text-foreground">Kategori Perangkat <span class="text-destructive">*</span></label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="flex items-center justify-center gap-2 rounded-xl border p-2.5 font-bold cursor-pointer transition-all"
                                    :class="
                                        row.category === 'aktif'
                                            ? 'border-emerald-500 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 ring-1 ring-emerald-500'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted'
                                    "
                                    @click="onDeviceRowCategoryChange(row, 'aktif')"
                                >
                                    <Activity class="size-4 text-emerald-600" />
                                    <span>Perangkat Aktif (SN / Unit)</span>
                                </button>

                                <button
                                    type="button"
                                    class="flex items-center justify-center gap-2 rounded-xl border p-2.5 font-bold cursor-pointer transition-all"
                                    :class="
                                        row.category === 'pasif'
                                            ? 'border-sky-500 bg-sky-500/10 text-sky-700 dark:text-sky-300 ring-1 ring-sky-500'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted'
                                    "
                                    @click="onDeviceRowCategoryChange(row, 'pasif')"
                                >
                                    <Layers class="size-4 text-sky-600" />
                                    <span>Perangkat Pasif (Qty / Material)</span>
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <!-- Jenis Perangkat -->
                            <div class="grid gap-1">
                                <label class="font-medium text-muted-foreground">Jenis Perangkat / Material <span class="text-destructive">*</span></label>
                                <input
                                    v-model="row.jenis_perangkat"
                                    type="text"
                                    required
                                    :placeholder="row.category === 'aktif' ? 'Contoh: ONT/ONU, Router, Access Point' : 'Contoh: Drop Core Fiber Optik, Roset FO, Patch Cord'"
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                />
                            </div>

                            <!-- Merk / Brand -->
                            <div class="grid gap-1">
                                <label class="font-medium text-muted-foreground">Merk / Brand</label>
                                <input
                                    v-model="row.merk"
                                    type="text"
                                    placeholder="Contoh: ZTE, Mikrotik, Ruijie, Belden"
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                />
                            </div>

                            <!-- Tipe / Model -->
                            <div class="grid gap-1">
                                <label class="font-medium text-muted-foreground">Tipe / Model</label>
                                <input
                                    v-model="row.tipe_model"
                                    type="text"
                                    placeholder="Contoh: F609 V9, RB750Gr3, RG-RAP2200"
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                />
                            </div>

                            <!-- MAC Address (hanya untuk Perangkat Aktif) -->
                            <div v-if="row.category === 'aktif'" class="grid gap-1">
                                <label class="font-medium text-muted-foreground">MAC Address</label>
                                <input
                                    v-model="row.mac_address"
                                    type="text"
                                    placeholder="Contoh: 74:B5:7E:AA:BB:CC"
                                    class="rounded-xl border border-input bg-background px-3 py-2 font-mono text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                />
                            </div>

                            <!-- Spesifikasi Teknis -->
                            <div class="grid gap-1" :class="row.category === 'aktif' ? 'sm:col-span-2' : ''">
                                <label class="font-medium text-muted-foreground">Spesifikasi Singkat</label>
                                <input
                                    v-model="row.spesifikasi"
                                    type="text"
                                    placeholder="Contoh: 1 Core G.657A Outdoor, Dual Band WiFi, Gigabit"
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                />
                            </div>

                            <!-- Untuk Perangkat Aktif: Qty diganti Serial Number (SN) (1 SN = 1 Unit) -->
                            <div v-if="row.category === 'aktif'" class="grid gap-1">
                                <label class="font-bold text-emerald-700 dark:text-emerald-300">
                                    Serial Number (SN) <span class="text-[10px] font-semibold text-muted-foreground">(1 SN = 1 Unit)</span>
                                </label>
                                <input
                                    v-model="row.serial_number"
                                    type="text"
                                    placeholder="Masukkan nomor seri (SN) perangkat..."
                                    class="rounded-xl border border-emerald-500/40 bg-background px-3 py-2 font-mono text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                />
                            </div>

                            <!-- Untuk Perangkat Pasif: tetap menggunakan Jumlah (Qty) & Satuan -->
                            <div v-else class="grid grid-cols-2 gap-2">
                                <div class="grid gap-1">
                                    <label class="font-medium text-muted-foreground">Jumlah (Qty) <span class="text-destructive">*</span></label>
                                    <input
                                        v-model.number="row.jumlah"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        required
                                        class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label class="font-medium text-muted-foreground">Satuan <span class="text-destructive">*</span></label>
                                    <input
                                        v-model="row.satuan"
                                        type="text"
                                        required
                                        placeholder="Meter / Pcs / Roll"
                                        class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                    />
                                </div>
                            </div>

                            <!-- Parameter Rekap Tahunan: Tanggal Pasang & Tahun Pasang (Otomatis) -->
                            <div class="grid grid-cols-2 gap-2">
                                <div class="grid gap-1">
                                    <label class="font-bold text-[#fb4f00]">Tanggal Pasang <span class="text-destructive">*</span></label>
                                    <input
                                        v-model="row.tanggal_pasang"
                                        type="date"
                                        required
                                        class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                        @change="onDeviceRowDateChange(row)"
                                    />
                                </div>
                                <div class="grid gap-1">
                                    <label class="font-medium text-muted-foreground flex items-center justify-between">
                                        <span>Tahun Pasang</span>
                                        <span class="text-[10px] text-emerald-600 font-semibold">(Otomatis)</span>
                                    </label>
                                    <input
                                        :value="row.tahun_pasang"
                                        type="number"
                                        readonly
                                        class="rounded-xl border border-border bg-muted/50 px-3 py-2 font-bold text-xs text-foreground cursor-not-allowed"
                                    />
                                </div>
                            </div>

                            <!-- Kondisi -->
                            <div class="grid gap-1">
                                <label class="font-medium text-muted-foreground">Kondisi Perangkat <span class="text-destructive">*</span></label>
                                <select
                                    v-model="row.kondisi"
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                >
                                    <option value="Baik">Baik (Normal Operasional)</option>
                                    <option value="Rusak">Rusak</option>
                                    <option value="Perlu Penggantian">Perlu Penggantian Segera</option>
                                </select>
                            </div>

                            <!-- Status Operasional -->
                            <div class="grid gap-1">
                                <label class="font-medium text-muted-foreground">Status Pemasangan <span class="text-destructive">*</span></label>
                                <select
                                    v-model="row.status"
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                >
                                    <option value="Terpasang">Terpasang (Aktif di Site)</option>
                                    <option value="Standby">Standby (Backup)</option>
                                    <option value="Dismantle">Dismantle (Dicabut)</option>
                                </select>
                            </div>

                            <!-- Lokasi Titik Pasang -->
                            <div class="grid gap-1 sm:col-span-2">
                                <label class="font-medium text-muted-foreground">Lokasi Titik Pasang di Lokasi</label>
                                <input
                                    v-model="row.lokasi_titik"
                                    type="text"
                                    placeholder="Contoh: Ruang Server Lt. 1, Meja Kasir, Plafon Ruang Rapat"
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                />
                            </div>

                            <!-- Keterangan Tambahan -->
                            <div class="grid gap-1 sm:col-span-2">
                                <label class="font-medium text-muted-foreground">Keterangan / Catatan Teknis</label>
                                <textarea
                                    v-model="row.keterangan"
                                    rows="2"
                                    placeholder="Catatan teknis, redaman optik dBm, dsb..."
                                    class="rounded-xl border border-input bg-background px-3 py-2 text-xs focus:border-[#fb4f00] focus:ring-1 focus:ring-[#fb4f00] focus:outline-none"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Tambah Perangkat Lain (khusus mode tambah baru) -->
                    <button
                        v-if="!deviceEditingId"
                        type="button"
                        class="flex w-full items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-[#fb4f00]/40 bg-[#fb4f00]/[0.04] px-4 py-2.5 text-xs font-bold text-[#fb4f00] transition-colors hover:border-[#fb4f00] hover:bg-[#fb4f00]/10"
                        @click="addAnotherDeviceRow"
                    >
                        <Plus class="size-4" />
                        <span>Tambah Perangkat Lain ({{ deviceRows.length }} perangkat dalam antrean)</span>
                    </button>

                    <!-- Modal Actions -->
                    <div class="flex items-center justify-end gap-2 border-t border-border pt-4">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-xs font-semibold text-muted-foreground hover:bg-muted active:scale-95"
                            @click="closeDeviceModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="deviceSubmitting"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-[#e04600] active:scale-95 disabled:opacity-50"
                        >
                            {{
                                deviceSubmitting
                                    ? 'Menyimpan...'
                                    : deviceEditingId
                                        ? 'Simpan Perubahan'
                                        : deviceRows.length > 1
                                            ? `Simpan ${deviceRows.length} Perangkat`
                                            : 'Tambah Perangkat'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Modal Konfirmasi Berhenti Berlangganan / Dismantle -->
    <Teleport to="body">
        <div
            v-if="showDismantleModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
        >
            <div class="relative w-full max-w-md rounded-2xl border border-border/80 bg-card p-6 shadow-2xl">
                <div class="flex items-center justify-between border-b border-border/70 pb-3">
                    <div class="flex items-center gap-2">
                        <div class="flex size-9 items-center justify-center rounded-xl bg-rose-500/15 text-rose-600 dark:text-rose-400">
                            <Unplug class="size-5" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-foreground">Ajukan Berhenti Berlangganan</h3>
                            <p class="text-[11px] text-muted-foreground">Penerbitan Work Order Dismantle</p>
                        </div>
                    </div>
                    <button type="button" class="rounded-lg p-1 text-muted-foreground hover:bg-muted" @click="closeDismantleModal">
                        <X class="size-5" />
                    </button>
                </div>

                <form class="mt-4 space-y-4" @submit.prevent="submitDismantle">
                    <div class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-3.5 text-xs space-y-1.5">
                        <div class="flex items-center justify-between font-bold text-foreground">
                            <span>{{ activeCustomerForDismantle?.nama_pelanggan }}</span>
                            <span class="rounded bg-rose-500/20 px-1.5 py-0.5 text-[10px] font-extrabold text-rose-700 dark:text-rose-300">
                                {{ activeCustomerForDismantle?.status }}
                            </span>
                        </div>
                        <p v-if="activeCustomerForDismantle?.cid" class="font-mono text-[11px] text-muted-foreground">
                            CID: {{ activeCustomerForDismantle.cid }}
                        </p>
                        <p class="text-[11px] text-rose-900 dark:text-rose-300 leading-relaxed pt-1 border-t border-rose-500/20">
                            Proses ini akan mengubah status pelanggan menjadi <strong>Pending Dismantle</strong> dan secara otomatis menerbitkan <strong>Work Order Dismantle</strong> baru untuk penugasan tim teknisi dan penarikan perangkat kembali ke gudang.
                        </p>
                    </div>

                    <div>
                        <label class="text-xs font-bold text-foreground">Catatan / Alasan Berhenti Berlangganan *</label>
                        <textarea
                            v-model="dismantleForm.notes"
                            required
                            rows="3"
                            placeholder="Tuliskan catatan alasan pelanggan berhenti, instruksi penarikan perangkat..."
                            class="mt-1 w-full rounded-xl border border-border bg-background p-3 text-xs font-medium text-foreground focus:border-[#fb4f00] focus:outline-none"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-border/70">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted"
                            @click="closeDismantleModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="dismantleForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-rose-600 to-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-xs hover:brightness-105 active:scale-95 disabled:opacity-50"
                        >
                            <Unplug class="size-4" />
                            <span>{{ dismantleForm.processing ? 'Memproses...' : 'Terbitkan WO Dismantle' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
