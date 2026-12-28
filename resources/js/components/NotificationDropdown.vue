<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    ArrowDownToLine,
    ArrowRight,
    ArrowUpFromLine,
    Bell,
    Boxes,
    Check,
    CheckCheck,
    CheckCircle2,
    Clock,
    Eye,
    Layers,
    Package,
    Shield,
    Sparkles,
    UserCheck,
    Users,
    Wrench,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRole } from '@/composables/useRole';

const { canApprove, isTeknisi } = useRole();
const page = usePage();

const isOpen = ref(false);
const activeTab = ref<'all' | 'actions'>('all');
const dropdownRef = ref<HTMLElement | null>(null);
const isMarkingRead = ref(false);

const notificationsData = computed(() => {
    return (
        (page.props as any).notifications_data ?? {
            unread_count: 0,
            activities: [],
            action_items: [],
        }
    );
});

const unreadCount = computed<number>(() => {
    return notificationsData.value.unread_count ?? 0;
});

const activities = computed<any[]>(() => {
    return notificationsData.value.activities ?? [];
});

const actionItems = computed<any[]>(() => {
    return notificationsData.value.action_items ?? [];
});

const pendingApprovalsList = computed<any[]>(() => {
    return (page.props as any).pending_approvals ?? [];
});

function toggleDropdown() {
    isOpen.value = !isOpen.value;
}

function closeDropdown() {
    isOpen.value = false;
}

function handleClickOutside(event: MouseEvent) {
    if (dropdownRef.value && !dropdownRef.value.contains(event.target as Node)) {
        closeDropdown();
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
});

function markAllAsRead() {
    if (isMarkingRead.value) return;
    isMarkingRead.value = true;
    router.post(
        '/notifikasi/mark-read',
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isMarkingRead.value = false;
            },
        },
    );
}

function approve(id: number) {
    if (!confirm('Setujui permintaan transaksi ini sekarang?')) return;
    router.post(`/transaksi/${id}/setujui`, {}, { preserveScroll: true });
}

function reject(id: number) {
    const reason = prompt('Masukkan alasan penolakan permintaan ini:');
    if (reason === null) return;
    router.post(`/transaksi/${id}/tolak`, { reason }, { preserveScroll: true });
}

function getModuleIcon(module: string) {
    const m = (module || '').toLowerCase();
    if (m === 'work_order') return Wrench;
    if (m === 'bts_preventive' || m === 'regular_activity') return Clock;
    if (m === 'transaksi_masuk') return ArrowDownToLine;
    if (m === 'transaksi_keluar') return ArrowUpFromLine;
    if (m === 'stok') return Boxes;
    if (m === 'pelanggan') return Users;
    if (m === 'pengguna') return Shield;
    return Activity;
}

function getModuleColor(module: string) {
    const m = (module || '').toLowerCase();
    if (m === 'work_order') return 'bg-blue-500/10 text-blue-500 border-blue-500/20';
    if (m === 'bts_preventive' || m === 'regular_activity') return 'bg-[#fb4f00]/10 text-[#fb4f00] border-[#fb4f00]/20';
    if (m === 'transaksi_masuk') return 'bg-emerald-500/10 text-emerald-500 border-emerald-500/20';
    if (m === 'transaksi_keluar') return 'bg-[#fb4f00]/10 text-[#fb4f00] border-[#fb4f00]/20';
    if (m === 'stok') return 'bg-amber-500/10 text-amber-500 border-amber-500/20';
    if (m === 'pelanggan') return 'bg-indigo-500/10 text-indigo-500 border-indigo-500/20';
    if (m === 'pengguna') return 'bg-purple-500/10 text-purple-500 border-purple-500/20';
    return 'bg-muted text-muted-foreground border-border';
}
</script>

<template>
    <div ref="dropdownRef" class="relative">
        <!-- Bell Trigger Button (Available for ALL user roles) -->
        <button
            type="button"
            class="relative flex size-9 items-center justify-center rounded-xl border border-border/80 bg-background transition-all hover:border-[#fb4f00]/40 hover:bg-[#fb4f00]/5 active:scale-95"
            :class="{
                'border-[#fb4f00] bg-[#fb4f00]/5 ring-2 ring-[#fb4f00]/20': isOpen,
            }"
            aria-label="Pusat Notifikasi & Aktivitas"
            @click="toggleDropdown"
        >
            <Bell class="size-4 text-foreground" />
            <!-- Notification Badge Counter -->
            <span
                v-if="unreadCount > 0"
                class="absolute -top-1 -right-1 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[#fb4f00] px-1 text-[10px] font-extrabold text-white shadow-xs"
            >
                <span
                    class="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#fb4f00] opacity-50"
                ></span>
                <span class="relative">{{ unreadCount > 9 ? '9+' : unreadCount }}</span>
            </span>
        </button>

        <!-- Mobile Backdrop Overlay -->
        <div
            v-if="isOpen"
            class="fixed inset-0 z-40 bg-black/30 backdrop-blur-xs sm:hidden"
            @click="closeDropdown"
        />

        <!-- Notification Pop-up Dialog / Dropdown -->
        <div
            v-if="isOpen"
            class="fixed left-3 right-3 top-16 z-50 mx-auto max-w-[calc(100vw-24px)] overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xl transition-all duration-150 animate-in zoom-in-95 fade-in sm:absolute sm:left-auto sm:right-0 sm:top-11 sm:mx-0 sm:w-96 sm:max-w-none"
        >
            <!-- Header -->
            <div class="border-b border-border/70 bg-muted/40 px-4 py-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div
                            class="flex size-7 items-center justify-center rounded-lg bg-[#fb4f00]/10 text-[#fb4f00]"
                        >
                            <Bell class="size-4" />
                        </div>
                        <div>
                            <h4 class="text-xs font-bold text-foreground">
                                Notifikasi & Aktivitas
                            </h4>
                            <p class="text-[10px] text-muted-foreground">
                                Informasi terbaru aktivitas sistem BLiP
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button
                            v-if="unreadCount > 0"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[10px] font-semibold text-[#fb4f00] hover:bg-[#fb4f00]/10 transition-colors"
                            :disabled="isMarkingRead"
                            title="Tandai semua telah dibaca"
                            @click="markAllAsRead"
                        >
                            <CheckCheck class="size-3" />
                            <span>{{ isMarkingRead ? 'Memproses...' : 'Tandai Dibaca' }}</span>
                        </button>
                        <button
                            type="button"
                            class="size-6 inline-flex items-center justify-center rounded-md text-muted-foreground hover:bg-muted"
                            @click="closeDropdown"
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>
                </div>

                <!-- Tabs: Semua Aktivitas vs Tugas / Aksi -->
                <div class="mt-2.5 flex rounded-lg bg-background/80 p-0.5 border border-border/60">
                    <button
                        type="button"
                        class="flex-1 rounded-md py-1 text-[11px] font-medium transition-all"
                        :class="
                            activeTab === 'all'
                                ? 'bg-primary text-primary-foreground font-semibold shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="activeTab = 'all'"
                    >
                        Semua Aktivitas ({{ activities.length }})
                    </button>
                    <button
                        type="button"
                        class="flex-1 rounded-md py-1 text-[11px] font-medium transition-all relative"
                        :class="
                            activeTab === 'actions'
                                ? 'bg-primary text-primary-foreground font-semibold shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="activeTab = 'actions'"
                    >
                        Tugas & Aksi
                        <span
                            v-if="actionItems.length > 0 || pendingApprovalsList.length > 0"
                            class="ml-1 rounded-full bg-[#fb4f00] px-1.5 py-0.2 text-[9px] text-white"
                        >
                            {{ actionItems.length + pendingApprovalsList.length }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- List Body: Tab 1 - Semua Aktivitas -->
            <div v-if="activeTab === 'all'" class="max-h-[calc(70vh-100px)] sm:max-h-[380px] divide-y divide-border/60 overflow-y-auto">
                <div
                    v-if="activities.length === 0"
                    class="py-10 text-center text-xs text-muted-foreground space-y-1"
                >
                    <Activity class="mx-auto size-6 text-muted-foreground/40" />
                    <p>Belum ada aktivitas terbaru tercatat.</p>
                </div>

                <Link
                    v-for="act in activities"
                    :key="act.id"
                    :href="act.url"
                    class="block p-3 transition-colors hover:bg-muted/40 relative group"
                    :class="{ 'bg-primary/5': act.is_unread }"
                    @click="closeDropdown"
                >
                    <div class="flex items-start gap-2.5">
                        <div
                            class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg border"
                            :class="getModuleColor(act.module)"
                        >
                            <component :is="getModuleIcon(act.module)" class="size-3.5" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-xs font-semibold text-foreground line-clamp-1">
                                    {{ act.title }}
                                </span>
                                <span class="text-[10px] text-muted-foreground shrink-0">
                                    {{ act.created_at_human }}
                                </span>
                            </div>

                            <p class="text-[11px] text-foreground/80 line-clamp-2 leading-relaxed">
                                {{ act.description }}
                            </p>

                            <div class="flex items-center gap-2 pt-0.5 text-[10px] text-muted-foreground">
                                <span class="font-medium text-foreground/90">
                                    👤 {{ act.user_name }} ({{ act.user_role }})
                                </span>
                                <span v-if="act.subject_ref" class="font-mono text-primary truncate max-w-[120px]">
                                    #{{ act.subject_ref }}
                                </span>
                            </div>
                        </div>

                        <!-- Unread dot -->
                        <span
                            v-if="act.is_unread"
                            class="mt-1 size-2 rounded-full bg-[#fb4f00] shrink-0"
                            title="Belum dibaca"
                        ></span>
                    </div>
                </Link>
            </div>

            <!-- List Body: Tab 2 - Tugas & Aksi (Approvals, WO Schedules, etc.) -->
            <div v-else class="max-h-[calc(70vh-100px)] sm:max-h-[380px] divide-y divide-border/60 overflow-y-auto">
                <!-- Action Items for Teknisi / SPV -->
                <div
                    v-if="actionItems.length === 0 && pendingApprovalsList.length === 0"
                    class="py-10 text-center text-xs text-muted-foreground space-y-1"
                >
                    <CheckCircle2 class="mx-auto size-6 text-emerald-500/60" />
                    <p class="font-medium text-foreground">Semua tugas Anda beres!</p>
                    <p class="text-[11px]">Tidak ada permintaan atau jadwal pending saat ini.</p>
                </div>

                <!-- 1. SPV Pending Approvals Transaksi (dengan tombol 1-click aksi) -->
                <div
                    v-for="item in pendingApprovalsList"
                    :key="'appr-' + item.id"
                    class="space-y-2 p-3 transition-colors hover:bg-muted/30"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <span
                                :class="[
                                    'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold',
                                    item.direction === 'in'
                                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                        : 'bg-[#fb4f00]/15 text-[#fb4f00]',
                                ]"
                            >
                                <component
                                    :is="item.direction === 'in' ? ArrowDownToLine : ArrowUpFromLine"
                                    class="size-3"
                                />
                                {{ item.direction === 'in' ? 'Barang Masuk' : 'Barang Keluar' }}
                            </span>
                            <span class="font-mono text-xs font-bold text-foreground">
                                {{ item.reference }}
                            </span>
                        </div>
                        <span class="text-[10px] text-muted-foreground">
                            {{ item.created_at_human }}
                        </span>
                    </div>

                    <div class="space-y-0.5 text-xs">
                        <p class="line-clamp-2 text-foreground">
                            <strong>{{ item.user_name }}</strong>: {{ item.summary }}
                        </p>
                        <p v-if="item.customer_name" class="text-[11px] text-muted-foreground">
                            🎯 {{ item.customer_name }}
                        </p>
                    </div>

                    <div class="flex items-center gap-1.5 pt-1">
                        <button
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-lg bg-emerald-600 px-2 py-1 text-[11px] font-bold text-white transition-all hover:bg-emerald-700 active:scale-95 shadow-xs"
                            @click="approve(item.id)"
                        >
                            <Check class="size-3" />
                            <span>Setujui</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1 rounded-lg border border-border bg-background px-2 py-1 text-[11px] font-bold text-muted-foreground transition-all hover:bg-destructive/10 hover:text-destructive active:scale-95"
                            @click="reject(item.id)"
                        >
                            <X class="size-3" />
                            <span>Tolak</span>
                        </button>
                    </div>
                </div>

                <!-- 2. Other Action Items (e.g. Assigned WO for technician, verification for SPV) -->
                <Link
                    v-for="actItem in actionItems"
                    :key="actItem.id"
                    :href="actItem.url"
                    class="block p-3 transition-colors hover:bg-muted/40 relative group"
                    @click="closeDropdown"
                >
                    <div class="space-y-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-xs font-semibold text-foreground line-clamp-1">
                                {{ actItem.title }}
                            </span>
                            <span
                                v-if="actItem.badge"
                                class="rounded-md px-1.5 py-0.5 text-[9px] font-bold shrink-0"
                                :class="actItem.badge_class || 'bg-primary/10 text-primary'"
                            >
                                {{ actItem.badge }}
                            </span>
                        </div>
                        <p class="text-[11px] text-foreground/80 line-clamp-2">
                            {{ actItem.description }}
                        </p>
                        <div class="flex items-center justify-between text-[10px] text-muted-foreground pt-0.5">
                            <span>{{ actItem.created_at_human }}</span>
                            <span class="text-primary font-medium group-hover:underline inline-flex items-center gap-0.5">
                                Lihat Detail <ArrowRight class="size-2.5" />
                            </span>
                        </div>
                    </div>
                </Link>
            </div>

            <!-- Footer -->
            <div class="flex items-center justify-between border-t border-border/70 bg-muted/30 px-4 py-2.5 text-[11px]">
                <div class="flex items-center gap-3">
                    <Link
                        href="/work-orders"
                        class="font-medium text-muted-foreground hover:text-foreground transition-colors"
                        @click="closeDropdown"
                    >
                        Work Orders
                    </Link>
                    <Link
                        href="/work-orders/regular-activity"
                        class="font-medium text-muted-foreground hover:text-foreground transition-colors"
                        @click="closeDropdown"
                    >
                        Reguler Activity
                    </Link>
                </div>
                <Link
                    href="/dashboard"
                    class="font-semibold text-[#fb4f00] hover:underline transition-colors"
                    @click="closeDropdown"
                >
                    Dashboard Utama →
                </Link>
            </div>
        </div>
    </div>
</template>
