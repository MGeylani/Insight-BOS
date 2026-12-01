<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';

const props = defineProps({ employee: Object, departments: Array, people: Array, currencies: Array, vocab: Object, can: Object, vendors: { type: Array, default: () => [] } });
const e = props.employee ?? {};
const editing = computed(() => Boolean(props.employee));

// What the system uses when «hourly cost» is left empty (USD salaries; other currencies are converted on the server).
const autoHourly = computed(() => {
    const m = (+form.base_salary || 0) + (+form.allowances || 0);
    return m > 0 && (form.pay_currency ?? 'USD') === 'USD' && (form.pay_type ?? 'monthly') === 'monthly' ? `تلقائي: ${(m / 176).toFixed(2)}` : 'تلقائي';
});
const form = useForm({
    name: e.name ?? '', email: e.email ?? '', phone: e.phone ?? '',
    can_login: true, onboarding: true,
    job_title: e.job_title ?? '', department_id: e.department_id ?? '', manager_id: e.manager_id ?? '',
    employment_type: e.employment_type ?? 'full_time', hire_date: e.hire_date ?? '', work_location: e.work_location ?? '',
    personal_email: e.personal_email ?? '', address: e.address ?? '', emergency_name: e.emergency_name ?? '', emergency_phone: e.emergency_phone ?? '',
    skills: e.skills ?? [], notes: e.notes ?? '',
    own_days: e.own_days ?? false, work_days: e.work_days ?? [0, 1, 2, 3, 4], capacity_hours: e.capacity_hours ?? 8,
    work_days_from: e.work_days_from ?? '', vendor_id: e.vendor_id ?? '',
    ...(props.can.salary ? {
        pay_type: e.pay_type ?? 'monthly', base_salary: e.base_salary ?? '', allowances: e.allowances ?? '',
        pay_currency: e.pay_currency ?? 'USD', hourly_cost: e.hourly_cost ?? '',
        commission_rate: e.commission_rate ?? '', pay_method: e.pay_method ?? 'transfer', bank_name: e.bank_name ?? '', bank_account: e.bank_account ?? '', ewallet: e.ewallet ?? '',
    } : {}),
});
const skillsText = ref((e.skills ?? []).join('، '));
// Staff are on a monthly salary; hourly or per-task pay is for contractors only.
watch(() => form.employment_type, (t) => { if (t !== 'freelancer') form.pay_type = 'monthly'; });
const salaryLabel = computed(() => ({ monthly: 'الراتب الأساسي الشهري', hourly: 'أجر الساعة', per_task: 'أجر المهمة' })[form.pay_type] ?? 'الأجر');

function submit() {
    form.transform((d) => ({
        ...d,
        skills: skillsText.value.split(/[،,]/).map((s) => s.trim()).filter(Boolean),
        department_id: d.department_id || null, manager_id: d.manager_id || null, vendor_id: d.vendor_id || null, work_days_from: d.work_days_from || null,
        ...(props.can.salary ? { base_salary: d.base_salary === '' ? null : d.base_salary, allowances: d.allowances === '' ? null : d.allowances, hourly_cost: d.hourly_cost === '' ? null : d.hourly_cost,
            commission_rate: d.commission_rate === '' ? null : d.commission_rate } : {}),
    }));
    editing.value ? form.put(`/hr/employees/${e.id}`) : form.post('/hr/employees');
}
</script>

<template>
    <AppLayout :title="editing ? 'تعديل ملف موظف' : 'موظف جديد'">
        <PageHeader :title="editing ? `تعديل ملف ${e.name}` : 'موظف جديد'" :subtitle="editing ? e.employee_no : 'يُنشأ له حساب في النظام بلا صلاحيات؛ تمنحها من «المستخدمون».'" />

        <form class="space-y-6" @submit.prevent="submit">
            <div class="card p-6">
                <h2 class="mb-4 font-semibold text-navy">البيانات الأساسية</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label="الاسم الكامل" id="name" :error="form.errors.name" required><input id="name" v-model="form.name" class="field-input" /></Field>
                    <Field label="البريد (للدخول)" id="email" :error="form.errors.email" required><input id="email" v-model="form.email" type="email" dir="ltr" class="field-input" /></Field>
                    <Field label="الهاتف" id="phone" :error="form.errors.phone"><input id="phone" v-model="form.phone" dir="ltr" class="field-input" /></Field>
                    <Field label="المسمى الوظيفي" id="jt" hint="معلومة فقط، لا تمنح أي صلاحية" :error="form.errors.job_title"><input id="jt" v-model="form.job_title" class="field-input" /></Field>
                    <Field label="القسم" id="dep" :error="form.errors.department_id">
                        <select id="dep" v-model="form.department_id" class="field-input"><option value="">—</option><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option></select>
                    </Field>
                    <Field label="المدير المباشر" id="mgr" :error="form.errors.manager_id">
                        <select id="mgr" v-model="form.manager_id" class="field-input"><option value="">—</option><option v-for="p in people.filter((p) => p.id !== e.user_id)" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                    </Field>
                    <Field label="نوع التوظيف" id="type"><select id="type" v-model="form.employment_type" class="field-input"><option v-for="(l, k) in vocab.types" :key="k" :value="k">{{ l }}</option></select></Field>
                    <Field v-if="form.employment_type === 'freelancer'" label="المورد في المالية" id="vend" :error="form.errors.vendor_id" hint="المتعاقد يُدفع له كمورد، ولا حضور ولا إجازات ولا تأخير له.">
                        <select id="vend" v-model="form.vendor_id" class="field-input"><option value="">—</option><option v-for="v in vendors" :key="v.id" :value="v.id">{{ v.name }}</option></select>
                    </Field>
                    <Field label="تاريخ المباشرة" id="hd" :error="form.errors.hire_date"><input id="hd" v-model="form.hire_date" type="date" class="field-input" /></Field>
                    <Field label="مكان العمل" id="loc" hint="المكتب، عن بعد، مدينة…"><input id="loc" v-model="form.work_location" class="field-input" /></Field>
                    <Field label="المهارات" id="sk" hint="افصل بينها بفاصلة" class="sm:col-span-2 lg:col-span-3"><input id="sk" v-model="skillsText" placeholder="مونتاج، تصوير، موشن، كتابة محتوى" class="field-input" /></Field>
                </div>
                <div v-if="!editing" class="mt-5 flex flex-wrap gap-6 border-t border-slate-100 pt-4">
                    <Toggle v-model="form.can_login" label="يدخل إلى النظام" />
                    <Toggle v-model="form.onboarding" label="إنشاء قائمة التهيئة" />
                </div>
            </div>

            <div class="card p-6">
                <h2 class="mb-1 font-semibold text-navy">الدوام</h2>
                <p class="mb-4 text-xs text-slate-500">افتراضياً يتبع جدول الشركة (الموارد البشرية ← الإعدادات). فعّل الأيام الخاصة لدوام جزئي أو مختلف.</p>
                <div class="flex flex-wrap items-center gap-6">
                    <Toggle v-model="form.own_days" label="أيام دوام خاصة" />
                    <Field label="ساعات العمل اليومية (لضغط العمل)" id="ch" :error="form.errors.capacity_hours"><input id="ch" v-model="form.capacity_hours" type="number" step="0.5" min="0" max="24" class="field-input w-28" /></Field>
                </div>
                <Field v-if="editing" label="يسري تغيير الأيام من" id="wdf" class="mt-3 max-w-xs" :error="form.errors.work_days_from" hint="الأيام السابقة لهذا التاريخ تبقى على ما كانت عليه (للحضور والتأخير والغياب).">
                    <input id="wdf" v-model="form.work_days_from" type="date" class="field-input" />
                </Field>
                <div v-if="form.own_days" class="mt-3 flex flex-wrap gap-2">
                    <label v-for="(n, i) in ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت']" :key="i" class="flex cursor-pointer items-center rounded-lg border px-2.5 py-1.5 text-sm" :class="form.work_days.includes(i) ? 'border-brand text-navy' : 'border-slate-200 text-slate-400'">
                        <input v-model="form.work_days" type="checkbox" :value="i" class="hidden" />{{ n }}
                    </label>
                </div>
            </div>

            <div class="card p-6">
                <h2 class="mb-4 font-semibold text-navy">التواصل والطوارئ</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label="البريد الشخصي" id="pe" :error="form.errors.personal_email"><input id="pe" v-model="form.personal_email" type="email" dir="ltr" class="field-input" /></Field>
                    <Field label="العنوان" id="ad" class="lg:col-span-2"><input id="ad" v-model="form.address" class="field-input" /></Field>
                    <Field label="جهة الطوارئ" id="en"><input id="en" v-model="form.emergency_name" class="field-input" /></Field>
                    <Field label="هاتف الطوارئ" id="ep"><input id="ep" v-model="form.emergency_phone" dir="ltr" class="field-input" /></Field>
                    <Field label="ملاحظات" id="nt" class="sm:col-span-2 lg:col-span-3"><textarea id="nt" v-model="form.notes" rows="3" class="field-input" /></Field>
                </div>
            </div>

            <div v-if="can.salary" class="card p-6">
                <h2 class="mb-1 font-semibold text-navy">الأجر والتكلفة</h2>
                <p class="mb-4 text-xs text-slate-500">يراه من يملك «عرض الرواتب والتكلفة» فقط. تكلفة الساعة تُستخدم في ربحية المشاريع.</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Field label="طريقة الأجر" id="pt" :error="form.errors.pay_type" :hint="form.employment_type === 'freelancer' ? '' : 'الموظف براتب شهري؛ الأجر بالساعة أو بالمهمة للمستقل (متعاقد).'"><select id="pt" v-model="form.pay_type" class="field-input" :disabled="form.employment_type !== 'freelancer'"><option v-for="(l, k) in vocab.pay_types" :key="k" :value="k">{{ l }}</option></select></Field>
                    <Field :label="salaryLabel" id="bs" :error="form.errors.base_salary"><input id="bs" v-model="form.base_salary" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                    <Field label="البدلات الشهرية" id="al" :error="form.errors.allowances"><input id="al" v-model="form.allowances" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                    <Field label="العملة" id="cur"><select id="cur" v-model="form.pay_currency" class="field-input"><option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></select></Field>
                    <Field label="تكلفة الساعة (USD)" id="hc" :error="form.errors.hourly_cost" hint="للربحية. فارغ = تلقائياً (الأساسي + البدلات) ÷ 22 ÷ 8"><input id="hc" v-model="form.hourly_cost" type="number" step="0.01" min="0" dir="ltr" class="field-input" :placeholder="autoHourly" /></Field>
                    <Field label="عمولة المبيعات %" id="cr" :error="form.errors.commission_rate" hint="من المحصَّل فعلاً من عملائه وعقوده"><input id="cr" v-model="form.commission_rate" type="number" step="0.01" min="0" max="100" dir="ltr" class="field-input" /></Field>
                </div>
                <h3 class="mb-3 mt-6 text-sm font-semibold text-navy">صرف الراتب</h3>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Field label="الطريقة المعتادة" id="pm" hint="تُغيَّر في كل كشف عند الحاجة"><select id="pm" v-model="form.pay_method" class="field-input"><option v-for="(l, k) in vocab.payment_methods" :key="k" :value="k">{{ l }}</option></select></Field>
                    <Field label="البنك" id="bn" :error="form.errors.bank_name"><input id="bn" v-model="form.bank_name" class="field-input" /></Field>
                    <Field label="رقم الحساب / IBAN" id="ba" :error="form.errors.bank_account"><input id="ba" v-model="form.bank_account" dir="ltr" class="field-input" /></Field>
                    <Field label="المحفظة الإلكترونية" id="ew" :error="form.errors.ewallet" hint="مثل: Papara 1234…"><input id="ew" v-model="form.ewallet" dir="ltr" class="field-input" /></Field>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <Btn variant="secondary" :href="editing ? `/hr/employees/${e.id}` : '/hr/employees'">تراجع</Btn>
                <Btn type="submit" :loading="form.processing">{{ editing ? 'حفظ' : 'إضافة الموظف' }}</Btn>
            </div>
        </form>
    </AppLayout>
</template>
