<script setup>
import { computed, ref, watch, reactive } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import EmptyState from '@/components/EmptyState.vue';
import FinanceTabs from '@/components/finance/FinanceTabs.vue';
import { formatDate } from '@/lib/format';
import { money } from '@/lib/crm';

const props = defineProps({ advances: Array, kinds: Object, people: Array, accounts: Array, filters: Object, can: Object, requests: { type: Array, default: () => [] }, repay_modes: Object });
const f = reactive({ user: '', ...props.filters });
watch(f, () => router.get('/finance/advances', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true }));
const open = computed(() => props.advances.filter((a) => a.status === 'posted' && a.balance > 0));
const today = new Date().toISOString().slice(0, 10);

const giving = ref(false);
const form = useForm({ user_id: '', kind: 'petty_cash', account_id: '', date: today, amount: '', notes: '', repay_mode: 'once', instalments: 3, repay_from: '', proof: null });
const give = () => form.transform((d) => (d.kind === 'salary_advance' ? { ...d, repay_from: d.repay_from || null } : { ...d, repay_mode: null, instalments: null, repay_from: null }))
    .post('/finance/advances', { onSuccess: () => (giving.value = false) });

// Employees' requests (only when payroll allows them): approve = hand out from an account.
const deciding = ref(null);
const decision = useForm({ account_id: '', date: today, note: '' });
const approveReq = () => decision.post(`/finance/advance-requests/${deciding.value.id}/approve`, { onSuccess: () => (deciding.value = null) });
const rejectReq = () => {
    if (!decision.note) { decision.setError('note', 'اكتب سبب الرفض.'); return; }
    decision.post(`/finance/advance-requests/${deciding.value.id}/reject`, { preserveScroll: true, onSuccess: () => (deciding.value = null) });
};
</script>

<template>
    <AppLayout title="السلف والعهد">
        <PageHeader title="السلف والعهد" subtitle="العهد النثرية تُسوّى بالمصروفات، والسلف على الراتب تُسترد. المتبقي = المبلغ − المصروفات المعتمدة − المرتجع.">
            <template #actions><Btn v-if="can.give" @click="giving = true"><Plus class="size-4" /> عهدة / سلفة</Btn></template>
        </PageHeader>
        <FinanceTabs />

        <div v-if="requests.length" class="card mb-6 overflow-hidden ring-1 ring-amber-200">
            <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-navy">طلبات سلف بانتظار القرار</h3>
            <table class="tbl">
                <tbody>
                    <tr v-for="r in requests" :key="r.id">
                        <td class="font-medium">{{ r.user?.name }}</td>
                        <td class="num">{{ money(r.amount) }}</td>
                        <td class="text-sm text-slate-600">{{ r.repay_mode === 'instalments' ? `${r.instalments} أقساط` : 'دفعة واحدة' }}</td>
                        <td class="text-sm text-slate-600">{{ r.reason || '—' }}</td>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ formatDate(r.created_at) }}</td>
                        <td class="text-end"><Btn v-if="!r.own" size="sm" @click="deciding = r; decision.reset(); decision.clearErrors()">قرار</Btn></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card overflow-hidden">
            <div v-if="people.length" class="border-b border-slate-100 p-4">
                <select v-model="f.user" class="field-input w-auto"><option value="">كل الموظفين</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select>
            </div>
            <div class="overflow-x-auto">
                <table v-if="advances.length" class="tbl">
                    <thead><tr><th>الرقم</th><th>الموظف</th><th>النوع</th><th>التاريخ</th><th>المبلغ</th><th>المصروف</th><th>المرتجع</th><th>المتبقي</th></tr></thead>
                    <tbody>
                        <tr v-for="a in advances" :key="a.id" class="cursor-pointer" :class="{ 'opacity-50 line-through': a.status === 'reversed' }" @click="router.visit(`/finance/advances/${a.id}`)">
                            <td class="num font-semibold text-navy">{{ a.number }}</td>
                            <td>{{ a.user?.name }}</td>
                            <td class="text-slate-600">{{ kinds[a.kind] }}</td>
                            <td class="whitespace-nowrap text-slate-600">{{ formatDate(a.date) }}</td>
                            <td class="num whitespace-nowrap">{{ money(a.amount, a.currency) }}</td>
                            <td class="num">{{ a.spent ? money(a.spent, a.currency) : '—' }}<p v-if="a.pending" class="text-xs text-amber-600">+ {{ money(a.pending, a.currency) }} بانتظار</p></td>
                            <td class="num">{{ a.returned ? money(a.returned, a.currency) : '—' }}</td>
                            <td class="num font-semibold"><span v-if="a.balance > 0" class="text-plum">{{ money(a.balance, a.currency) }}</span><Badge v-else-if="a.status === 'posted'" tone="green">مسوّاة</Badge></td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا عهد ولا سلف" text="سجّل المبلغ المسلَّم للموظف، ثم يقدّم مصروفاته «من عهدة» حتى تُسوّى." />
            </div>
        </div>
        <p v-if="open.length" class="mt-3 text-xs text-slate-500">مفتوحة: {{ open.length }}</p>

        <Modal v-model="giving" title="تسليم عهدة أو سلفة">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الموظف" id="u" :error="form.errors.user_id" required><select id="u" v-model="form.user_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select></Field>
                <Field label="النوع" id="k"><select id="k" v-model="form.kind" class="field-input"><option v-for="(l, k) in kinds" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field label="من حساب" id="a" :error="form.errors.account_id" required><select id="a" v-model="form.account_id" class="field-input"><option value="">—</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.currency }})</option></select></Field>
                <Field label="المبلغ" id="m" :error="form.errors.amount" required><input id="m" v-model="form.amount" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                <Field label="التاريخ" id="d" :error="form.errors.date"><input id="d" v-model="form.date" type="date" :max="today" dir="ltr" class="field-input" /></Field>
                <template v-if="form.kind === 'salary_advance'">
                    <Field label="الاسترداد من الراتب" id="rm"><select id="rm" v-model="form.repay_mode" class="field-input"><option v-for="(l, k) in repay_modes" :key="k" :value="k">{{ l }}</option></select></Field>
                    <Field v-if="form.repay_mode === 'instalments'" label="عدد الأقساط" id="ri" :error="form.errors.instalments"><input id="ri" v-model="form.instalments" type="number" min="2" max="24" dir="ltr" class="field-input" /></Field>
                    <Field label="يبدأ الخصم من شهر" id="rf" hint="فارغ = الشهر التالي للتسليم" :error="form.errors.repay_from"><input id="rf" v-model="form.repay_from" type="month" dir="ltr" class="field-input" /></Field>
                </template>
                <Field label="ملاحظات" id="n" class="sm:col-span-2"><textarea id="n" v-model="form.notes" rows="2" class="field-input" /></Field>
                <Field label="إثبات الدفع" id="ap" :error="form.errors.proof" hint="سند الصرف موقّعاً من الموظف، أو إيصال التحويل. يمكن إرفاقه لاحقاً من صفحة العهدة." class="sm:col-span-2"><input id="ap" type="file" class="field-input" @change="(e) => (form.proof = e.target.files[0] ?? null)" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="giving = false">تراجع</Btn><Btn :loading="form.processing" @click="give">تسجيل</Btn></template>
        </Modal>
        <Modal :model-value="!!deciding" :title="`طلب سلفة: ${deciding?.user?.name ?? ''}`" @update:model-value="deciding = null">
            <p class="mb-4 text-sm text-slate-600">{{ money(deciding?.amount) }} · {{ deciding?.repay_mode === 'instalments' ? `${deciding?.instalments} أقساط` : 'دفعة واحدة' }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="يُسلَّم من حساب" id="da" :error="decision.errors.account_id"><select id="da" v-model="decision.account_id" class="field-input"><option value="">—</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.currency }})</option></select></Field>
                <Field label="التاريخ" id="dd" :error="decision.errors.date"><input id="dd" v-model="decision.date" type="date" :max="today" dir="ltr" class="field-input" /></Field>
                <Field label="ملاحظة (إلزامية عند الرفض)" id="dn" class="sm:col-span-2" :error="decision.errors.note"><input id="dn" v-model="decision.note" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="danger" @click="rejectReq">رفض</Btn><Btn :loading="decision.processing" @click="approveReq">اعتماد وتسليم</Btn></template>
        </Modal>
    </AppLayout>
</template>
