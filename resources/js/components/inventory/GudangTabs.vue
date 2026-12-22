<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowDownToLine,
    ArrowUpFromLine,
    Boxes,
    FileBarChart2,
} from '@lucide/vue';
import { computed } from 'vue';
import { useRole } from '@/composables/useRole';

export type GudangTabKey = 'incoming' | 'outgoing' | 'stock' | 'reports';

defineProps<{
    active: GudangTabKey;
}>();

const { canViewReports } = useRole();

const tabs = computed(() => {
    const list: Array<{
        key: GudangTabKey;
        label: string;
        href: string;
        icon: typeof ArrowDownToLine;
    }> = [
        {
            key: 'stock',
            label: 'Stock',
            href: '/stok',
            icon: Boxes,
        },
        {
            key: 'incoming',
            label: 'Barang Masuk',
            href: '/barang-masuk',
            icon: ArrowDownToLine,
        },
        {
            key: 'outgoing',
            label: 'Barang Keluar',
            href: '/barang-keluar',
            icon: ArrowUpFromLine,
        },
    ];

    if (canViewReports.value) {
        list.push({
            key: 'reports',
            label: 'Laporan',
            href: '/laporan',
            icon: FileBarChart2,
        });
    }

    return list;
});
</script>

<template>
    <div class="flex flex-wrap items-center gap-2 border-b border-border pb-3">
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-all"
            :class="
                active === tab.key
                    ? 'bg-[#fb4f00] text-white shadow-xs'
                    : 'border border-border bg-card text-muted-foreground hover:border-[#fb4f00]/40 hover:text-foreground'
            "
        >
            <component :is="tab.icon" class="size-4" />
            <span>{{ tab.label }}</span>
        </Link>
    </div>
</template>
