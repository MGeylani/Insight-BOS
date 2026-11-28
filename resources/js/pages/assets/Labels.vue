<script setup>
// Printable QR labels (A4 grid). Opens the print dialog once the codes are drawn.
import { onMounted, nextTick } from 'vue';
import { Head } from '@inertiajs/vue3';
import QrCode from '@/components/assets/QrCode.vue';

defineProps({ assets: Array });
onMounted(async () => { await nextTick(); setTimeout(() => window.print(), 600); });
</script>

<template>
    <Head title="ملصقات الأصول" />
    <div dir="rtl" class="mx-auto grid max-w-[210mm] grid-cols-3 gap-3 p-4 print:p-0">
        <div v-for="a in assets" :key="a.id" class="flex break-inside-avoid items-center gap-2 rounded-lg border border-slate-300 p-2">
            <QrCode :tag="a.tag" :size="84" />
            <div class="min-w-0">
                <img src="/images/logo.svg" alt="" class="mb-1 h-4" />
                <p class="num text-sm font-bold text-navy">{{ a.tag }}</p>
                <p class="truncate text-[10px] text-slate-600">{{ a.name }}</p>
                <p v-if="a.serial" class="truncate text-[9px] text-slate-400" dir="ltr">{{ a.serial }}</p>
            </div>
        </div>
        <p v-if="!assets.length" class="col-span-3 p-8 text-center text-slate-500">اختر الأصول من السجل ثم «طباعة الملصقات».</p>
    </div>
</template>
