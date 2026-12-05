<script setup lang="ts">
import {
    Camera,
    Image as ImageIcon,
    MapPin,
    RefreshCw,
    Smartphone,
    X,
} from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps<{
    open: boolean;
    siteName: string;
    siteAddress: string;
    itemLabel: string;
    officers: string;
    referenceCode: string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'captured', file: File): void;
}>();

const videoEl = ref<HTMLVideoElement | null>(null);
const facingMode = ref<'environment' | 'user'>('environment');
const cameraReady = ref(false);
const cameraError = ref<string | null>(null);
const isCapturing = ref(false);
const applyWatermarkOnImport = ref(false);

const gpsLat = ref<number | null>(null);
const gpsLng = ref<number | null>(null);
const gpsAcc = ref<number | null>(null);
const gpsStatus = ref<'loading' | 'ok' | 'error'>('loading');
const nowLabel = ref('');

let mediaStream: MediaStream | null = null;
let geoWatchId: number | null = null;
let clockTimer: number | null = null;

function formatNow(): string {
    const d = new Date();
    const datePart = d.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
    const timePart = d.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    });
    return `${datePart} ${timePart} WITA`;
}

function startClock() {
    nowLabel.value = formatNow();
    stopClock();
    clockTimer = window.setInterval(() => {
        nowLabel.value = formatNow();
    }, 1000);
}

function stopClock() {
    if (clockTimer !== null) {
        window.clearInterval(clockTimer);
        clockTimer = null;
    }
}

function startGeo() {
    if (!('geolocation' in navigator)) {
        gpsStatus.value = 'error';
        return;
    }
    gpsStatus.value = 'loading';
    geoWatchId = navigator.geolocation.watchPosition(
        (pos) => {
            gpsLat.value = pos.coords.latitude;
            gpsLng.value = pos.coords.longitude;
            gpsAcc.value = Math.round(pos.coords.accuracy);
            gpsStatus.value = 'ok';
        },
        () => {
            gpsStatus.value = 'error';
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 5000 },
    );
}

function stopGeo() {
    if (geoWatchId !== null && 'geolocation' in navigator) {
        navigator.geolocation.clearWatch(geoWatchId);
        geoWatchId = null;
    }
}

async function startCamera() {
    stopCamera();
    cameraReady.value = false;
    cameraError.value = null;

    if (!navigator?.mediaDevices?.getUserMedia) {
        cameraError.value =
            'Kamera live browser membutuhkan HTTPS. Gunakan tombol "Kamera HP / Conota" di bawah untuk langsung membuka aplikasi kamera / Conota di perangkat Anda.';
        return;
    }

    try {
        mediaStream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: facingMode.value },
                width: { ideal: 1280 },
                height: { ideal: 960 },
            },
            audio: false,
        });

        if (videoEl.value) {
            videoEl.value.srcObject = mediaStream;
            await videoEl.value.play();
            cameraReady.value = true;
        }
    } catch {
        cameraError.value =
            'Tidak dapat mengakses kamera live browser (izin ditolak atau perangkat tidak mendukung). Gunakan tombol "Kamera HP / Conota" atau "Pilih Galeri".';
    }
}

function stopCamera() {
    if (mediaStream) {
        mediaStream.getTracks().forEach((t) => t.stop());
        mediaStream = null;
    }
    cameraReady.value = false;
}

function switchCamera() {
    facingMode.value = facingMode.value === 'environment' ? 'user' : 'environment';
    void startCamera();
}

function drawConotaWatermark(
    ctx: CanvasRenderingContext2D,
    width: number,
    height: number,
) {
    const pad = Math.max(14, Math.round(width * 0.02));
    const fontSize = Math.max(14, Math.round(width * 0.019));
    const lineHeight = Math.round(fontSize * 1.4);

    const coordsText =
        gpsLat.value !== null && gpsLng.value !== null
            ? `${gpsLat.value.toFixed(6)}, ${gpsLng.value.toFixed(6)}${gpsAcc.value ? ` (±${gpsAcc.value}m)` : ''}`
            : 'GPS tidak tersedia';

    const lines = [
        `BLiP NUSRA · PREVENTIVE (${props.referenceCode})`,
        `Waktu   : ${formatNow()}`,
        `GPS     : ${coordsText}`,
        `Site    : ${props.siteName}`,
        `Item    : ${props.itemLabel}`,
        `Petugas : ${props.officers}`,
    ];
    if (props.siteAddress && props.siteAddress !== '-') {
        const addr =
            props.siteAddress.length > 72
                ? `${props.siteAddress.slice(0, 72)}...`
                : props.siteAddress;
        lines.push(`Alamat  : ${addr}`);
    }

    const boxHeight = pad * 2 + lines.length * lineHeight;
    const boxY = height - boxHeight - pad;
    const boxWidth = Math.min(width - pad * 2, Math.max(Math.round(width * 0.68), 420));

    // Dark Conota-style translucent backdrop
    ctx.fillStyle = 'rgba(0, 0, 0, 0.68)';
    ctx.fillRect(pad, boxY, boxWidth, boxHeight);

    // Orange left accent bar
    ctx.fillStyle = '#fb4f00';
    ctx.fillRect(pad, boxY, 6, boxHeight);

    ctx.textBaseline = 'top';
    lines.forEach((line, idx) => {
        ctx.font =
            idx === 0
                ? `bold ${fontSize}px sans-serif`
                : `${Math.round(fontSize * 0.92)}px monospace`;
        ctx.fillStyle = idx === 0 ? '#ff9d66' : '#ffffff';
        ctx.fillText(
            line,
            pad + 16,
            boxY + pad + idx * lineHeight,
            boxWidth - 28,
        );
    });
}

async function captureLivePhoto() {
    if (!videoEl.value || !cameraReady.value || isCapturing.value) return;
    isCapturing.value = true;
    try {
        const video = videoEl.value;
        const w = video.videoWidth || 1280;
        const h = video.videoHeight || 720;

        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        ctx.drawImage(video, 0, 0, w, h);
        drawConotaWatermark(ctx, w, h);

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.88),
        );
        if (!blob) return;

        const safeLabel = props.itemLabel.replace(/[^a-zA-Z0-9_-]+/g, '_').slice(0, 32);
        const file = new File([blob], `conota_${safeLabel}_${Date.now()}.jpg`, {
            type: 'image/jpeg',
        });

        emit('captured', file);
        emit('close');
    } finally {
        isCapturing.value = false;
    }
}

async function onNativeFileSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    if (!applyWatermarkOnImport.value) {
        emit('captured', file);
        emit('close');
        return;
    }

    isCapturing.value = true;
    try {
        const bitmap = await createImageBitmap(file);
        const maxDim = 1440;
        const ratio = Math.min(maxDim / bitmap.width, maxDim / bitmap.height, 1);
        const w = Math.max(1, Math.round(bitmap.width * ratio));
        const h = Math.max(1, Math.round(bitmap.height * ratio));

        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            bitmap.close();
            emit('captured', file);
            emit('close');
            return;
        }
        ctx.drawImage(bitmap, 0, 0, w, h);
        bitmap.close();
        drawConotaWatermark(ctx, w, h);

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.88),
        );
        if (blob) {
            const stamped = new File([blob], `conota_${Date.now()}.jpg`, {
                type: 'image/jpeg',
            });
            emit('captured', stamped);
        } else {
            emit('captured', file);
        }
        emit('close');
    } finally {
        isCapturing.value = false;
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            startClock();
            startGeo();
            void startCamera();
        } else {
            stopCamera();
            stopGeo();
            stopClock();
        }
    },
);

onBeforeUnmount(() => {
    stopCamera();
    stopGeo();
    stopClock();
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-4"
        >
            <div class="fixed inset-0 bg-black/75 backdrop-blur-xs" @click="emit('close')"></div>
            <div
                class="relative z-10 flex max-h-[95vh] w-full flex-col overflow-hidden rounded-t-2xl border border-border bg-card shadow-2xl sm:max-w-2xl sm:rounded-2xl"
            >
                <!-- Header -->
                <div class="flex items-center justify-between border-b border-border/80 px-4 py-3">
                    <div>
                        <h3 class="text-sm font-bold text-foreground">
                            Kamera Real &amp; Sinkron Conota
                        </h3>
                        <p class="text-[11px] text-muted-foreground">
                            {{ siteName }} · {{ itemLabel }}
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

                <!-- Viewfinder -->
                <div class="overflow-y-auto p-4 space-y-3">
                    <div class="relative overflow-hidden rounded-xl border border-border bg-black">
                        <video
                            ref="videoEl"
                            autoplay
                            playsinline
                            muted
                            class="aspect-video w-full object-cover"
                        ></video>

                        <!-- Live Conota HUD Overlay -->
                        <div
                            v-if="cameraReady"
                            class="pointer-events-none absolute right-3 bottom-3 left-3 max-w-md rounded-lg border-l-4 border-[#fb4f00] bg-black/65 px-3 py-2 font-mono text-[10px] leading-relaxed text-white"
                        >
                            <div class="font-sans font-bold text-[#ff9d66]">
                                BLiP NUSRA · PREVENTIVE ({{ referenceCode }})
                            </div>
                            <div>Waktu : {{ nowLabel }}</div>
                            <div>
                                GPS :
                                <template v-if="gpsStatus === 'ok' && gpsLat !== null && gpsLng !== null">
                                    {{ gpsLat.toFixed(6) }}, {{ gpsLng.toFixed(6) }} (±{{ gpsAcc }}m)
                                </template>
                                <template v-else-if="gpsStatus === 'loading'">
                                    Mencari lokasi GPS...
                                </template>
                                <template v-else>
                                    GPS tidak aktif
                                </template>
                            </div>
                            <div>Site : {{ siteName }}</div>
                            <div>Item : {{ itemLabel }}</div>
                            <div>Petugas: {{ officers }}</div>
                        </div>

                        <!-- Error / HTTP Fallback Overlay -->
                        <div
                            v-if="cameraError"
                            class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-slate-950/90 p-6 text-center text-xs text-slate-200"
                        >
                            <Camera class="size-8 text-[#fb4f00]" />
                            <p class="max-w-md leading-relaxed">{{ cameraError }}</p>
                        </div>
                    </div>

                    <!-- Live Camera Controls -->
                    <div v-if="cameraReady" class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                            <MapPin
                                class="size-3.5"
                                :class="gpsStatus === 'ok' ? 'text-emerald-500' : 'text-amber-500'"
                            />
                            <span v-if="gpsStatus === 'ok'">GPS terkunci (±{{ gpsAcc }}m)</span>
                            <span v-else-if="gpsStatus === 'loading'">Mengunci GPS...</span>
                            <span v-else>GPS tidak tersedia</span>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-2 text-xs font-semibold hover:bg-muted"
                                @click="switchCamera"
                            >
                                <RefreshCw class="size-3.5" />
                                Balik Kamera
                            </button>
                            <button
                                type="button"
                                :disabled="isCapturing"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-[#fb4f00] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#e04600] disabled:opacity-50"
                                @click="captureLivePhoto"
                            >
                                <Camera class="size-4" />
                                {{ isCapturing ? 'Memproses...' : 'Ambil Foto (Watermark Conota)' }}
                            </button>
                        </div>
                    </div>

                    <!-- Sinkron Aplikasi Conota / Kamera HP & Galeri -->
                    <div class="rounded-xl border border-border/80 bg-muted/20 p-3 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-foreground">
                                Sinkron Aplikasi Conota / Kamera HP
                            </span>
                            <label class="inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-muted-foreground">
                                <input
                                    v-model="applyWatermarkOnImport"
                                    type="checkbox"
                                    class="rounded border-border"
                                />
                                <span>Tempel watermark GPS otomatis</span>
                            </label>
                        </div>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-[#fb4f00]/40 bg-[#fb4f00]/10 px-3 py-2.5 text-xs font-bold text-[#fb4f00] transition-colors hover:bg-[#fb4f00] hover:text-white"
                            >
                                <Smartphone class="size-4" />
                                <span>Buka Kamera HP / Conota</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    capture="environment"
                                    class="hidden"
                                    @change="onNativeFileSelected"
                                />
                            </label>

                            <label
                                class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-border bg-background px-3 py-2.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                            >
                                <ImageIcon class="size-4 text-sky-500" />
                                <span>Pilih Foto dari Conota / Galeri</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="onNativeFileSelected"
                                />
                            </label>
                        </div>
                        <p class="text-[11px] text-muted-foreground">
                            Tip: Saat menggunakan HP Android, pilih <strong>Buka Kamera HP / Conota</strong> lalu pilih aplikasi <strong>Conota</strong> (atau ambil foto di Conota lalu pilih dari Galeri).
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
