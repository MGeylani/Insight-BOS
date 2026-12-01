<script setup>
import { computed, reactive, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, RefreshCw, Send, CheckCircle2, Undo2, Trash2, Plus, Pencil, RotateCcw, Gift, MinusCircle, FileText, Printer, HandCoins } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import EmptyState from '@/components/EmptyState.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import { money, monthLabel } from '@/lib/crm';
import { payrollTone } from '@/lib/hr';

const props = defineProps({
    run: Object, lines: Array, skipped: Array, adjustments: Array, people: Array, accounts: Array, statuses: Object, methods: Object, can: Object, default_accounts: Object,
});

const draft = computed(() => props.run.status === 'draft');
const editable = computed(() => draft.value && props.can.prepare);
const opened = reactive({});
const toggle = (id) => (opened[id] = !opened[id]);
const sumKinds = (l, kinds) => l.items.filter((i) => kinds.includes(i.kind)).reduce((s, i) => s + i.amount, 0);
const t = computed(() => props.run.totals);
const today = new Date().toISOString().slice(0, 10);
const opts = { preserveScroll: true };

// Workflow
const post = (path, msg) => (!msg || confirm(msg)) && router.post(`/hr/payroll/${props.run.id}/${path}`, {}, opts);
const destroy = () => confirm('حذف مسودة الكشف؟') && router.delete(`/hr/payroll/${props.run.id}`);
// Payslips stay with finance: printed once approved, signed by the employee on receipt.
const printable = computed(() => props.can.print && ['approved', 'paid'].includes(props.run.status));
const d = computed(() => props.run.delivery);
const noteFor = ref(null); // 'reopen'
const noteForm = useForm({ note: '' });
const sendNote = () => noteForm.post(`/hr/payroll/${props.run.id}/${noteFor.value}`, { ...opts, onSuccess: () => { noteFor.value = null; noteForm.reset(); } });

// Handover, one person at a time: cash against the signed payslip, or a transfer; the proof is required.
const handing = ref(null);
const handForm = useForm({ date: today, payment_method: 'transfer', account_id: null, note: '', proof: null });
const openHand = (l) => {
    handForm.reset(); handForm.clearErrors();
    Object.assign(handForm, { date: today, payment_method: l.payment_method, account_id: l.account_id ?? props.default_accounts[l.payment_method] ?? null });
    handing.value = l;
};
const hand = () => handForm.post(`/hr/payroll/lines/${handing.value.id}/deliver`, { ...opts, forceFormData: true, onSuccess: () => (handing.value = null) });
const undoFor = ref(null);
const undoForm = useForm({ note: '' });
const undo = () => undoForm.post(`/hr/payroll/lines/${undoFor.value.id}/undeliver`, { ...opts, onSuccess: () => { undoFor.value = null; undoForm.reset(); } });
const lineEditable = computed(() => props.run.status !== 'paid' && (props.can.prepare || props.can.pay));
const canHand = computed(() => props.can.pay && props.run.status === 'approved');
const setLine = (l, patch) => router.put(`/hr/payroll/lines/${l.id}`, patch, opts);

// One item by hand
const item = ref(null);
const itemForm = useForm({ amount: 0, note: '' });
const editItem = (i) => { item.value = i; itemForm.amount = i.amount; itemForm.note = i.note ?? ''; };
const saveItem = () => itemForm.put(`/hr/payroll/items/${item.value.id}`, { ...opts, onSuccess: () => (item.value = null) });
const resetItem = () => router.post(`/hr/payroll/items/${item.value.id}/reset`, {}, { ...opts, onSuccess: () => (item.value = null) });

// Bonuses and one-off deductions
const adding = ref(false);
const adj = useForm({ user_id: '', month: props.run.month, kind: 'bonus', amount: '', reason: '' });
const addAdj = () => adj.post('/hr/payroll/adjustments', { ...opts, onSuccess: () => { adding.value = false; adj.reset('amount', 'reason'); } });
const delAdj = (a) => confirm(`حذف «${a.reason}»؟`) && router.delete(`/hr/payroll/adjustments/${a.id}`, opts);

const detail = (i) => {
    if (['absence', 'unpaid_leave'].includes(i.kind)) return `${formatNumber(i.quantity, 0)} × ${money(i.rate)} (الراتب ÷ 30)`;
    if (i.kind === 'lateness') return [i.meta?.late && `وصول متأخر ${i.meta.late} د`, i.meta?.early && `خروج مبكر ${i.meta.early} د`, i.meta?.covered && `غطّى رصيد الإذن ${i.meta.covered} د`].filter(Boolean).join(' · ');
    if (i.kind === 'commission') return `${i.rate}% من ${money(i.quantity)} محصَّلة`;
    if (i.kind === 'advance') return `${money(i.meta?.amount, i.meta?.currency)} · المتبقي قبل الخصم ${money(i.meta?.balance, i.meta?.currency)}`;
    if (i.kind === 'base' && i.meta?.currency && i.meta.currency !== 'USD') return `${money(i.meta.salary, i.meta.currency)} بسعر ${i.meta.fx}`;
    if (i.meta?.served_days) return `${i.meta.served_days} يوماً في الخدمة × الراتب ÷ 30`;
    return '';
};
</script>

<template>
    <AppLayout :title="`رواتب ${run.month}`">
        <PageHeader :title="`كشف رواتب ${monthLabel(run.month)}`" :subtitle="run.paid_on ? `صُرف في ${formatDate(run.paid_on)}` : `الصرف المقرر ${formatDate(run.pay_date)} · بالدولار`">
            <template #actions>
                <Badge :tone="payrollTone[run.status]">{{ statuses[run.status] }}</Badge>
                <template v-if="editable">
                    <Btn variant="secondary" @click="post('rebuild')"><RefreshCw class="size-4" /> إعادة الحساب</Btn>
                    <Btn variant="ghost" @click="destroy"><Trash2 class="size-4" /></Btn>
                    <Btn @click="post('submit', 'إرسال الكشف للاعتماد؟ لا تُعدَّل البنود بعدها إلا بإعادته إلى مسودة.')"><Send class="size-4" /> إرسال للاعتماد</Btn>
                </template>
                <template v-if="can.approve && ['review', 'approved'].includes(run.status)">
                    <Btn variant="secondary" @click="noteFor = 'reopen'"><Undo2 class="size-4" /> إعادة إلى مسودة</Btn>
                    <Btn v-if="run.status === 'review'" @click="post('approve', 'اعتماد الكشف؟')"><CheckCircle2 class="size-4" /> اعتماد</Btn>
                </template>
                <a v-if="printable" :href="`/hr/payroll/${run.id}/payslips`" target="_blank" class="inline-flex items-center gap-2 rounded-xl bg-navy px-4 py-2.5 text-sm font-medium text-white hover:bg-navy/90"><Printer class="size-4" /> طباعة كل القسائم</a>
            </template>
        </PageHeader>
        <HrTabs />

        <div v-if="['approved', 'paid'].includes(run.status)" class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border p-3 text-sm" :class="d.done === d.total ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-sky-200 bg-sky-50 text-sky-900'">
            <HandCoins class="size-4" />
            <span><b class="num">{{ d.done }}</b> من <b class="num">{{ d.total }}</b> سُلِّمت رواتبهم ({{ money(d.delivered) }} من {{ money(t.net) }}).</span>
            <span v-if="d.done < d.total" class="text-xs">اطبع القسيمة، سلّم الراتب، ثم «تسليم» مع صورة القسيمة الموقّعة أو إيصال التحويل.</span>
        </div>
        <div v-if="draft && run.return_note" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">أُعيد إلى مسودة: {{ run.return_note }}</div>

        <div class="mb-6 grid gap-4 sm:grid-cols-4">
            <div class="card p-4"><p class="text-xs text-slate-500">الموظفون</p><p class="num mt-1 text-2xl font-bold text-navy">{{ t.people }}</p></div>
            <div class="card p-4"><p class="text-xs text-slate-500">المستحقات</p><p class="num mt-1 text-xl font-bold text-navy">{{ money(t.earnings) }}</p></div>
            <div class="card p-4"><p class="text-xs text-slate-500">الخصومات والسلف</p><p class="num mt-1 text-xl font-bold text-red-700">{{ money(t.deductions) }}</p></div>
            <div class="card p-4"><p class="text-xs text-slate-500">الصافي المستحق</p><p class="num mt-1 text-xl font-bold text-plum">{{ money(t.net) }}</p></div>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table v-if="lines.length" class="tbl">
                    <thead><tr><th /><th>الموظف</th><th>الأساسي والبدلات</th><th>مكافآت وعمولات</th><th>خصومات وسلف</th><th>الصافي</th><th>الصرف</th></tr></thead>
                    <tbody>
                        <template v-for="l in lines" :key="l.id">
                            <tr class="cursor-pointer" @click="toggle(l.id)">
                                <td class="w-8"><ChevronDown class="size-4 text-slate-400 transition" :class="{ '-rotate-90': !opened[l.id] }" /></td>
                                <td>
                                    <p class="font-medium">{{ l.user?.name }}</p>
                                    <p class="text-xs text-slate-500">{{ [l.job_title, l.department].filter(Boolean).join(' · ') || '—' }}<template v-if="l.employed_days < 30"> · {{ l.employed_days }} يوماً في الخدمة</template></p>
                                </td>
                                <td class="num">{{ money(sumKinds(l, ['base', 'allowances'])) }}</td>
                                <td class="num text-emerald-700">{{ sumKinds(l, ['bonus', 'commission']) ? money(sumKinds(l, ['bonus', 'commission'])) : '—' }}</td>
                                <td class="num text-red-700">{{ l.deductions ? money(l.deductions) : '—' }}</td>
                                <td class="num font-semibold" :class="l.net < 0 ? 'text-red-700' : 'text-navy'">{{ money(l.net) }}</td>
                                <td class="whitespace-nowrap text-sm" @click.stop>
                                    <template v-if="l.delivered_on">
                                        <Badge tone="green">سُلِّم {{ formatDate(l.delivered_on) }}</Badge>
                                        <span class="ms-1 text-xs text-slate-500">{{ methods[l.payment_method] }} · {{ l.account ?? '—' }}</span>
                                    </template>
                                    <Btn v-else-if="canHand && l.net > 0" size="sm" @click="openHand(l)"><HandCoins class="size-3.5" /> تسليم</Btn>
                                    <template v-else-if="lineEditable">
                                        <select :value="l.payment_method" class="field-input w-auto py-1 text-xs" @change="setLine(l, { payment_method: $event.target.value })"><option v-for="(lb, k) in methods" :key="k" :value="k">{{ lb }}</option></select>
                                        <select :value="l.account_id" class="field-input ms-1 w-auto py-1 text-xs" @change="setLine(l, { account_id: $event.target.value || null })"><option :value="null">الحساب…</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
                                    </template>
                                    <span v-else class="text-slate-600">{{ methods[l.payment_method] }} · {{ l.account ?? '—' }}</span>
                                </td>
                            </tr>
                            <tr v-if="opened[l.id]" class="bg-slate-50/60">
                                <td />
                                <td colspan="6" class="py-3">
                                    <div class="grid gap-4 lg:grid-cols-3">
                                        <ul class="space-y-1.5 text-sm lg:col-span-2">
                                            <li v-for="i in l.items" :key="i.id" class="flex items-center gap-3 rounded-lg bg-white px-3 py-2 ring-1 ring-slate-200/70">
                                                <component :is="i.direction === 'earning' ? Plus : MinusCircle" class="size-4 shrink-0" :class="i.direction === 'earning' ? 'text-emerald-600' : 'text-red-600'" />
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate">{{ i.label }} <Badge v-if="i.edited" tone="amber">معدَّل يدوياً</Badge></p>
                                                    <p v-if="detail(i) || i.note || i.edited" class="text-xs text-slate-500">
                                                        {{ detail(i) }}<template v-if="i.edited && i.suggested !== null"> · المحسوب {{ money(i.suggested) }}</template><template v-if="i.note"> · {{ i.note }}</template>
                                                    </p>
                                                </div>
                                                <span class="num font-medium" :class="i.direction === 'earning' ? '' : 'text-red-700'">{{ i.direction === 'earning' ? '' : '−' }}{{ money(i.amount) }}</span>
                                                <button v-if="editable && !i.adjustment_id" type="button" class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-navy" title="تعديل" @click="editItem(i)"><Pencil class="size-3.5" /></button>
                                            </li>
                                        </ul>
                                        <dl class="space-y-1.5 text-xs text-slate-600">
                                            <div class="flex justify-between"><dt>الراتب في الملف</dt><dd class="num">{{ money(l.base_salary, l.pay_currency) }}<template v-if="l.allowances"> + {{ money(l.allowances, l.pay_currency) }}</template></dd></div>
                                            <div class="flex justify-between"><dt>أيام العمل في الشهر</dt><dd class="num">{{ l.work_days }}</dd></div>
                                            <div class="flex justify-between"><dt>أجر اليوم (÷ 30)</dt><dd class="num">{{ money(l.day_rate) }}</dd></div>
                                            <div class="flex justify-between gap-3"><dt>الحساب / المحفظة</dt><dd class="text-end">{{ l.payout ?? '— غير مسجّل في الملف' }}</dd></div>
                                            <div v-if="printable || l.delivered_on" class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-2">
                                                <a v-if="printable" :href="`/hr/payroll/lines/${l.id}/pdf`" target="_blank" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 font-medium text-brand hover:bg-white"><FileText class="size-3.5" /> القسيمة للطباعة</a>
                                                <Link v-if="l.expense" :href="`/finance/expenses/${l.expense.id}`" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 font-medium text-brand hover:bg-white">{{ l.expense.number }} والإثبات</Link>
                                                <button v-if="l.delivered_on && can.pay" type="button" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-slate-500 hover:bg-white hover:text-red-600" @click="undoFor = l"><Undo2 class="size-3.5" /> تراجع عن التسليم</button>
                                            </div>
                                            <p v-if="l.delivered_on" class="text-slate-500">سلّمه {{ l.delivered_by ?? '—' }} في {{ formatDate(l.delivered_on) }}</p>
                                        </dl>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <EmptyState v-else title="لا أحد في الكشف" text="لا يوجد موظف براتب شهري على رأس العمل في هذا الشهر. أكمل «الأجر» في ملفات الموظفين ثم أعد الحساب." />
            </div>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="card p-5 lg:col-span-2">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-navy">المكافآت والخصومات اليدوية</h3>
                    <Btn v-if="editable" size="sm" variant="secondary" @click="adding = true"><Gift class="size-3.5" /> إضافة</Btn>
                </div>
                <ul v-if="adjustments.length" class="divide-y divide-slate-100 text-sm">
                    <li v-for="a in adjustments" :key="a.id" class="flex items-center gap-3 py-2">
                        <Badge :tone="a.kind === 'bonus' ? 'green' : 'red'">{{ a.kind === 'bonus' ? 'مكافأة' : 'خصم' }}</Badge>
                        <span class="font-medium">{{ a.user }}</span>
                        <span class="min-w-0 flex-1 truncate text-slate-600">{{ a.reason }}<span class="text-xs text-slate-400"> · {{ a.by }}</span></span>
                        <span class="num">{{ money(a.amount) }}</span>
                        <button v-if="editable" type="button" class="rounded p-1 text-slate-400 hover:text-red-600" @click="delAdj(a)"><Trash2 class="size-3.5" /></button>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-500">لا شيء هذا الشهر. المدير المباشر يضيف مكافأة لفريقه من ملف الموظف.</p>
            </div>
            <div class="space-y-6">
                <div class="card p-5 text-sm">
                    <h3 class="mb-3 font-semibold text-navy">السجل</h3>
                    <ul class="space-y-1.5">
                        <li v-for="h in run.history" :key="h.label" class="flex justify-between gap-2"><span>{{ h.label }}: {{ h.by ?? '—' }}</span><span class="text-xs text-slate-500">{{ formatDateTime(h.at) }}</span></li>
                    </ul>
                    <div v-if="run.expenses.length" class="mt-3 border-t border-slate-100 pt-3">
                        <p class="mb-1 text-xs text-slate-500">في المالية</p>
                        <Link v-for="e in run.expenses" :key="e.id" :href="`/finance/expenses/${e.id}`" class="flex justify-between text-brand hover:underline"><span>{{ e.number }} · {{ e.account }}</span><span class="num">{{ money(e.amount, e.currency) }}</span></Link>
                    </div>
                </div>
                <div v-if="skipped.length" class="card p-5 text-sm">
                    <h3 class="mb-3 font-semibold text-navy">خارج الكشف</h3>
                    <ul class="space-y-1.5">
                        <li v-for="s in skipped" :key="s.employee_id"><Link :href="`/hr/employees/${s.employee_id}`" class="font-medium hover:text-brand">{{ s.user?.name }}</Link><span class="text-xs text-slate-500"> — {{ s.reason }}</span></li>
                    </ul>
                </div>
            </div>
        </div>

        <Modal :model-value="!!item" :title="item?.label" @update:model-value="item = null">
            <template v-if="item">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field label="المبلغ (USD)" id="ia" :error="itemForm.errors.amount"><input id="ia" v-model="itemForm.amount" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                    <Field label="السبب" id="in"><input id="in" v-model="itemForm.note" class="field-input" placeholder="مثل: يوم بعذر" /></Field>
                </div>
                <p class="mt-3 text-xs text-slate-500">المبلغ المعدَّل يبقى عند إعادة الحساب حتى تعيده إلى المحسوب.<template v-if="item.edited && item.suggested !== null"> المحسوب الآن: {{ money(item.suggested) }}.</template></p>
            </template>
            <template #footer>
                <Btn v-if="item?.edited" variant="ghost" @click="resetItem"><RotateCcw class="size-4" /> المحسوب</Btn>
                <Btn variant="secondary" @click="item = null">تراجع</Btn><Btn :loading="itemForm.processing" @click="saveItem">حفظ</Btn>
            </template>
        </Modal>

        <Modal v-model="adding" title="مكافأة أو خصم">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الموظف" id="au" :error="adj.errors.user_id" required><select id="au" v-model="adj.user_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select></Field>
                <Field label="النوع" id="ak"><select id="ak" v-model="adj.kind" class="field-input"><option value="bonus">مكافأة</option><option value="deduction">خصم</option></select></Field>
                <Field label="المبلغ (USD)" id="am" :error="adj.errors.amount" required><input id="am" v-model="adj.amount" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                <Field label="السبب" id="ar" :error="adj.errors.reason || adj.errors.month" required><input id="ar" v-model="adj.reason" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="adding = false">تراجع</Btn><Btn :loading="adj.processing" @click="addAdj">إضافة</Btn></template>
        </Modal>

        <Modal :model-value="!!handing" :title="`تسليم راتب ${handing?.user?.name ?? ''}`" @update:model-value="handing = null">
            <template v-if="handing">
                <p class="mb-4 rounded-xl bg-slate-50 p-3 text-sm">الصافي <b class="num text-navy">{{ money(handing.net) }}</b><template v-if="handing.payout"> · {{ handing.payout }}</template></p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field label="تاريخ التسليم" id="hd" :error="handForm.errors.date" required><input id="hd" v-model="handForm.date" type="date" :max="today" dir="ltr" class="field-input" /></Field>
                    <Field label="الطريقة" id="hm"><select id="hm" v-model="handForm.payment_method" class="field-input" @change="handForm.account_id = default_accounts[handForm.payment_method] ?? handForm.account_id"><option v-for="(lb, k) in methods" :key="k" :value="k">{{ lb }}</option></select></Field>
                    <Field label="صُرف من حساب" id="ha" :error="handForm.errors.account_id" required class="sm:col-span-2"><select id="ha" v-model="handForm.account_id" class="field-input"><option :value="null">—</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.currency }})</option></select></Field>
                    <Field :label="handForm.payment_method === 'cash' ? 'صورة القسيمة بعد توقيع الموظف' : 'صورة إيصال التحويل'" id="hp" :error="handForm.errors.proof || handForm.errors.file" required class="sm:col-span-2">
                        <input id="hp" type="file" accept="image/*,application/pdf" class="field-input" @input="handForm.proof = $event.target.files[0]" />
                    </Field>
                    <Field label="ملاحظة" id="hn" class="sm:col-span-2"><input id="hn" v-model="handForm.note" class="field-input" placeholder="مثل: رقم الحوالة" /></Field>
                </div>
                <p v-if="handForm.errors.line || handForm.errors.run" class="field-error mt-2">{{ handForm.errors.line || handForm.errors.run }}</p>
                <p class="mt-3 text-xs text-slate-500">يُغلق التسليم القسيمة: يُسجَّل مصروف معتمد («رواتب وأجور») ويُحفظ الإثبات عليه في المالية، وتُخصم أقساط السلف.</p>
            </template>
            <template #footer><Btn variant="secondary" @click="handing = null">تراجع</Btn><Btn :loading="handForm.processing" @click="hand"><HandCoins class="size-4" /> تم التسليم</Btn></template>
        </Modal>

        <Modal :model-value="!!undoFor" :title="`التراجع عن تسليم راتب ${undoFor?.user?.name ?? ''}`" @update:model-value="undoFor = null">
            <Field label="السبب" id="un" :error="undoForm.errors.note" required><textarea id="un" v-model="undoForm.note" rows="3" class="field-input" /></Field>
            <p class="mt-2 text-xs text-slate-500">يُلغى مصروفه في المالية (ويبقى الإثبات عليه للأرشيف) ويُزال خصم السلف.</p>
            <template #footer><Btn variant="secondary" @click="undoFor = null">تراجع</Btn><Btn variant="danger" :loading="undoForm.processing" @click="undo">تأكيد</Btn></template>
        </Modal>

        <Modal :model-value="!!noteFor" title="إعادة الكشف إلى مسودة" @update:model-value="noteFor = null">
            <Field label="السبب" id="nn" :error="noteForm.errors.note" required><textarea id="nn" v-model="noteForm.note" rows="3" class="field-input" /></Field>
            <template #footer><Btn variant="secondary" @click="noteFor = null">تراجع</Btn><Btn :loading="noteForm.processing" @click="sendNote">تأكيد</Btn></template>
        </Modal>
    </AppLayout>
</template>
