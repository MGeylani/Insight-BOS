<script setup>
// The client's decision on the version in front of them, and the history of decisions.
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { CircleCheckBig, PencilLine, AlertTriangle } from '@lucide/vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import { formatDateTime } from '@/lib/format';
import { deliverableTone, roundsLabel } from '@/lib/portal';

const props = defineProps({ deliverable: Object, canDecide: Boolean, base: String, statuses: Object, name: { type: String, default: null } });
const emit = defineEmits(['need-name']);
const page = usePage();
const mode = ref(null); // null | 'changes'
const note = ref('');
const busy = ref(false);
const errors = computed(() => Object.entries(page.props.errors ?? {}).filter(([k]) => ['decision', 'note', 'name'].includes(k)).map(([, v]) => v));
const d = computed(() => props.deliverable);

function decide(decision) {
    if (props.name !== null && !props.name.trim()) return emit('need-name');
    if (decision === 'approved' && !confirm('اعتماد هذه النسخة نهائياً؟')) return;
    busy.value = true;
    router.post(`${props.base}/decision`, { decision, note: decision === 'changes' ? note.value : null, ...(props.name !== null ? { name: props.name } : {}) }, {
        preserveScroll: true,
        onSuccess: () => { mode.value = null; note.value = ''; },
        onFinish: () => (busy.value = false),
    });
}
</script>

<template>
    <div class="card p-5">
        <div class="flex items-center gap-2">
            <h2 class="me-auto font-semibold text-navy">قرارك</h2>
            <Badge :tone="deliverableTone[d.status]">{{ d.status === 'sent' ? 'بانتظار قرارك' : statuses[d.status] }}</Badge>
        </div>
        <p v-if="roundsLabel(d)" class="mt-2 flex items-center gap-1 text-xs" :class="d.over ? 'text-red-600' : 'text-slate-500'">
            <AlertTriangle v-if="d.over" class="size-3.5" />{{ roundsLabel(d) }}<template v-if="d.over"> — تجاوزت الجولات المتفق عليها، وقد تُحتسب الجولات الإضافية.</template>
        </p>

        <template v-if="canDecide">
            <p class="mt-3 text-sm text-slate-600">راجع النسخة وضع ملاحظاتك عليها، ثم اختر:</p>
            <div v-if="mode !== 'changes'" class="mt-3 grid gap-2 sm:grid-cols-2">
                <Btn :loading="busy" @click="decide('approved')"><CircleCheckBig class="size-4" /> اعتماد</Btn>
                <Btn variant="secondary" @click="mode = 'changes'"><PencilLine class="size-4" /> طلب تعديل</Btn>
            </div>
            <div v-else class="mt-3 space-y-2">
                <textarea v-model="note" rows="4" class="field-input text-sm" placeholder="ما التعديلات المطلوبة؟ (الملاحظات المثبتة على الملف تصل للفريق أيضاً)" />
                <div class="flex justify-end gap-2">
                    <Btn variant="ghost" size="sm" @click="mode = null">رجوع</Btn>
                    <Btn size="sm" :loading="busy" :disabled="!note.trim()" @click="decide('changes')">إرسال طلب التعديل</Btn>
                </div>
            </div>
        </template>
        <p v-else-if="d.status === 'approved'" class="mt-3 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">اعتُمد بواسطة {{ d.approved_by }} في {{ formatDateTime(d.approved_at) }}.</p>
        <p v-else-if="d.status === 'changes'" class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">وصل طلب التعديل للفريق، وستصلك النسخة الجديدة هنا.</p>
        <p v-else-if="d.status === 'sent'" class="mt-3 text-sm text-slate-500">القرار يكون على آخر نسخة أُرسلت.</p>
        <p v-for="e in errors" :key="e" class="field-error">{{ e }}</p>

        <div v-if="d.decisions?.length" class="mt-5 border-t border-slate-100 pt-4">
            <p class="mb-2 text-xs font-semibold text-slate-500">السجل</p>
            <ul class="space-y-2 text-sm">
                <li v-for="r in d.decisions" :key="r.id">
                    <p class="text-xs text-slate-500"><span class="font-medium" :class="r.decision === 'approved' ? 'text-emerald-700' : 'text-amber-700'">{{ { approved: 'اعتماد', changes: 'طلب تعديل', reopened: 'إعادة فتح بعد الاعتماد' }[r.decision] ?? r.decision }}</span> · {{ r.author }} · {{ formatDateTime(r.created_at) }}</p>
                    <p v-if="r.note" class="whitespace-pre-line text-slate-700">{{ r.note }}</p>
                </li>
            </ul>
        </div>
    </div>
</template>
