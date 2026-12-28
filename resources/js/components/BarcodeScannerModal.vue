<script setup lang="ts">
import {
    Camera,
    Check,
    Flashlight,
    Image as ImageIcon,
    RefreshCw,
    ScanBarcode,
    Smartphone,
    Volume2,
    VolumeX,
    X,
} from '@lucide/vue';
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';
import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader';
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

let zxingPrepared = false;
function ensureZXingPrepared() {
    if (zxingPrepared) return;
    zxingPrepared = true;
    prepareZXingModule({
        overrides: {
            locateFile: (path: string) =>
                path.endsWith('.wasm') ? '/wasm/zxing_reader.wasm' : path,
        },
    });
}

const props = withDefaults(
    defineProps<{
        modelValue: boolean;
        title?: string;
        description?: string;
        continuous?: boolean;
    }>(),
    {
        title: 'Scan Barcode / QR Code',
        description: 'Arahkan kamera ke barcode atau serial number pada perangkat / kardus',
        continuous: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: boolean): void;
    (e: 'scan', code: string): void;
}>();

const readerId = 'html5-barcode-scanner-' + Math.random().toString(36).substring(2, 9);
let scannerInstance: Html5Qrcode | null = null;

const isStarting = ref(false);
const isScanning = ref(false);
const isDecodingFile = ref(false);
const liveCameraUnsupported = ref(false);
const errorMessage = ref<string | null>(null);
const fileDecodeError = ref<string | null>(null);
const detectedCandidates = ref<Array<{ text: string; format: string }>>([]);
const manualCode = ref('');
const soundEnabled = ref(true);
const torchEnabled = ref(false);
const hasTorch = ref(false);
const lastScanned = ref<string | null>(null);
const scanCount = ref(0);
const continuousMode = ref(props.continuous);

const SUPPORTED_FORMATS = [
    Html5QrcodeSupportedFormats.QR_CODE,
    Html5QrcodeSupportedFormats.CODE_128,
    Html5QrcodeSupportedFormats.CODE_39,
    Html5QrcodeSupportedFormats.EAN_13,
    Html5QrcodeSupportedFormats.EAN_8,
    Html5QrcodeSupportedFormats.UPC_A,
    Html5QrcodeSupportedFormats.UPC_E,
    Html5QrcodeSupportedFormats.ITF,
    Html5QrcodeSupportedFormats.DATA_MATRIX,
    Html5QrcodeSupportedFormats.CODABAR,
];

function ensureScannerInstance(): Html5Qrcode {
    if (!scannerInstance) {
        scannerInstance = new Html5Qrcode(readerId, {
            formatsToSupport: SUPPORTED_FORMATS,
            verbose: false,
        });
    }
    return scannerInstance;
}

function pickCandidate(code: string) {
    detectedCandidates.value = [];
    handleScanSuccess(code);
}

async function decodeWithZxing(file: File): Promise<Array<{ text: string; format: string }>> {
    ensureZXingPrepared();
    const opts = {
        tryHarder: true,
        tryRotate: true,
        tryInvert: true,
        tryDownscale: true,
        maxNumberOfSymbols: 6,
    };

    // Pass 1: Full original photo (paling akurat untuk foto HD dari kamera HP)
    const fullRes = await readBarcodes(file, opts);
    const seen = new Set<string>();
    const collectUnique = (list: typeof fullRes) => {
        const out: Array<{ text: string; format: string }> = [];
        for (const r of list) {
            const text = (r.text || '').trim();
            if (!text || seen.has(text)) continue;
            seen.add(text);
            out.push({ text, format: r.format || 'Barcode' });
        }
        return out;
    };

    const pass1 = collectUnique(fullRes);
    if (pass1.length > 0) return pass1;

    // Pass 2: Center crop 70% + contrast boost untuk barcode kecil di tengah foto
    try {
        const bitmap = await createImageBitmap(file);
        const cw = Math.round(bitmap.width * 0.7);
        const ch = Math.round(bitmap.height * 0.7);
        const sx = Math.round((bitmap.width - cw) / 2);
        const sy = Math.round((bitmap.height - ch) / 2);

        const canvas = document.createElement('canvas');
        const scale = Math.min(1800 / Math.max(cw, ch), 1);
        canvas.width = Math.max(1, Math.round(cw * scale));
        canvas.height = Math.max(1, Math.round(ch * scale));
        const ctx = canvas.getContext('2d');
        if (ctx) {
            ctx.filter = 'contrast(1.35) grayscale(1)';
            ctx.drawImage(bitmap, sx, sy, cw, ch, 0, 0, canvas.width, canvas.height);
            const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const pass2Res = await readBarcodes(imgData, opts);
            bitmap.close();
            return collectUnique(pass2Res);
        }
        bitmap.close();
    } catch {
        // Abaikan jika canvas gagal
    }

    return [];
}

async function onBarcodePhotoPicked(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    fileDecodeError.value = null;
    detectedCandidates.value = [];
    isDecodingFile.value = true;
    try {
        // 1. Primary: ZXing-C++ WebAssembly (sangat akurat untuk barcode 1D Code128 router/ONT dengan bayangan)
        try {
            const hits = await decodeWithZxing(file);
            if (hits.length === 1) {
                handleScanSuccess(hits[0].text);
                return;
            }
            if (hits.length > 1) {
                detectedCandidates.value = hits;
                playBeep();
                triggerHaptic();
                return;
            }
        } catch (err) {
            console.warn('ZXing WASM decode failed, trying fallbacks:', err);
        }

        // 2. Fallback: native BarcodeDetector API
        const NativeDetector = (window as any).BarcodeDetector;
        if (NativeDetector) {
            try {
                const detector = new NativeDetector({
                    formats: [
                        'code_128',
                        'code_39',
                        'ean_13',
                        'ean_8',
                        'upc_a',
                        'upc_e',
                        'itf',
                        'codabar',
                        'qr_code',
                        'data_matrix',
                    ],
                });
                const bitmap = await createImageBitmap(file);
                const results = await detector.detect(bitmap);
                bitmap.close();
                const firstVal = results?.[0]?.rawValue?.trim();
                if (firstVal) {
                    handleScanSuccess(firstVal);
                    return;
                }
            } catch {
                // Lanjut ke Html5Qrcode fallback
            }
        }

        // 3. Fallback: Html5Qrcode.scanFile
        const inst = ensureScannerInstance();
        if (inst.isScanning) {
            await inst.stop();
            isScanning.value = false;
        }
        const decoded = await inst.scanFile(file, false);
        if (decoded && decoded.trim()) {
            handleScanSuccess(decoded.trim());
        } else {
            fileDecodeError.value = 'Barcode tidak terbaca dari foto. Pastikan foto fokus, terang, dan barcode terlihat jelas.';
        }
    } catch {
        fileDecodeError.value = 'Barcode tidak terdeteksi di foto tersebut. Coba foto lebih dekat & fokus, atau ketik manual di bawah.';
    } finally {
        isDecodingFile.value = false;
    }
}

// Audio Beep menggunakan Web Audio API (offline & instant)
function playBeep() {
    if (!soundEnabled.value) return;
    try {
        const AudioContextClass = window.AudioContext || (window as any).webkitAudioContext;
        if (!AudioContextClass) return;
        const ctx = new AudioContextClass();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.type = 'sine';
        osc.frequency.setValueAtTime(880, ctx.currentTime); // 880Hz A5
        gain.gain.setValueAtTime(0.15, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.12);

        osc.connect(gain);
        gain.connect(ctx.destination);

        osc.start();
        osc.stop(ctx.currentTime + 0.12);
    } catch {
        // Abaikan jika audio tidak diizinkan oleh browser
    }
}

function triggerHaptic() {
    if (typeof navigator !== 'undefined' && 'vibrate' in navigator) {
        try {
            navigator.vibrate([60, 40, 60]);
        } catch {
            // Silently ignore
        }
    }
}

// Debounce deteksi untuk mencegah scan berulang kode yang sama dalam 1.8 detik
let lastCode = '';
let lastTime = 0;

function handleScanSuccess(decodedText: string) {
    const clean = decodedText.trim();
    if (!clean) return;

    const now = Date.now();
    if (clean === lastCode && now - lastTime < 1800) {
        return;
    }

    lastCode = clean;
    lastTime = now;
    lastScanned.value = clean;
    scanCount.value++;

    playBeep();
    triggerHaptic();

    emit('scan', clean);

    if (!continuousMode.value) {
        close();
    }
}

async function startScanner() {
    errorMessage.value = null;
    fileDecodeError.value = null;
    liveCameraUnsupported.value = false;
    isStarting.value = true;

    await nextTick();

    try {
        if (!navigator?.mediaDevices?.getUserMedia) {
            liveCameraUnsupported.value = true;
            isStarting.value = false;
            return;
        }

        if (scannerInstance) {
            try {
                if (scannerInstance.isScanning) {
                    await scannerInstance.stop();
                }
                scannerInstance.clear();
            } catch {
                // Ignore cleanup error
            }
            scannerInstance = null;
        }

        scannerInstance = new Html5Qrcode(readerId, {
            formatsToSupport: SUPPORTED_FORMATS,
            verbose: false,
        });

        const config = {
            fps: 15,
            qrbox: (viewfinderWidth: number, viewfinderHeight: number) => {
                const minEdge = Math.min(viewfinderWidth, viewfinderHeight);
                const w = Math.min(Math.max(Math.floor(minEdge * 0.85), 260), viewfinderWidth - 20);
                const h = Math.min(Math.max(Math.floor(w * 0.65), 180), viewfinderHeight - 20);
                return { width: w, height: h };
            },
            aspectRatio: 1.0,
        };

        await scannerInstance.start(
            { facingMode: 'environment' },
            config,
            (decodedText) => handleScanSuccess(decodedText),
            () => {},
        );

        isScanning.value = true;

        // Cek torch / senter
        try {
            const capabilities = scannerInstance.getRunningTrackCapabilities();
            hasTorch.value = Boolean((capabilities as any)?.torch);
        } catch {
            hasTorch.value = false;
        }
    } catch (err: any) {
        console.error('Failed to start barcode scanner:', err);
        const name = err?.name ?? '';
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
            errorMessage.value =
                'Izin akses kamera ditolak. Silakan izinkan akses kamera di pengaturan browser HP Anda.';
        } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            errorMessage.value = 'Kamera tidak ditemukan pada perangkat ini.';
        } else {
            errorMessage.value =
                err?.message ||
                'Gagal memulai kamera. Pastikan kamera tidak digunakan aplikasi lain dan koneksi aman (HTTPS).';
        }
    } finally {
        isStarting.value = false;
    }
}

async function stopScanner() {
    if (scannerInstance) {
        try {
            if (scannerInstance.isScanning) {
                await scannerInstance.stop();
            }
            scannerInstance.clear();
        } catch (e) {
            console.warn('Error stopping scanner:', e);
        }
    }
    isScanning.value = false;
    torchEnabled.value = false;
}

async function toggleTorch() {
    if (!scannerInstance || !isScanning.value) return;
    try {
        torchEnabled.value = !torchEnabled.value;
        await scannerInstance.applyVideoConstraints({
            advanced: [{ torch: torchEnabled.value } as any],
        });
    } catch (e) {
        console.warn('Torch toggle failed:', e);
        torchEnabled.value = false;
    }
}

function submitManual() {
    const val = manualCode.value.trim();
    if (!val) return;
    manualCode.value = '';
    handleScanSuccess(val);
}

function close() {
    stopScanner();
    emit('update:modelValue', false);
}

watch(
    () => props.modelValue,
    async (isOpen) => {
        if (isOpen) {
            lastScanned.value = null;
            scanCount.value = 0;
            lastCode = '';
            await nextTick();
            startScanner();
        } else {
            stopScanner();
        }
    },
    { immediate: true },
);

onMounted(() => {
    if (props.modelValue) {
        startScanner();
    }
});

onBeforeUnmount(() => {
    stopScanner();
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="modelValue"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-black/85 p-2 backdrop-blur-xs sm:p-4"
        >
            <div
                class="relative flex max-h-[96vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-border/80 bg-card shadow-2xl transition-all"
            >
                <!-- Header -->
                <div class="flex items-center justify-between border-b border-border/70 bg-card px-4 py-3">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 items-center justify-center rounded-xl bg-[#fb4f00]/10 text-[#fb4f00]">
                            <ScanBarcode class="size-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-foreground">{{ title }}</h3>
                            <p class="text-[11px] text-muted-foreground">{{ description }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="close"
                        aria-label="Tutup"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <!-- Camera Viewport / Native Phone Camera Mode -->
                <div
                    class="relative flex flex-col items-center justify-center bg-black p-2"
                    :class="liveCameraUnsupported ? 'min-h-[210px]' : 'min-h-[300px]'"
                >
                    <!-- Viewfinder element -->
                    <div
                        :id="readerId"
                        class="w-full max-w-[420px] overflow-hidden rounded-xl"
                        :class="liveCameraUnsupported ? 'hidden' : ''"
                    ></div>

                    <!-- Mode Kamera HP (HTTP / Tanpa Live Stream) -->
                    <div
                        v-if="liveCameraUnsupported"
                        class="flex w-full flex-col items-center justify-center gap-3 p-4 text-center text-white"
                    >
                        <div class="flex size-12 items-center justify-center rounded-2xl bg-[#fb4f00]/20 text-[#fb4f00]">
                            <ScanBarcode class="size-6" />
                        </div>
                        <div class="space-y-1">
                            <p class="text-xs font-bold text-white">Scan Barcode via Kamera HP</p>
                            <p class="max-w-xs text-[11px] text-slate-300">
                                Foto barcode / QR Code pada perangkat atau dus menggunakan kamera HP, sistem akan membaca SN secara otomatis.
                            </p>
                        </div>
                        <div class="flex w-full max-w-xs flex-col gap-2 sm:flex-row">
                            <label
                                class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#fb4f00] px-3.5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#e04600]"
                                :class="isDecodingFile ? 'pointer-events-none opacity-60' : ''"
                            >
                                <Smartphone class="size-4" />
                                <span>{{ isDecodingFile ? 'Membaca Barcode...' : 'Buka Kamera HP' }}</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    capture="environment"
                                    class="hidden"
                                    @change="onBarcodePhotoPicked"
                                />
                            </label>
                            <label
                                class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-white/25 bg-white/10 px-3 py-2.5 text-xs font-semibold text-white hover:bg-white/20"
                                :class="isDecodingFile ? 'pointer-events-none opacity-60' : ''"
                            >
                                <ImageIcon class="size-4" />
                                <span>Galeri</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="onBarcodePhotoPicked"
                                />
                            </label>
                        </div>
                        <p v-if="fileDecodeError" class="max-w-xs text-[11px] font-medium text-amber-300">
                            {{ fileDecodeError }}
                        </p>

                        <!-- Jika terdeteksi lebih dari 1 barcode pada stiker (mis. SN + MAC), pilih yang diinginkan -->
                        <div
                            v-if="detectedCandidates.length > 0"
                            class="w-full max-w-sm rounded-xl border border-emerald-500/40 bg-emerald-950/70 p-3 text-left space-y-2"
                        >
                            <p class="text-[11px] font-bold text-emerald-300">
                                Terdeteksi {{ detectedCandidates.length }} barcode — ketuk untuk memilih:
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="cand in detectedCandidates"
                                    :key="cand.text"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-2.5 py-1.5 font-mono text-xs font-bold text-white hover:bg-emerald-500"
                                    @click="pickCandidate(cand.text)"
                                >
                                    <span>{{ cand.text }}</span>
                                    <span class="rounded bg-black/25 px-1 py-0.2 font-sans text-[9px]">
                                        {{ cand.format }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Loading Indicator -->
                    <div
                        v-if="isStarting"
                        class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-black/80 text-white p-4"
                    >
                        <RefreshCw class="size-6 animate-spin text-[#fb4f00]" />
                        <span class="text-xs font-semibold">Mengaktifkan kamera HP...</span>
                    </div>

                    <!-- Error Alert -->
                    <div
                        v-if="errorMessage"
                        class="absolute inset-4 flex flex-col items-center justify-center rounded-xl bg-destructive/15 border border-destructive/30 p-5 text-center text-white"
                    >
                        <p class="text-xs font-bold text-rose-300">{{ errorMessage }}</p>
                        <p class="mt-2 text-[11px] text-rose-200/80">
                            Gunakan input manual di bawah ini untuk memasukkan serial number atau SKU secara langsung.
                        </p>
                        <button
                            type="button"
                            class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-white/20 px-3 py-1.5 text-xs font-semibold hover:bg-white/30"
                            @click="startScanner"
                        >
                            <RefreshCw class="size-3.5" />
                            <span>Coba Lagi</span>
                        </button>
                    </div>

                    <!-- Visual Laser / Targeting Overlay when Scanning -->
                    <div
                        v-if="isScanning && !errorMessage"
                        class="pointer-events-none absolute inset-0 flex items-center justify-center"
                    >
                        <div class="relative size-60 rounded-xl border-2 border-[#fb4f00]/70 shadow-lg shadow-[#fb4f00]/20">
                            <!-- Corner accents -->
                            <div class="absolute -top-1 -left-1 size-4 border-t-4 border-l-4 border-[#fb4f00]"></div>
                            <div class="absolute -top-1 -right-1 size-4 border-t-4 border-r-4 border-[#fb4f00]"></div>
                            <div class="absolute -bottom-1 -left-1 size-4 border-b-4 border-l-4 border-[#fb4f00]"></div>
                            <div class="absolute -bottom-1 -right-1 size-4 border-b-4 border-r-4 border-[#fb4f00]"></div>
                            <!-- Laser scan line animation -->
                            <div class="absolute inset-x-2 top-1/2 h-0.5 bg-gradient-to-r from-transparent via-[#fb4f00] to-transparent animate-pulse"></div>
                        </div>
                    </div>

                    <!-- Controls bar (Torch & Sound) -->
                    <div class="absolute top-3 right-3 flex items-center gap-1.5 z-10">
                        <button
                            v-if="hasTorch"
                            type="button"
                            class="rounded-lg p-2 text-white bg-black/60 backdrop-blur-xs transition-colors hover:bg-black/80"
                            :class="torchEnabled ? 'text-amber-400 bg-amber-500/20' : ''"
                            :title="torchEnabled ? 'Matikan Senter' : 'Nyalakan Senter'"
                            @click="toggleTorch"
                        >
                            <Flashlight class="size-4" />
                        </button>
                        <button
                            type="button"
                            class="rounded-lg p-2 text-white bg-black/60 backdrop-blur-xs transition-colors hover:bg-black/80"
                            :title="soundEnabled ? 'Matikan Bunyi Beep' : 'Nyalakan Bunyi Beep'"
                            @click="soundEnabled = !soundEnabled"
                        >
                            <component :is="soundEnabled ? Volume2 : VolumeX" class="size-4" />
                        </button>
                    </div>

                    <!-- Recent Scanned Toast Chip -->
                    <div
                        v-if="lastScanned"
                        class="absolute bottom-3 inset-x-4 flex items-center justify-between rounded-xl bg-emerald-600/95 text-white px-3.5 py-2 text-xs font-bold shadow-lg backdrop-blur-xs animate-in fade-in duration-200"
                    >
                        <div class="flex items-center gap-2 truncate">
                            <Check class="size-4 shrink-0 text-emerald-200" />
                            <span class="truncate">Terscan: <span class="font-mono underline">{{ lastScanned }}</span></span>
                        </div>
                        <span class="rounded-full bg-white/20 px-2 py-0.5 text-[10px]">#{{ scanCount }}</span>
                    </div>
                </div>

                <!-- Footer with Mode Toggle & Manual Input -->
                <div class="flex flex-col gap-3 border-t border-border/70 bg-card p-3.5">
                    <!-- Mode switch: Scan Beruntun -->
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <label class="flex items-center gap-2 cursor-pointer select-none">
                            <input
                                v-model="continuousMode"
                                type="checkbox"
                                class="rounded border-border text-[#fb4f00] focus:ring-[#fb4f00]"
                            />
                            <span class="font-medium text-foreground">Mode Scan Beruntun (tanpa tutup)</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <label
                                v-if="!liveCameraUnsupported"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border bg-background px-2 py-1 text-[11px] font-semibold text-foreground hover:bg-muted"
                            >
                                <Smartphone class="size-3 text-[#fb4f00]" />
                                <span>{{ isDecodingFile ? 'Membaca...' : 'Foto Barcode' }}</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    capture="environment"
                                    class="hidden"
                                    @change="onBarcodePhotoPicked"
                                />
                            </label>
                            <span class="text-[11px] text-muted-foreground">{{ scanCount }} berhasil</span>
                        </div>
                    </div>
                    <p v-if="!liveCameraUnsupported && fileDecodeError" class="text-[11px] font-medium text-amber-600 dark:text-amber-400">
                        {{ fileDecodeError }}
                    </p>

                    <!-- Manual Input Row (if barcode is dirty / damaged) -->
                    <form class="flex items-center gap-2" @submit.prevent="submitManual">
                        <input
                            v-model="manualCode"
                            type="text"
                            placeholder="Atau ketik manual SN / SKU..."
                            class="h-9 flex-1 rounded-xl border border-border bg-background px-3 text-xs font-mono text-foreground placeholder:font-sans focus:border-[#fb4f00] focus:outline-none"
                        />
                        <button
                            type="submit"
                            :disabled="!manualCode.trim()"
                            class="inline-flex h-9 items-center justify-center rounded-xl bg-[#fb4f00] px-3.5 text-xs font-bold text-white hover:brightness-105 disabled:opacity-40"
                        >
                            Input
                        </button>
                    </form>

                    <div class="flex items-center justify-between pt-1">
                        <span class="text-[11px] text-muted-foreground">Mendukung Barcode 1D (Code 128, EAN) & 2D (QR Code).</span>
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1 text-xs font-semibold text-muted-foreground hover:bg-muted hover:text-foreground"
                            @click="close"
                        >
                            Selesai
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
