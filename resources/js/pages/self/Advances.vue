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
import { money, monthLabel } from '@/lib/crm';
import { leaveTone } from '@/lib/hr';

defineProps({ advances: Array, requests: Array, enabled: Boolean, repay_modes: Object });
const statuses = { pending: 'بانتظار القرار', approved: 'معتمد', rejected: 'مرفوض', cancelled: 'مسحوب' };
const open = ref(false);
const form = useForm({ amount: '', reason: '', repay_mode: 'once', instalments: 3 });
const submit = () => form.post('/self/advances', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });
const cancel = (r) => confirm('سحب طلب السلفة؟') && router.post(`/self/advance-requests/${r.id}/cancel`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="سلفي">
        <PageHeader title="حضوري وإجازاتي" subtitle="السلف على الراتب تُخصم من كشف الرواتب دفعة واحدة أو بأقساط شهرية.">
            <template #actions><Btn v-if="enabled" @click="open = true"><Plus class="size-4" /> طلب سلفة</Btn></template>
        </PageHeader>
        <SelfTabs />

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table v-if="advances.length" class="tbl">
                    <thead><tr><th>الرقم</th><th>التاريخ</th><th>المبلغ</th><th>الاسترداد</th><th>خُصم</th><th>المتبقي</th><th>الخصم القادم</th></tr></thead>
                    <tbody>
                        <tr v-for="a in advances" :key="a.id">
                            <td class="num font-semibold text-navy">{{ a.number }}</td>
                            <td class="whitespace-nowrap text-slate-600">{{ formatDate(a.date) }}</td>
                            <td class="num">{{ money(a.amount, a.currency) }}</td>
                            <td class="text-sm text-slate-600">{{ a.repay_mode === 'instalments' ? `${a.instalments} أقساط` : 'دفعة واحدة' }} · من {{ monthLabel(a.repay_from) }}</td>
                            <td class="num">{{ a.returned ? money(a.returned, a.currency) : '—' }}</td>
                            <td class="num font-semibold"><span v-if="a.balance > 0" class="text-plum">{{ money(a.balance, a.currency) }}</span><Badge v-else tone="green">مسدَّدة</Badge></td>
                            <td class="num">{{ a.next ? money(a.next, a.currency) : '—' }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا سلف" :text="enabled ? 'يمكنك طلب سلفة على الراتب، وتقرر المالية.' : 'تسجّل المالية السلف على الراتب. ستظهر هنا مع أقساطها.'" />
            </div>
        </div>

        <div v-if="requests.length" class="card mt-6 overflow-hidden">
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
