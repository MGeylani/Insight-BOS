<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';

const props = defineProps({ company: Object, quotes: Object, contracts: Object, invoices: Object, portal: Object, signatures: Object, security: Object });
const form = useForm({ ...props.company });
const qForm = useForm({ ...props.quotes });
const cForm = useForm({ ...props.contracts });
const iForm = useForm({ ...props.invoices });
const pForm = useForm({ ...props.portal });
const sForm = useForm({ ...props.signatures });
const secForm = useForm({ ...props.security });
const fields = [
    { key: 'name', label: 'الاسم التجاري', required: true },
    { key: 'legal_name', label: 'الاسم القانوني' },
    { key: 'email', label: 'البريد الإلكتروني', ltr: true },
    { key: 'phone', label: 'الهاتف', ltr: true },
    { key: 'website', label: 'الموقع الإلكتروني', ltr: true },
    { key: 'tax_number', label: 'الرقم الضريبي', ltr: true },
];
</script>

<template>
    <AppLayout title="بيانات الشركة">
        <PageHeader title="بيانات الشركة" subtitle="تظهر في الفواتير وعروض الأسعار والتقارير." />
        <form class="card grid gap-5 p-6 md:grid-cols-2" @submit.prevent="form.put('/settings/company', { preserveScroll: true })">
            <Field v-for="f in fields" :key="f.key" :label="f.label" :id="f.key" :error="form.errors[f.key]" :required="f.required">
                <input :id="f.key" v-model="form[f.key]" :dir="f.ltr ? 'ltr' : null" class="field-input" :class="{ 'text-start': f.ltr }" />
            </Field>
            <Field label="العنوان" id="address" :error="form.errors.address" class="md:col-span-2">
                <textarea id="address" v-model="form.address" rows="2" class="field-input" />
            </Field>
            <div class="md:col-span-2"><Btn type="submit" :loading="form.processing">حفظ</Btn></div>
        </form>

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">عروض الأسعار</h2>
        <form class="card grid gap-5 p-6 md:grid-cols-4" @submit.prevent="qForm.put('/settings/quote-defaults', { preserveScroll: true })">
            <Field label="مدة صلاحية العرض (يوم)" id="q-days" :error="qForm.errors.validity_days" required>
                <input id="q-days" v-model="qForm.validity_days" type="number" min="1" max="365" dir="ltr" class="field-input text-start" />
            </Field>
            <Field label="الشروط الافتراضية" id="q-terms" :error="qForm.errors.default_terms" hint="تُنسخ إلى كل عرض جديد ويمكن تعديلها فيه." class="md:col-span-4">
                <textarea id="q-terms" v-model="qForm.default_terms" rows="5" class="field-input" placeholder="مثال: دفعة مقدمة 50% عند الموافقة، والباقي عند التسليم." />
            </Field>
            <div class="md:col-span-4"><Btn type="submit" :loading="qForm.processing">حفظ</Btn></div>
        </form>

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">الفواتير</h2>
        <form class="card grid gap-5 p-6 md:grid-cols-4" @submit.prevent="iForm.put('/settings/invoice-defaults', { preserveScroll: true })">
            <Field label="مهلة السداد (يوم)" id="i-days" :error="iForm.errors.payment_days" hint="تاريخ الاستحقاق = الإصدار + المهلة، ما لم يُحدَّد غيره." required>
                <input id="i-days" v-model="iForm.payment_days" type="number" min="0" max="365" dir="ltr" class="field-input text-start" />
            </Field>
            <Field label="مسودات العقود الشهرية قبل (يوم)" id="i-lead" :error="iForm.errors.retainer_lead_days" hint="تُنشأ مسودة فاتورة لدفعة العقد الشهري قبل استحقاقها بهذا العدد." required>
                <input id="i-lead" v-model="iForm.retainer_lead_days" type="number" min="0" max="60" dir="ltr" class="field-input text-start" />
            </Field>
            <Field label="طريقة الدفع (تظهر في الفاتورة)" id="i-pay" :error="iForm.errors.payment_details" class="md:col-span-2">
                <textarea id="i-pay" v-model="iForm.payment_details" rows="4" class="field-input" placeholder="اسم البنك، رقم الحساب / IBAN، أو طرق الدفع المقبولة" />
            </Field>
            <Field label="الشروط الافتراضية" id="i-terms" :error="iForm.errors.default_terms" class="md:col-span-4">
                <textarea id="i-terms" v-model="iForm.default_terms" rows="3" class="field-input" />
            </Field>
            <div class="md:col-span-4"><Btn type="submit" :loading="iForm.processing">حفظ</Btn></div>
        </form>

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">العقود</h2>
        <form class="card grid gap-5 p-6 md:grid-cols-2" @submit.prevent="cForm.put('/settings/contract-defaults', { preserveScroll: true })">
            <Field label="الشروط الافتراضية لعقود المشاريع" id="c-project" :error="cForm.errors.terms_project" hint="تُنسخ إلى كل عقد جديد من هذا النوع ويمكن تعديلها فيه.">
                <textarea id="c-project" v-model="cForm.terms_project" rows="8" class="field-input" placeholder="مثال: يلتزم الطرف الثاني بتزويد الطرف الأول بالمواد اللازمة خلال 5 أيام عمل…" />
            </Field>
            <Field label="الشروط الافتراضية للعقود الشهرية" id="c-retainer" :error="cForm.errors.terms_retainer">
                <textarea id="c-retainer" v-model="cForm.terms_retainer" rows="8" class="field-input" placeholder="مثال: تشمل الرسوم عدد المنشورات المتفق عليه شهرياً، وما زاد يُحتسب بسعر الكتالوج…" />
            </Field>
            <div class="md:col-span-2"><Btn type="submit" :loading="cForm.processing">حفظ</Btn></div>
        </form>

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">بوابة العميل</h2>
        <form class="card grid gap-5 p-6 md:grid-cols-3" @submit.prevent="pForm.put('/settings/portal', { preserveScroll: true })">
            <div><Toggle v-model="pForm.show_finance" label="إظهار الفواتير والرصيد وكشف الحساب" /></div>
            <div><Toggle v-model="pForm.auto_deliver" label="نقل مهمة مشروع إلى «بانتظار العميل» يرسل ملفات آخر تعليق فيها للبوابة" /></div>
            <Field label="صلاحية رابط المراجعة (يوم)" id="p-days" :error="pForm.errors.link_days">
                <input id="p-days" v-model="pForm.link_days" type="number" min="1" max="90" dir="ltr" class="field-input text-start" />
            </Field>
            <div class="md:col-span-3"><Btn type="submit" :loading="pForm.processing">حفظ</Btn></div>
        </form>

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">التوقيع الرقمي للوثائق المالية</h2>
        <form class="card grid gap-4 p-6" @submit.prevent="sForm.put('/settings/signatures', { preserveScroll: true })">
            <p class="text-sm leading-relaxed text-slate-600">
                كل فاتورة صادرة وسند قبض أو صرف وقسيمة راتب تُطبع وعليها «وثيقة موقّعة رقمياً» ورمز تحقق. التحقق من «التحقق من وثيقة» لمدير النظام ولمن يملك صلاحية «المالية ← التحقق من الوثائق الموقّعة» (والقسائم تحتاج معها «صرف الرواتب»).
            </p>
            <Toggle v-model="sForm.public_verify" label="التحقق العام: طباعة رمز QR والبصمة وطريقة التحقق، والسماح لأصحاب العلاقة بالتحقق (العميل من بوابته، المتعاقد، الموظف لعهدته وتعويضه)" />
            <p class="text-xs text-slate-500">فعّله بعد إطلاق النظام على الدومين النهائي: الوثائق المطبوعة قبله لا تحمل رمز QR.</p>
            <div><Btn type="submit" :loading="sForm.processing">حفظ</Btn></div>
        </form>

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">الأمان</h2>
        <form class="card grid gap-4 p-6" @submit.prevent="secForm.put('/settings/security', { preserveScroll: true })">
            <Toggle v-model="secForm.two_factor_managers" label="إلزام مدير النظام والمدراء بالتحقق بخطوتين عند الدخول" />
            <p class="text-xs leading-relaxed text-slate-500">
                «المدراء» = كل من يملك صلاحية إدارة المستخدمين أو الإعدادات أو التخزين، أو تعديل المالية أو إلغائها أو اعتمادها، أو إعداد الرواتب أو اعتمادها أو صرفها.
                من لم يفعّله منهم يُطلب منه ذلك عند دخوله التالي قبل أي صفحة أخرى. بقية الفريق يستطيعون تفعيله اختيارياً من «حسابي».
            </p>
            <div><Btn type="submit" :loading="secForm.processing">حفظ</Btn></div>
        </form>
    </AppLayout>
</template>
