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
import EmptyState from '@/components/EmptyState.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';
import { formatDate } from '@/lib/format';
import { money } from '@/lib/crm';
import { leaveTone } from '@/lib/hr';

defineProps({ requests: Array, enabled: Boolean, repay_modes: Object });
const statuses = { pending: 'بانتظار القرار', approved: 'معتمد', rejected: 'مرفوض', cancelled: 'مسحوب' };
const open = ref(false);
const form = useForm({ amount: '', reason: '', repay_mode: 'once', instalments: 3 });
const submit = () => form.post('/self/advances', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });
const cancel = (r) => confirm('سحب طلب السلفة؟') && router.post(`/self/advance-requests/${r.id}/cancel`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="طلب سلفة">
        <PageHeader title="حضوري وإجازاتي" subtitle="تُخصم السلفة من الراتب دفعة واحدة أو بأقساط شهرية.">
            <template #actions><Btn v-if="enabled" @click="open = true"><Plus class="size-4" /> طلب سلفة</Btn></template>
        </PageHeader>
        <SelfTabs />

        <div v-if="requests.length" class="card overflow-hidden">
            <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-navy">طلباتي</h3>
            <table class="tbl">
                <thead><tr><th>التاريخ</th><th>المبلغ</th><th>الاسترداد</th><th>الحالة</th><th>ملاحظة</th><th /></tr></thead>
                <tbody>
                    <tr v-for="r in requests" :key="r.id">
                        <td class="whitespace-nowrap text-slate-600">{{ formatDate(r.created_at) }}</td>
                        <td class="num">{{ money(r.amount) }}</td>
                        <td class="text-sm">{{ r.repay_mode === 'instalments' ? `${r.instalments} أقساط` : 'دفعة واحدة' }}</td>
                        <td><Badge :tone="leaveTone[r.status]">{{ statuses[r.status] }}</Badge></td>
                        <td class="text-sm text-slate-600">{{ r.decision_note || r.reason || '—' }}</td>
                        <td><Btn v-if="r.status === 'pending'" size="sm" variant="ghost" @click="cancel(r)">سحب</Btn></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else class="card"><EmptyState title="لا طلبات" text="اطلب سلفة على الراتب، وتقرر المالية." /></div>

        <Modal v-model="open" title="طلب سلفة على الراتب">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="المبلغ (USD)" id="m" :error="form.errors.amount" required><input id="m" v-model="form.amount" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                <Field label="الاسترداد" id="r"><select id="r" v-model="form.repay_mode" class="field-input"><option v-for="(l, k) in repay_modes" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field v-if="form.repay_mode === 'instalments'" label="عدد الأقساط" id="n" :error="form.errors.instalments"><input id="n" v-model="form.instalments" type="number" min="2" max="24" dir="ltr" class="field-input" /></Field>
                <Field label="السبب" id="w" class="sm:col-span-2"><textarea id="w" v-model="form.reason" rows="2" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="open = false">تراجع</Btn><Btn :loading="form.processing" @click="submit">إرسال</Btn></template>
        </Modal>
    </AppLayout>
</template>
