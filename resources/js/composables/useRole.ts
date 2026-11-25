import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type AppRole =
    | 'manager'
    | 'spv'
    | 'admin'
    | 'teknisi'
    | 'ts_representative'
    | 'ts_area';

type SharedProps = {
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            role: AppRole;
            can_manage: boolean;
            can_view_reports: boolean;
            can_manage_users: boolean;
            can_approve: boolean;
            can_view_activity_logs: boolean;
        } | null;
    };
};

const roleLabels: Record<AppRole, string> = {
    manager: 'Manager (Full Akses)',
    spv: 'SPV (Full Akses)',
    admin: 'Admin (Kelola Data)',
    teknisi: 'Teknisi (Input Transaksi)',
    ts_representative: 'Technical Support Representative (Input Transaksi)',
    ts_area: 'Technical Support Area (Input Transaksi)',
};

export function useRole() {
    const page = usePage<SharedProps>();
    const user = computed(() => page.props.auth?.user ?? null);
    const role = computed<AppRole>(() => user.value?.role ?? 'teknisi');
    const roleLabel = computed(() => roleLabels[role.value] ?? 'Pengguna');
    const isTeknisi = computed(
        () =>
            role.value === 'teknisi' ||
            role.value === 'ts_representative' ||
            role.value === 'ts_area',
    );
    const isTsRepresentative = computed(() => role.value === 'ts_representative');
    const isTsArea = computed(() => role.value === 'ts_area');
    const isSpv = computed(() => role.value === 'spv');
    const isManager = computed(() => role.value === 'manager');
    const canManage = computed(
        () => user.value?.can_manage ?? !isTeknisi.value,
    );
    const canViewReports = computed(
        () => user.value?.can_view_reports ?? !isTeknisi.value,
    );
    const canManageUsers = computed(
        () =>
            user.value?.can_manage_users ??
            (role.value === 'manager' || role.value === 'spv'),
    );
    const canApprove = computed(
        () =>
            user.value?.can_approve ??
            (role.value === 'manager' || role.value === 'spv'),
    );
    const canViewActivityLogs = computed(
        () =>
            user.value?.can_view_activity_logs ??
            (role.value === 'manager' || role.value === 'spv'),
    );

    return {
        role,
        roleLabel,
        user,
        isTeknisi,
        isTsRepresentative,
        isTsArea,
        isSpv,
        isManager,
        canManage,
        canViewReports,
        canManageUsers,
        canApprove,
        canViewActivityLogs,
    };
}
