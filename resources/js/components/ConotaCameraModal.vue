<script setup lang="ts">
import {
    Camera,
    Compass,
    Image as ImageIcon,
    MapPin,
    RefreshCw,
    Smartphone,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    drawBlipGeoWatermark,
    extractExifGeoFromFile,
    formatGeoTimestamp,
    headingToCardinalId,
    latLngToUtm,
    loadOrangeBlipLogo,
    reverseGeocodeAddress,
} from '@/lib/blipGeoWatermark';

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
const isCapturing = ref(false);
const applyWatermarkOnImport = ref(true);

const gpsLat = ref<number | null>(null);
const gpsLng = ref<number | null>(null);
const gpsAcc = ref<number | null>(null);
const gpsAlt = ref<number | null>(null);
const gpsStatus = ref<'loading' | 'ok' | 'error'>('loading');
const resolvedAddress = ref<string>('');
const compassHeading = ref<number | null>(null);
const nowLabel = ref('');

let mediaStream: MediaStream | null = null;
let geoWatchId: number | null = null;
let clockTimer: number | null = null;
let lastGeocodedKey = '';

const utmDisplay = computed(() => {
    if (gpsLat.value === null || gpsLng.value === null) return null;
    const utm = latLngToUtm(gpsLat.value, gpsLng.value);
    const acc = gpsAcc.value !== null ? ` (±${gpsAcc.value}m)` : '';
    return `${utm}${acc}`;
});

const effectiveAddress = computed(() => {
    if (resolvedAddress.value.trim()) return resolvedAddress.value.trim();
    if (props.siteAddress && props.siteAddress.trim() !== '-') return props.siteAddress.trim();
    return '';
});

const cardinalLabel = computed(() => headingToCardinalId(compassHeading.value));

function startClock() {
    nowLabel.value = formatGeoTimestamp();
    stopClock();
    clockTimer = window.setInterval(() => {
        nowLabel.value = formatGeoTimestamp();
    }, 1000);
}

function stopClock() {
    if (clockTimer !== null) {
        window.clearInterval(clockTimer);
        clockTimer = null;
    }
}

async function lookupAddress(lat: number, lng: number) {
    const key = `${lat.toFixed(4)},${lng.toFixed(4)}`;
    if (key === lastGeocodedKey) return;
    lastGeocodedKey = key;
    const addr = await reverseGeocodeAddress(lat, lng);
    if (addr) {
        resolvedAddress.value = addr;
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
            gpsAlt.value =
                typeof pos.coords.altitude === 'number' && Number.isFinite(pos.coords.altitude)
                    ? Math.round(pos.coords.altitude)
                    : null;
            gpsStatus.value = 'ok';
            void lookupAddress(pos.coords.latitude, pos.coords.longitude);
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

function handleDeviceOrientation(e: DeviceOrientationEvent) {
    const webkitHeading = (e as unknown as { webkitCompassHeading?: number }).webkitCompassHeading;
    if (typeof webkitHeading === 'number' && Number.isFinite(webkitHeading)) {
        compassHeading.value = webkitHeading;
    } else if (typeof e.alpha === 'number' && Number.isFinite(e.alpha)) {
        compassHeading.value = (360 - e.alpha) % 360;
    }
}

function startCompass() {
    if (typeof window !== 'undefined' && 'DeviceOrientationEvent' in window) {
        window.addEventListener('deviceorientation', handleDeviceOrientation, true);
    }
}

function stopCompass() {
    if (typeof window !== 'undefined') {
        window.removeEventListener('deviceorientation', handleDeviceOrientation, true);
    }
}

async function startCamera() {
    stopCamera();
    cameraReady.value = false;

    // Jika diakses lewat HTTP (tanpa getUserMedia), langsung tampilkan mode Kamera HP tanpa pesan error
    if (!navigator?.mediaDevices?.getUserMedia) {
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
        // Fallback halus ke mode Kamera HP tanpa kotak error
        cameraReady.value = false;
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
        await drawBlipGeoWatermark(ctx, w, h, {
            siteName: props.siteName,
            timestamp: formatGeoTimestamp(),
            lat: gpsLat.value,
            lng: gpsLng.value,
            accuracy: gpsAcc.value,
            altitude: gpsAlt.value,
            address: effectiveAddress.value,
            heading: compassHeading.value,
        });

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.9),
        );
        if (!blob) return;

        const safeLabel = props.itemLabel.replace(/[^a-zA-Z0-9_-]+/g, '_').slice(0, 32);
        const file = new File([blob], `blip_geo_${safeLabel}_${Date.now()}.jpg`, {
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
        // Baca koordinat GPS, ketinggian & arah kompas langsung dari EXIF foto kamera HP
        const exif = await extractExifGeoFromFile(file);
        const finalLat = exif.lat ?? gpsLat.value;
        const finalLng = exif.lng ?? gpsLng.value;
        const finalAlt = exif.altitude ?? gpsAlt.value;
        const finalHeading = exif.heading ?? compassHeading.value;

        let finalAddress = effectiveAddress.value;
        if (finalLat !== null && finalLng !== null && !resolvedAddress.value.trim()) {
            const addr = await reverseGeocodeAddress(finalLat, finalLng);
            if (addr) {
                finalAddress = addr;
            }
        }

        const bitmap = await createImageBitmap(file);
        const maxDim = 1600;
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

        await drawBlipGeoWatermark(ctx, w, h, {
            siteName: props.siteName,
            timestamp: formatGeoTimestamp(),
            lat: finalLat,
            lng: finalLng,
            accuracy: exif.lat !== null ? null : gpsAcc.value,
            altitude: finalAlt,
            address: finalAddress,
            heading: finalHeading,
        });

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.9),
        );
        if (blob) {
            const safeLabel = props.itemLabel.replace(/[^a-zA-Z0-9_-]+/g, '_').slice(0, 32);
            const stamped = new File([blob], `blip_geo_${safeLabel}_${Date.now()}.jpg`, {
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
            resolvedAddress.value = '';
            lastGeocodedKey = '';
            void loadOrangeBlipLogo();
            startClock();
            startGeo();
            startCompass();
            void startCamera();
        } else {
            stopCamera();
            stopGeo();
            stopCompass();
            stopClock();
        }
    },
);

onBeforeUnmount(() => {
    stopCamera();
    stopGeo();
    stopCompass();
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
                            Kamera Geo Otomatis BLiP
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

                <div class="overflow-y-auto p-4 space-y-3">
                    <!-- Viewfinder Live (hanya tampil jika browser mendukung kamera live HTTPS) -->
                    <div
                        v-show="cameraReady"
                        class="relative overflow-hidden rounded-xl border border-border bg-black"
                    >
                        <video
                            ref="videoEl"
                            autoplay
                            playsinline
                            muted
                            class="aspect-video w-full object-cover"
                        ></video>

                        <!-- Live BLiP Geo HUD Overlay -->
                        <div
                            class="pointer-events-none absolute inset-x-0 bottom-0 flex items-end justify-between gap-3 bg-gradient-to-t from-black/45 via-black/15 to-transparent p-3"
                        >
                            <div class="min-w-0 max-w-[82%] space-y-0.5">
                                <img
                                    src="/images/blip-logo.png"
                                    alt="BLiP"
                                    class="mb-1 h-10 w-auto object-contain drop-shadow"
                                    style="filter: brightness(0) saturate(100%) invert(38%) sepia(97%) saturate(3825%) hue-rotate(9deg) brightness(100%) contrast(106%);"
                                />
                                <div
                                    class="text-[11px] font-bold leading-snug text-[#ff6a13]"
                                    style="text-shadow: 0 1px 2px rgba(0, 0, 0, 0.85);"
                                >
                                    <div class="truncate">{{ siteName }}</div>
                                    <div>{{ nowLabel }}</div>
                                    <div v-if="gpsStatus === 'ok' && utmDisplay">
                                        {{ utmDisplay }}
                                    </div>
                                    <div v-if="gpsAlt !== null">Ketinggian: {{ gpsAlt }}m</div>
                                    <div v-if="effectiveAddress" class="line-clamp-2">
                                        {{ effectiveAddress }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex shrink-0 flex-col items-center">
                                <svg
                                    viewBox="0 0 36 44"
                                    class="h-10 w-8 drop-shadow"
                                    :style="{ transform: `rotate(${compassHeading ?? 0}deg)` }"
                                >
                                    <polygon points="18,2 4,38 18,30" fill="#ffffff" stroke="#fb4f00" stroke-width="2" />
                                    <polygon points="18,2 32,38 18,30" fill="#fb4f00" stroke="#fb4f00" stroke-width="2" />
                                </svg>
                                <span
                                    class="text-xs font-extrabold text-[#ff6a13]"
                                    style="text-shadow: 0 1px 2px rgba(0, 0, 0, 0.85);"
                                >
                                    {{ cardinalLabel }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Live Camera Controls -->
                    <div v-if="cameraReady" class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                            <span class="inline-flex items-center gap-1">
                                <MapPin
                                    class="size-3.5"
                                    :class="gpsStatus === 'ok' ? 'text-emerald-500' : 'text-amber-500'"
                                />
                                <span v-if="gpsStatus === 'ok'">GPS terkunci (±{{ gpsAcc }}m)</span>
                                <span v-else-if="gpsStatus === 'loading'">Mengunci GPS...</span>
                                <span v-else>GPS dari kamera HP</span>
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <Compass class="size-3.5 text-[#fb4f00]" />
                                Arah: {{ cardinalLabel }}
                            </span>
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
                                {{ isCapturing ? 'Memproses...' : 'Ambil Foto Geo BLiP' }}
                            </button>
                        </div>
                    </div>

                    <!-- Preview Watermark Otomatis untuk Mode Kamera HP (tanpa pesan error) -->
                    <div
                        v-if="!cameraReady"
                        class="relative overflow-hidden rounded-xl border border-[#fb4f00]/25 bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 p-4"
                    >
                        <div class="mb-2 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                            Preview Watermark Geo BLiP (Otomatis Ditempel ke Foto Kamera HP)
                        </div>
                        <div class="flex items-end justify-between gap-3">
                            <div class="min-w-0 space-y-0.5">
                                <img
                                    src="/images/blip-logo.png"
                                    alt="BLiP"
                                    class="mb-1.5 h-11 w-auto object-contain"
                                    style="filter: brightness(0) saturate(100%) invert(38%) sepia(97%) saturate(3825%) hue-rotate(9deg) brightness(100%) contrast(106%);"
                                />
                                <div class="text-xs font-bold leading-snug text-[#ff6a13]">
                                    <div class="truncate">{{ siteName }}</div>
                                    <div>{{ nowLabel }}</div>
                                    <div v-if="utmDisplay">{{ utmDisplay }}</div>
                                    <div v-else class="text-[11px] font-medium text-orange-300/80">
                                        Koordinat UTM &amp; ketinggian otomatis dibaca dari GPS kamera HP
                                    </div>
                                    <div v-if="effectiveAddress" class="line-clamp-2 text-[11px]">
                                        {{ effectiveAddress }}
                                    </div>
                                </div>
                            </div>
                            <div class="flex shrink-0 flex-col items-center">
                                <svg
                                    viewBox="0 0 36 44"
                                    class="h-10 w-8"
                                    :style="{ transform: `rotate(${compassHeading ?? 0}deg)` }"
                                >
                                    <polygon points="18,2 4,38 18,30" fill="#ffffff" stroke="#fb4f00" stroke-width="2" />
                                    <polygon points="18,2 32,38 18,30" fill="#fb4f00" stroke="#fb4f00" stroke-width="2" />
                                </svg>
                                <span class="text-xs font-extrabold text-[#ff6a13]">
                                    {{ cardinalLabel }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Kamera HP & Galeri -->
                    <div class="rounded-xl border border-border/80 bg-muted/20 p-3 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-foreground">
                                Ambil Foto Dokumentasi
                            </span>
                            <label class="inline-flex cursor-pointer items-center gap-1.5 text-[11px] font-medium text-foreground">
                                <input
                                    v-model="applyWatermarkOnImport"
                                    type="checkbox"
                                    class="rounded border-border accent-[#fb4f00]"
                                />
                                <span>Tempel watermark logo BLiP &amp; Geo otomatis</span>
                            </label>
                        </div>

                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#fb4f00] px-4 py-3 text-xs font-bold text-white shadow-sm transition-colors hover:bg-[#e04600]"
                                :class="isCapturing ? 'pointer-events-none opacity-60' : ''"
                            >
                                <Smartphone class="size-4" />
                                <span>{{ isCapturing ? 'Menempel Watermark...' : 'Buka Kamera HP' }}</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    capture="environment"
                                    class="hidden"
                                    @change="onNativeFileSelected"
                                />
                            </label>

                            <label
                                class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-border bg-background px-4 py-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                                :class="isCapturing ? 'pointer-events-none opacity-60' : ''"
                            >
                                <ImageIcon class="size-4 text-sky-500" />
                                <span>Pilih dari Galeri</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="onNativeFileSelected"
                                />
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
