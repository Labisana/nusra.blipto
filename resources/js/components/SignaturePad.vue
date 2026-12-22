<script setup lang="ts">
import { PenTool, RotateCcw } from '@lucide/vue';
import { onMounted, ref, watch } from 'vue';

const props = defineProps<{
    title: string;
    subtitle?: string;
    modelValue: string | null;
    signerName: string;
    signerPlaceholder?: string;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string | null): void;
    (e: 'update:signerName', value: string): void;
}>();

const canvasRef = ref<HTMLCanvasElement | null>(null);
const isDrawing = ref(false);
const hasDrawn = ref(false);
let ctx: CanvasRenderingContext2D | null = null;
let lastX = 0;
let lastY = 0;

function initCanvas() {
    const canvas = canvasRef.value;
    if (!canvas) return;

    const dpr = Math.max(window.devicePixelRatio || 1, 2);
    const width = 420;
    const height = 160;
    canvas.width = width * dpr;
    canvas.height = height * dpr;

    ctx = canvas.getContext('2d');
    if (!ctx) return;

    ctx.scale(dpr, dpr);
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.lineWidth = 2.2;
    ctx.strokeStyle = '#0f172a';
    ctx.clearRect(0, 0, width, height);

    if (props.modelValue) {
        const img = new Image();
        img.onload = () => {
            ctx?.drawImage(img, 0, 0, width, height);
            hasDrawn.value = true;
        };
        img.src = props.modelValue;
    } else {
        hasDrawn.value = false;
    }
}

function getPoint(e: PointerEvent): { x: number; y: number } {
    const canvas = canvasRef.value!;
    const rect = canvas.getBoundingClientRect();
    const scaleX = 420 / rect.width;
    const scaleY = 160 / rect.height;
    return {
        x: (e.clientX - rect.left) * scaleX,
        y: (e.clientY - rect.top) * scaleY,
    };
}

function onPointerDown(e: PointerEvent) {
    const canvas = canvasRef.value;
    if (!canvas || !ctx) return;
    canvas.setPointerCapture(e.pointerId);
    const pt = getPoint(e);
    isDrawing.value = true;
    lastX = pt.x;
    lastY = pt.y;

    // Gambar titik awal agar tap/titik tetap terekam
    ctx.beginPath();
    ctx.arc(pt.x, pt.y, 1.1, 0, Math.PI * 2);
    ctx.fillStyle = '#0f172a';
    ctx.fill();
    hasDrawn.value = true;
}

function onPointerMove(e: PointerEvent) {
    if (!isDrawing.value || !ctx) return;
    const pt = getPoint(e);
    ctx.beginPath();
    ctx.moveTo(lastX, lastY);
    ctx.lineTo(pt.x, pt.y);
    ctx.stroke();
    lastX = pt.x;
    lastY = pt.y;
}

function onPointerUp(e: PointerEvent) {
    if (!isDrawing.value) return;
    isDrawing.value = false;
    const canvas = canvasRef.value;
    if (canvas) {
        try {
            canvas.releasePointerCapture(e.pointerId);
        } catch {
            // ignore
        }
        emit('update:modelValue', canvas.toDataURL('image/png'));
    }
}

function clearSignature() {
    const canvas = canvasRef.value;
    if (canvas && ctx) {
        ctx.clearRect(0, 0, 420, 160);
    }
    hasDrawn.value = false;
    emit('update:modelValue', null);
}

watch(
    () => props.modelValue,
    (val) => {
        if (!val && hasDrawn.value) {
            const canvas = canvasRef.value;
            if (canvas && ctx) {
                ctx.clearRect(0, 0, 420, 160);
            }
            hasDrawn.value = false;
        }
    },
);

onMounted(() => {
    initCanvas();
});
</script>

<template>
    <div class="rounded-xl border border-border bg-background p-3 space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <div>
                <div class="flex items-center gap-1.5 text-xs font-bold text-foreground">
                    <PenTool class="size-3.5 text-[#fb4f00]" />
                    <span>{{ title }}</span>
                    <span
                        v-if="hasDrawn"
                        class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[9px] font-bold text-emerald-700 dark:text-emerald-300"
                    >
                        Sudah TTD
                    </span>
                </div>
                <p v-if="subtitle" class="text-[10px] text-muted-foreground">{{ subtitle }}</p>
            </div>
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-border px-2 py-1 text-[10px] font-semibold text-muted-foreground hover:bg-muted hover:text-foreground"
                @click="clearSignature"
            >
                <RotateCcw class="size-3" />
                Ulangi
            </button>
        </div>

        <div class="relative overflow-hidden rounded-lg border-2 border-dashed border-slate-300 bg-white">
            <canvas
                ref="canvasRef"
                class="h-36 w-full touch-none cursor-crosshair block"
                @pointerdown.prevent="onPointerDown"
                @pointermove.prevent="onPointerMove"
                @pointerup.prevent="onPointerUp"
                @pointercancel.prevent="onPointerUp"
            ></canvas>
            <div
                v-if="!hasDrawn"
                class="pointer-events-none absolute inset-0 flex items-center justify-center text-[11px] italic text-slate-400"
            >
                Bubuhkan tanda tangan di area ini (sentuh / mouse)
            </div>
            <div class="pointer-events-none absolute inset-x-6 bottom-3 border-b border-slate-300"></div>
        </div>

        <div>
            <label class="text-[10px] font-semibold text-muted-foreground">Nama Penandatangan</label>
            <input
                :value="signerName"
                type="text"
                :placeholder="signerPlaceholder || 'Nama lengkap penandatangan'"
                class="mt-0.5 w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs font-semibold focus:border-[#fb4f00] focus:outline-none"
                @input="emit('update:signerName', ($event.target as HTMLInputElement).value)"
            />
        </div>
    </div>
</template>
