<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';
import { leaveTone } from '@/lib/hr';

const props = defineProps({ year: Number, balances: Array, requests: Array, types: Array, statuses: Object });
const open = ref(false);
const today = new Date().toISOString().slice(0, 10);
const form = useForm({ leave_type_id: props.types[0]?.id ?? '', starts_on: today, ends_on: today, half_day: false, reason: '' });
const submit = () => form.post('/self/leave', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });
const cancel = (r) => confirm('إلغاء طلب الإجازة؟') && router.post(`/self/leave/${r.id}/cancel`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="إجازاتي">
        <PageHeader title="حضوري وإجازاتي" :subtitle="`أرصدة سنة ${year}، وطلباتك وحالتها.`">
            <template #actions><Btn @click="open = true"><Plus class="size-4" /> طلب إجازة</Btn></template>
        </PageHeader>
        <SelfTabs />

        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="b in balances" :key="b.type_id" class="card p-5">
                <div class="flex items-center gap-2"><span class="size-2.5 rounded-full" :style="{ background: b.color }" /><p class="text-sm font-medium">{{ b.name }}</p></div>
                <p class="num mt-2 text-2xl font-bold text-navy">{{ b.remaining === null ? '∞' : b.remaining }}</p>
                <p class="text-xs text-slate-500">
                    <template v-if="b.allowance !== null">متبقٍ من {{ b.allowance }}</template><template v-else>بلا حد سنوي</template>
                    · استُخدم {{ b.used }}<template v-if="b.pending"> · معلّق {{ b.pending }}</template>
                </p>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table v-if="requests.length" class="tbl">
                    <thead><tr><th>النوع</th><th>من</th><th>إلى</th><th>الأيام</th><th>الحالة</th><th>ملاحظة</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="r in requests" :key="r.id">
                            <td><span class="me-1 inline-block size-2 rounded-full" :style="{ background: r.color }" />{{ r.type }}</td>
                            <td class="num">{{ r.starts_on }}</td>
                            <td class="num">{{ r.ends_on }}</td>
                            <td class="num">{{ r.days }}<span v-if="r.half_day" class="text-xs text-slate-500"> (نصف يوم)</span></td>
                            <td><Badge :tone="leaveTone[r.status]">{{ statuses[r.status] }}</Badge><p v-if="r.decider" class="mt-0.5 text-xs text-slate-400">{{ r.decider }}</p></td>
                            <td class="max-w-64 text-xs text-slate-600">{{ r.decision_note || r.reason }}</td>
                            <td><button v-if="r.can_cancel" type="button" class="text-xs text-red-600 hover:underline" @click="cancel(r)">إلغاء</button></td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا طلبات بعد" text="اطلب إجازتك من هنا، وتصل لمديرك أو للموارد البشرية للاعتماد." />
            </div>
        </div>

        <Modal v-model="open" title="طلب إجازة">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="النوع" id="lt" :error="form.errors.leave_type_id" class="sm:col-span-2">
                    <select id="lt" v-model="form.leave_type_id" class="field-input"><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                </Field>
                <Field label="من" id="ls" :error="form.errors.starts_on"><input id="ls" v-model="form.starts_on" type="date" class="field-input" @change="form.ends_on < form.starts_on && (form.ends_on = form.starts_on)" /></Field>
                <Field label="إلى" id="le" :error="form.errors.ends_on"><input id="le" v-model="form.ends_on" type="date" :min="form.starts_on" class="field-input" /></Field>
                <div class="sm:col-span-2"><Toggle v-if="form.starts_on === form.ends_on" v-model="form.half_day" label="نصف يوم" /><p v-if="form.errors.half_day" class="field-error">{{ form.errors.half_day }}</p></div>
                <Field label="السبب (اختياري)" id="lr" class="sm:col-span-2"><textarea id="lr" v-model="form.reason" rows="2" class="field-input" /></Field>
            </div>
            <p class="mt-3 text-xs text-slate-500">تُحسب أيام العمل حسب أيام دوامك.</p>
            <template #footer><Btn variant="secondary" @click="open = false">تراجع</Btn><Btn :loading="form.processing" @click="submit">إرسال الطلب</Btn></template>
        </Modal>
    </AppLayout>
</template>
