<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Settings2, PieChart } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { formatDate } from '@/lib/format';
import { money, monthLabel } from '@/lib/crm';
import { payrollTone } from '@/lib/hr';

const props = defineProps({ runs: Array, months: Array, statuses: Object, settings: Object, accounts: Array, categories: Array, can: Object });

const creating = ref(false);
const form = useForm({ month: props.months[0] ?? '' });
const create = () => form.post('/hr/payroll', { onSuccess: () => (creating.value = false) });

const editing = ref(false);
const s = useForm({ ...props.settings });
const saveSettings = () => s.put('/hr/payroll-settings', { preserveScroll: true, onSuccess: () => (editing.value = false) });
const switches = [
    ['deduct_absence', 'خصم الغياب بلا إذن', 'يوم عمل مضى بلا حضور ولا إجازة معتمدة، بأجر اليوم (الراتب ÷ 30).'],
    ['deduct_unpaid_leave', 'خصم الإجازة بدون أجر', 'أيام العمل في إجازة معتمدة من نوع غير مدفوع. العطلة بين يومين غير مدفوعين تُحتسب أيضاً.'],
    ['deduct_lateness', 'خصم التأخير', 'دقائق التأخير في الوصول والخروج المبكر بأجر الدقيقة. إن كان «خصم التأخير من رصيد الإذن» مفعّلاً في إعدادات الدوام، يُعفى ما يغطيه رصيد الشهر.'],
    ['advance_requests', 'السماح للموظفين بطلب سلفة', 'معطّل: المالية تسجّل السلف لأي موظف من «السلف والعهد».'],
    ['email_payslips', 'إرسال القسائم بالبريد عند الصرف', 'كل موظف تصله قسيمته PDF. تبقى في «حضوري وإجازاتي ← قسائمي» في كل حال، ويمكن الإرسال يدوياً من صفحة الكشف.'],
];
const accountName = (id) => props.accounts.find((a) => a.id === id)?.name ?? '—';
</script>

<template>
    <AppLayout title="الرواتب">
        <PageHeader title="الرواتب" subtitle="كشف شهري بالدولار يُصرف بداية الشهر التالي: مسودة ← اعتماد ← صرف، ويُسجَّل مصروفاً في المالية تلقائياً.">
            <template #actions>
                <Btn href="/hr/payroll/report" variant="secondary"><PieChart class="size-4" /> تقرير التكلفة</Btn>
                <Btn v-if="can.settings" variant="secondary" @click="editing = true"><Settings2 class="size-4" /> الإعدادات</Btn>
                <Btn v-if="can.prepare && months.length" @click="creating = true"><Plus class="size-4" /> إعداد كشف</Btn>
            </template>
        </PageHeader>
        <HrTabs />

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table v-if="runs.length" class="tbl">
                    <thead><tr><th>الشهر</th><th>الحالة</th><th>الموظفون</th><th>المستحقات</th><th>الخصومات</th><th>الصافي</th><th>الصرف</th></tr></thead>
                    <tbody>
                        <tr v-for="r in runs" :key="r.id" class="cursor-pointer" @click="router.visit(`/hr/payroll/${r.month}`)">
                            <td class="font-semibold text-navy">{{ monthLabel(r.month) }}</td>
                            <td><Badge :tone="payrollTone[r.status]">{{ statuses[r.status] }}</Badge></td>
                            <td class="num">{{ r.people }}</td>
                            <td class="num">{{ money(r.earnings) }}</td>
                            <td class="num text-red-700">{{ r.deductions ? money(r.deductions) : '—' }}</td>
                            <td class="num font-semibold">{{ money(r.net) }}</td>
                            <td class="whitespace-nowrap text-slate-600">{{ r.paid_on ? formatDate(r.paid_on) : `مقرر ${formatDate(r.pay_date)}` }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا كشوف بعد" text="أعدّ كشف الشهر: يحسب النظام الراتب والبدلات والعمولة والخصومات وأقساط السلف لكل موظف براتب شهري." />
            </div>
        </div>

        <div v-if="can.settings" class="card mt-6 p-5 text-sm">
            <h3 class="mb-3 font-semibold text-navy">الإعدادات الحالية</h3>
            <div class="flex flex-wrap gap-2">
                <Badge v-for="[k, l] in switches" :key="k" :tone="settings[k] ? 'green' : 'slate'">{{ l }}: {{ settings[k] ? 'مفعّل' : 'معطّل' }}</Badge>
            </div>
            <p class="mt-3 text-slate-500">الصرف الافتراضي: التحويل من «{{ accountName(settings.transfer_account_id) }}»، والنقد من «{{ accountName(settings.cash_account_id) }}».</p>
        </div>

        <Modal v-model="creating" title="إعداد كشف رواتب">
            <Field label="الشهر" id="m" :error="form.errors.period || form.errors.month">
                <select id="m" v-model="form.month" class="field-input"><option v-for="m in months" :key="m" :value="m">{{ monthLabel(m) }}</option></select>
            </Field>
            <p class="mt-3 text-xs text-slate-500">يشمل كل موظف براتب شهري في ملفه كان على رأس العمل في الشهر (المتعاقدون خارج الكشف). يمكن إعادة الحساب ما دام مسودة.</p>
            <template #footer><Btn variant="secondary" @click="creating = false">تراجع</Btn><Btn :loading="form.processing" @click="create">إعداد</Btn></template>
        </Modal>

        <Modal v-model="editing" title="إعدادات الرواتب" wide>
            <div class="space-y-4">
                <div v-for="[k, l, hint] in switches" :key="k" class="flex items-start justify-between gap-4 rounded-xl border border-slate-200 p-3">
                    <div><p class="text-sm font-medium">{{ l }}</p><p class="mt-0.5 text-xs text-slate-500">{{ hint }}</p></div>
                    <Toggle v-model="s[k]" />
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <Field label="صرف التحويلات من" id="ta"><select id="ta" v-model="s.transfer_account_id" class="field-input"><option :value="null">—</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.currency }})</option></select></Field>
                    <Field label="صرف النقد من" id="ca"><select id="ca" v-model="s.cash_account_id" class="field-input"><option :value="null">—</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.currency }})</option></select></Field>
                    <Field label="تصنيف المصروف" id="ec" hint="فارغ = «رواتب وأجور»"><select id="ec" v-model="s.expense_category_id" class="field-input"><option :value="null">—</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></Field>
                </div>
                <p class="text-xs text-slate-500">لا تأمين ولا ضريبة على الرواتب. العمل الإضافي مؤجل حتى اختبار نظام الدوام.</p>
            </div>
            <template #footer><Btn variant="secondary" @click="editing = false">تراجع</Btn><Btn :loading="s.processing" @click="saveSettings">حفظ</Btn></template>
        </Modal>
    </AppLayout>
</template>
