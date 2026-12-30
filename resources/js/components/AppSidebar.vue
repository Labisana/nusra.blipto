<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Boxes,
    CalendarCheck2,
    ClipboardList,
    LayoutGrid,
    Map,
    RadioTower,
    ScrollText,
    ShieldCheck,
    UserCog,
    Users,
    Warehouse,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useRole } from '@/composables/useRole';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const { canViewReports, canManage, canManageUsers, canApprove, canSchedule, canViewRecap, canViewActivityLogs, isSpv, isTeknisi } = useRole();
const { isMobile, setOpenMobile } = useSidebar();
const page = usePage();

function onNavigate() {
    if (isMobile.value) {
        setOpenMobile(false);
    }
}

const pendingCount = computed<number>(() => {
    return (page.props as any).pending_approvals_count ?? 0;
});

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
    ];

    if (!isTeknisi.value) {
        items.push({
            title: 'Pelanggan',
            href: '/pelanggan',
            icon: Users,
            items: [
                {
                    title: 'Data Pelanggan',
                    href: '/pelanggan',
                    icon: Users,
                },
                {
                    title: 'Rekap Perangkat',
                    href: '/pelanggan/rekap-perangkat',
                    icon: Boxes,
                },
            ],
        });
    } else {
        items.push({
            title: 'Pelanggan',
            href: '/pelanggan',
            icon: Users,
        });
    }

    items.push({
        title: 'Work Order',
        href: '/work-orders',
        icon: ClipboardList,
    });

    items.push({
        title: 'Reguler Activity',
        href: '/work-orders/reguler-activity',
        icon: CalendarCheck2,
    });

    if (canViewRecap.value) {
        items.push({
            title: 'Rekap Kegiatan',
            href: '/work-orders/rekap-kegiatan',
            icon: CalendarCheck2,
        });
    }

    if (canApprove.value || canSchedule.value) {
        items.push({
            title: 'Approval Hub',
            href: '/persetujuan',
            icon: ShieldCheck,
            badge:
                pendingCount.value > 0 ? String(pendingCount.value) : undefined,
        });
    }

    items.push({
        title: 'Data BTS/BSC',
        href: '/bts-bsc',
        icon: RadioTower,
    });

    items.push({
        title: 'Infrastruktur FO',
        href: '/infrastruktur-fo',
        icon: Map,
    });

    items.push({
        title: 'Gudang',
        href: '/stok',
        icon: Warehouse,
        activeUrls: ['/stok', '/barang-masuk', '/barang-keluar', '/laporan'],
    });

    if (canManageUsers.value) {
        items.push({
            title: 'Pengguna',
            href: '/pengguna',
            icon: UserCog,
        });
    }

    if (canViewActivityLogs.value) {
        items.push({
            title: 'Log Aktivitas',
            href: '/log-aktivitas',
            icon: ScrollText,
        });
    }

    return items;
});

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()" @click="onNavigate">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
