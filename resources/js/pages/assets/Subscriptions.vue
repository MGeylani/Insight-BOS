<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, RefreshCw, Pencil, Trash2, History } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import AssetTabs from '@/components/assets/AssetTabs.vue';
import { usd } from '@/lib/crm';
import { money } from '@/lib/hr';

const props = defineProps({ rows: Array, costs: Object, vendors: Array, people: Array, currencies: Array, vocab: Object, warning_days: Number, can: Object, expenses: { type: Array, default: () => [] } });
const keep = { preserveScroll: true, preserveState: true };
const open = ref(false);
const blank = { id: null, name: '', category: 'software', vendor_id: '', cost: '', currency: 'USD', cycle: 'yearly', renews_on: '', auto_renew: true, seats: '', account: '', owner_id: '', status: 'active', notes: '' };
const form = useForm({ ...blank });
const edit = (s = null) => { form.clearErrors(); Object.assign(form, s ? { ...blank, ...s, vendor_id: s.vendor_id ?? '', owner_id: s.owner_id ?? '', seats: s.seats ?? '' } : blank); open.value = true; };
const save = () => {
    form.transform((d) => ({ ...d, vendor_id: d.vendor_id || null, owner_id: d.owner_id || null, seats: d.seats || null }));
    const done = { ...keep, onSuccess: () => (open.value = false) };
    form.id ? form.put(`/assets/subscriptions/${form.id}`, done) : form.post('/assets/subscriptions', done);
};
// Renewal: what it cost this time and the period it bought, kept as a log (the latest one can be removed, which restores the date).
const renewing = ref(null);
const rForm = useForm({ cost: '', currency: 'USD', period_end: '', expense_id: '', note: '' });
const nextDate = (s) => { const d = new Date(s.renews_on + 'T00:00:00'); s.cycle === 'yearly' ? d.setFullYear(d.getFullYear() + 1) : d.setMonth(d.getMonth() + 1); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const renew = (s) => { rForm.clearErrors(); Object.assign(rForm, { cost: s.cost, currency: s.currency, period_end: nextDate(s), expense_id: '', note: '' }); renewing.value = s; };
const saveRenewal = () => rForm.transform((d) => ({ ...d, expense_id: d.expense_id || null })).post(`/assets/subscriptions/${renewing.value.id}/renew`, { ...keep, onSuccess: () => (renewing.value = null) });
const history = ref(null);
const removeRenewal = (r) => confirm(`حذف تجديد ${r.from} ← ${r.to}؟ يعود موعد التجديد إلى ${r.from}.`) && router.delete(`/assets/subscription-renewals/${r.id}`, { ...keep, onSuccess: () => (history.value = null) });
const due = (s) => (s.status !== 'active' ? null : s.days < 0 ? ['red', `متأخر ${-s.days} يوم`] : s.days <= props.warning_days ? ['amber', s.days === 0 ? 'اليوم' : `خلال ${s.days} يوم`] : null);
</script>

<template>
    <AppLayout title="الاشتراكات والتراخيص">
        <PageHeader title="الأصول والعهد" subtitle="Adobe والاستضافات والنطاقات وكل ما يتجدد: متى، وبكم، وعلى أي حساب.">
            <template #actions><Btn v-if="can.manage" @click="edit()"><Plus class="size-4" /> اشتراك</Btn></template>
        </PageHeader>
        <AssetTabs />

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <div class="card p-5"><p class="text-xs text-slate-500">الاشتراكات الفعالة</p><p class="num mt-1 text-2xl font-bold text-navy">{{ rows.filter((r) => r.status === 'active').length }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">التكلفة الشهرية</p><p class="num mt-1 text-2xl font-bold text-navy">{{ usd(costs.monthly_usd) }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">التكلفة السنوية</p><p class="num mt-1 text-2xl font-bold text-brand">{{ usd(costs.yearly_usd) }}</p></div>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table v-if="rows.length" class="tbl">
                    <thead><tr><th>الاشتراك</th><th>الفئة</th><th>التكلفة</th><th>التجديد</th><th>الحساب</th><th>المسؤول</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="s in rows" :key="s.id" :class="s.status !== 'active' ? 'opacity-50' : ''">
                            <td class="font-medium">{{ s.name }}<p class="text-xs font-normal text-slate-500">{{ s.vendor }}<template v-if="s.seats"> · {{ s.seats }} مقعد</template></p></td>
                            <td class="text-slate-600">{{ vocab.categories[s.category] }}</td>
                            <td class="num">{{ money(s.cost, s.currency) }}<p class="text-xs text-slate-500">{{ vocab.cycles[s.cycle] }}</p></td>
                            <td class="num whitespace-nowrap">{{ s.renews_on }} <Badge v-if="due(s)" :tone="due(s)[0]">{{ due(s)[1] }}</Badge><p v-if="!s.auto_renew && s.status === 'active'" class="text-xs text-amber-700">تجديد يدوي</p></td>
                            <td class="text-xs text-slate-600" dir="ltr">{{ s.account || '—' }}</td>
                            <td class="text-slate-600">{{ s.owner || '—' }}</td>
                            <td class="whitespace-nowrap">
                                <template v-if="can.manage">
                                    <button v-if="s.status === 'active'" type="button" class="text-slate-400 hover:text-brand" title="سُجّل التجديد" @click="renew(s)"><RefreshCw class="size-4" /></button>
                                    <button type="button" class="ms-2 text-slate-400 hover:text-brand" @click="edit(s)"><Pencil class="size-4" /></button>
                                </template>
                                <button v-if="s.renewals.length" type="button" class="ms-2 text-slate-400 hover:text-brand" :title="`سجل التجديدات (${s.renewals.length})`" @click="history = s"><History class="size-4" /></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا اشتراكات" text="أضف Adobe Creative Cloud والاستضافة والنطاقات لتصلك تذكرة قبل التجديد." />
            </div>
        </div>

        <Modal :model-value="!!renewing" :title="`تجديد «${renewing?.name ?? ''}»`" @update:model-value="renewing = null">
            <div v-if="renewing" class="grid gap-4 sm:grid-cols-2">
                <p class="text-sm text-slate-500 sm:col-span-2">الفترة الحالية تنتهي <span class="num">{{ renewing.renews_on }}</span>. سجّل ما دُفع فعلاً والفترة التي اشتراها.</p>
                <Field label="التكلفة" id="rc" :error="rForm.errors.cost"><input id="rc" v-model="rForm.cost" type="number" min="0" step="0.01" dir="ltr" class="field-input text-start" /></Field>
                <Field label="العملة" id="rcu"><select id="rcu" v-model="rForm.currency" class="field-input"><option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></select></Field>
                <Field label="التجديد القادم" id="re" :error="rForm.errors.period_end"><input id="re" v-model="rForm.period_end" type="date" class="field-input" /></Field>
                <Field v-if="expenses.length" label="المصروف المرتبط (اختياري)" id="rx"><select id="rx" v-model="rForm.expense_id" class="field-input"><option value="">—</option><option v-for="e in expenses" :key="e.id" :value="e.id">{{ e.label }}</option></select></Field>
                <Field label="ملاحظة" id="rn" class="sm:col-span-2"><input id="rn" v-model="rForm.note" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="renewing = null">إلغاء</Btn><Btn :loading="rForm.processing" @click="saveRenewal">تسجيل التجديد</Btn></template>
        </Modal>

        <Modal :model-value="!!history" :title="`سجل تجديدات «${history?.name ?? ''}»`" @update:model-value="history = null">
            <ul v-if="history" class="divide-y divide-slate-100 text-sm">
                <li v-for="(r, i) in history.renewals" :key="r.id" class="flex items-center gap-3 py-2.5">
                    <span class="num whitespace-nowrap">{{ r.from }} ← {{ r.to }}</span>
                    <span class="num font-semibold text-navy">{{ money(r.cost, r.currency) }}</span>
                    <span class="min-w-0 flex-1 truncate text-xs text-slate-500">{{ r.note }}</span>
                    <a v-if="r.expense_id" :href="`/finance/expenses/${r.expense_id}`" class="text-xs text-brand hover:underline">المصروف</a>
                    <button v-if="can.manage && i === 0" type="button" class="text-slate-400 hover:text-red-600" title="حذف (يعيد الموعد السابق)" @click="removeRenewal(r)"><Trash2 class="size-4" /></button>
                </li>
            </ul>
        </Modal>

        <Modal v-model="open" :title="form.id ? 'تعديل اشتراك' : 'اشتراك جديد'">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الاسم" id="sn" :error="form.errors.name" class="sm:col-span-2"><input id="sn" v-model="form.name" placeholder="Adobe Creative Cloud" class="field-input" /></Field>
                <Field label="الفئة" id="sc"><select id="sc" v-model="form.category" class="field-input"><option v-for="(l, k) in vocab.categories" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field label="المورد" id="sv"><select id="sv" v-model="form.vendor_id" class="field-input"><option value="">—</option><option v-for="v in vendors" :key="v.id" :value="v.id">{{ v.name }}</option></select></Field>
                <Field label="التكلفة" id="sk" :error="form.errors.cost"><input id="sk" v-model="form.cost" type="number" step="0.01" min="0" class="field-input" /></Field>
                <div class="grid grid-cols-2 gap-2">
                    <Field label="العملة" id="sy"><select id="sy" v-model="form.currency" class="field-input"><option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></select></Field>
                    <Field label="الدورة" id="sl"><select id="sl" v-model="form.cycle" class="field-input"><option v-for="(l, k) in vocab.cycles" :key="k" :value="k">{{ l }}</option></select></Field>
                </div>
                <Field label="تاريخ التجديد القادم" id="sr" :error="form.errors.renews_on"><input id="sr" v-model="form.renews_on" type="date" class="field-input" /></Field>
                <Field label="عدد المقاعد" id="ss"><input id="ss" v-model="form.seats" type="number" min="1" class="field-input" /></Field>
                <Field label="الحساب المسجّل عليه" id="sa"><input id="sa" v-model="form.account" dir="ltr" placeholder="design@insightpromedia.com" class="field-input" /></Field>
                <Field label="المسؤول" id="so"><select id="so" v-model="form.owner_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select></Field>
                <Field label="ملاحظات" id="sm" class="sm:col-span-2"><input id="sm" v-model="form.notes" class="field-input" /></Field>
                <div class="flex flex-wrap gap-6 sm:col-span-2">
                    <Toggle v-model="form.auto_renew" label="يتجدد تلقائياً" />
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.status" type="checkbox" true-value="cancelled" false-value="active" class="rounded border-slate-300" /> أُلغي الاشتراك</label>
                </div>
            </div>
            <template #footer><Btn variant="secondary" @click="open = false">تراجع</Btn><Btn :loading="form.processing" @click="save">حفظ</Btn></template>
        </Modal>
    </AppLayout>
</template>
