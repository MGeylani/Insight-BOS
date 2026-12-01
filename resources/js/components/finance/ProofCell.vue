<script setup>
// Proof of payment on a payout (vendor payment, advance, reimbursement): its files, or «ناقصة الإثبات» with an upload button.
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Paperclip, Upload } from '@lucide/vue';
import Badge from '@/components/Badge.vue';

const props = defineProps({
    type: String, id: Number, proofs: { type: Array, default: () => [] },
    canAttach: Boolean, policy: Object, reversed: Boolean,
});
const input = ref(null);
const busy = ref(false);
const send = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (props.policy && file.size > props.policy.max_mb * 1024 * 1024) return alert(`الملف أكبر من الحد المسموح (${props.policy.max_mb} ميغابايت).`);
    busy.value = true;
    router.post('/attachments', { type: props.type, id: props.id, files: [file] }, {
        preserveScroll: true, forceFormData: true,
        onFinish: () => { busy.value = false; if (input.value) input.value.value = ''; },
    });
};
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-1.5 text-xs">
        <a v-for="p in proofs" :key="p.id" :href="`/attachments/${p.id}/open`" target="_blank"
            class="inline-flex max-w-40 items-center gap-1 truncate rounded-md bg-emerald-50 px-1.5 py-0.5 text-emerald-700 hover:underline" :title="p.name">
            <Paperclip class="size-3 shrink-0" /> <span class="truncate">{{ p.name }}</span>
        </a>
        <Badge v-if="!proofs.length && !reversed" tone="amber">ناقصة الإثبات</Badge>
        <template v-if="canAttach && policy?.connected">
            <button type="button" class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-slate-600 hover:bg-slate-100 disabled:opacity-50" :disabled="busy"
                :title="proofs.length ? 'إرفاق إثبات آخر' : 'إرفاق إيصال التحويل أو إيصال الاستلام أو السند الموقّع'" @click="input.click()">
                <Upload class="size-3" /> {{ busy ? 'جارٍ الرفع…' : proofs.length ? '' : 'إرفاق' }}
            </button>
            <input ref="input" type="file" class="hidden" @change="send" />
        </template>
    </span>
</template>
