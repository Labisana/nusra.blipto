<script setup lang="ts">
import { AlertCircle, FileDown, FileText, Loader2, X, ZoomIn, ZoomOut } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';

const props = defineProps<{
    open: boolean;
    url: string | null;
    title?: string;
    subtitle?: string;
}>();

const emit = defineEmits<{
    close: [];
}>();

const containerRef = ref<HTMLElement | null>(null);
const loading = ref(false);
const errorMessage = ref('');
const zoom = ref(100);

function zoomIn() {
    zoom.value = Math.min(150, zoom.value + 15);
}

function zoomOut() {
    zoom.value = Math.max(60, zoom.value - 15);
}

function resetZoom() {
    zoom.value = 100;
}

async function loadPreview() {
    if (!props.open || !props.url) return;

    loading.value = true;
    errorMessage.value = '';
    zoom.value = 100;

    await nextTick();
    if (containerRef.value) {
        containerRef.value.innerHTML = '';
    }

    try {
        const res = await fetch(props.url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/octet-stream, */*',
            },
        });

        if (!res.ok) {
            throw new Error(`Dokumen tidak dapat dimuat (HTTP ${res.status}).`);
        }

        const buffer = await res.arrayBuffer();
        if (!buffer || buffer.byteLength === 0) {
            throw new Error('File dokumen Word kosong.');
        }

        const { renderAsync } = await import('docx-preview');
        await nextTick();

        if (!containerRef.value) return;

        await renderAsync(buffer, containerRef.value, undefined, {
            className: 'docx-preview-page',
            inWrapper: true,
            ignoreWidth: false,
            ignoreHeight: false,
            ignoreFonts: false,
            breakPages: true,
            useBase64URL: true,
            renderHeaders: true,
            renderFooters: true,
            renderFootnotes: true,
            renderEndnotes: true,
        });
    } catch (err: any) {
        errorMessage.value = err?.message || 'Gagal merender preview dokumen Word (.docx).';
    } finally {
        loading.value = false;
    }
}

watch(
    () => [props.open, props.url],
    ([isOpen]) => {
        if (isOpen) {
            loadPreview();
        }
    },
    { immediate: true },
);
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-[60] flex items-center justify-center bg-black/70 p-2 sm:p-4 backdrop-blur-xs"
        >
            <div class="flex h-[94vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                <!-- Header -->
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-3 sm:px-5">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400">
                            <FileText class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="truncate text-sm font-bold text-foreground">
                                {{ title || 'Preview Report Word (.docx)' }}
                            </h3>
                            <p v-if="subtitle" class="truncate text-[11px] text-muted-foreground">
                                {{ subtitle }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <!-- Zoom Controls -->
                        <div class="hidden items-center rounded-xl border border-border bg-background p-0.5 sm:inline-flex">
                            <button
                                type="button"
                                class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                title="Perkecil"
                                @click="zoomOut"
                            >
                                <ZoomOut class="size-3.5" />
                            </button>
                            <button
                                type="button"
                                class="px-2 text-[11px] font-bold text-foreground"
                                title="Reset Zoom"
                                @click="resetZoom"
                            >
                                {{ zoom }}%
                            </button>
                            <button
                                type="button"
                                class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                title="Perbesar"
                                @click="zoomIn"
                            >
                                <ZoomIn class="size-3.5" />
                            </button>
                        </div>

                        <a
                            v-if="url"
                            :href="url"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-3 py-1.5 text-xs font-bold text-white shadow-xs transition-colors hover:bg-sky-700"
                        >
                            <FileDown class="size-3.5" />
                            <span class="hidden sm:inline">Unduh .docx</span>
                        </a>

                        <button
                            type="button"
                            class="rounded-xl border border-border bg-background p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                            title="Tutup Preview"
                            @click="emit('close')"
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                </div>

                <!-- Preview Viewport -->
                <div class="relative flex-1 overflow-auto bg-slate-200/80 p-3 sm:p-6 dark:bg-slate-900/90">
                    <!-- Loading -->
                    <div
                        v-if="loading"
                        class="flex h-full min-h-[320px] flex-col items-center justify-center gap-3 text-muted-foreground"
                    >
                        <Loader2 class="size-8 animate-spin text-[#fb4f00]" />
                        <p class="text-xs font-semibold">Memuat preview dokumen Word (.docx)...</p>
                    </div>

                    <!-- Error -->
                    <div
                        v-else-if="errorMessage"
                        class="mx-auto flex max-w-md flex-col items-center justify-center gap-3 rounded-2xl border border-rose-500/30 bg-card p-8 text-center shadow-sm"
                    >
                        <AlertCircle class="size-8 text-rose-500" />
                        <p class="text-sm font-bold text-foreground">Gagal Menampilkan Preview</p>
                        <p class="text-xs text-muted-foreground">{{ errorMessage }}</p>
                        <a
                            v-if="url"
                            :href="url"
                            class="mt-1 inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white hover:bg-sky-700"
                        >
                            <FileDown class="size-3.5" />
                            <span>Unduh Dokumen (.docx)</span>
                        </a>
                    </div>

                    <!-- Rendered DOCX -->
                    <div
                        v-show="!loading && !errorMessage"
                        class="docx-preview-host mx-auto origin-top transition-transform"
                        :style="{
                            transform: `scale(${zoom / 100})`,
                            width: zoom > 100 ? `${10000 / zoom}%` : '100%',
                        }"
                    >
                        <div ref="containerRef" class="docx-render-root"></div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.docx-render-root :deep(.docx-wrapper) {
    background: transparent !important;
    padding: 0 !important;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 16px;
}

.docx-render-root :deep(section.docx-preview-page) {
    box-shadow: 0 6px 24px rgba(15, 23, 42, 0.16) !important;
    border-radius: 6px;
    background: #ffffff !important;
    color: #111827 !important;
    margin-bottom: 0 !important;
    max-width: 100%;
    overflow-x: auto;
}

.docx-render-root :deep(img) {
    max-width: 100%;
    height: auto;
}
</style>
