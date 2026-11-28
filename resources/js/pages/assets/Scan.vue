<script setup>
// In-app QR scanner (BarcodeDetector where the browser has it). Any phone camera app also opens the label's link directly.
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { ScanLine } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';

const video = ref(null);
const supported = typeof window !== 'undefined' && 'BarcodeDetector' in window;
const error = ref('');
const tag = ref('');
let stream;
let timer;

function open(value) {
    const m = String(value).match(/AST-\d+/i);
    if (m) router.visit(`/assets/tag/${m[0].toUpperCase()}`);
    else error.value = 'هذا الرمز ليس ملصق أصل.';
}

onMounted(async () => {
    if (!supported) return;
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        video.value.srcObject = stream;
        await video.value.play();
        const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        timer = setInterval(async () => {
            const codes = await detector.detect(video.value).catch(() => []);
            if (codes.length) { clearInterval(timer); open(codes[0].rawValue); }
        }, 400);
    } catch {
        error.value = 'تعذّر فتح الكاميرا. اسمح للمتصفح باستخدامها أو أدخل الرمز يدوياً.';
    }
});
onBeforeUnmount(() => { clearInterval(timer); stream?.getTracks().forEach((t) => t.stop()); });
</script>

<template>
    <AppLayout title="مسح QR">
        <PageHeader title="مسح ملصق أصل" subtitle="وجّه الكاميرا إلى ملصق الـ QR لفتح صفحة الأصل وتسليمه أو استلامه." />
        <div class="mx-auto max-w-md space-y-4">
            <div v-if="supported" class="card overflow-hidden"><video ref="video" class="aspect-square w-full bg-black object-cover" playsinline muted /></div>
            <div v-else class="card p-5 text-sm text-slate-600"><ScanLine class="mb-2 size-6 text-brand" />هذا المتصفح لا يدعم المسح من داخل الصفحة. افتح كاميرا الجوال ووجّهها إلى الملصق، فيفتح الرابط مباشرة. أو أدخل الرمز:</div>
            <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
            <form class="flex gap-2" @submit.prevent="open(tag)">
                <input v-model="tag" class="field-input num" dir="ltr" placeholder="AST-0001" />
                <Btn type="submit">فتح</Btn>
            </form>
        </div>
    </AppLayout>
</template>
