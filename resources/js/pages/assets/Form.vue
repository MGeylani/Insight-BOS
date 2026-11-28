<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';

const props = defineProps({ asset: Object, categories: Array, vendors: Array, currencies: Array, vocab: Object });
const a = props.asset ?? {};
const editing = computed(() => Boolean(props.asset));
const form = useForm({
    name: a.name ?? '', asset_category_id: a.asset_category_id ?? '', brand: a.brand ?? '', model: a.model ?? '', serial: a.serial ?? '',
    purchase_date: a.purchase_date ?? '', cost: a.cost ?? '', currency: a.currency ?? 'USD', useful_life_months: a.useful_life_months ?? '',
    vendor_id: a.vendor_id ?? '', condition: a.condition ?? 'new', location: a.location ?? '', warranty_provider: a.warranty_provider ?? '',
    warranty_expires_at: a.warranty_expires_at ?? '', notes: a.notes ?? '',
});
const catLife = computed(() => props.categories.find((c) => c.id === form.asset_category_id)?.useful_life_months);
const today = new Date().toISOString().slice(0, 10);
function submit() {
    form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' && k !== 'cost' ? null : v])));
    editing.value ? form.put(`/assets/${a.id}`) : form.post('/assets');
}
</script>

<template>
    <AppLayout :title="editing ? 'تعديل أصل' : 'أصل جديد'">
        <PageHeader :title="editing ? `تعديل ${a.tag}` : 'أصل جديد'" :subtitle="editing ? a.name : 'يُمنح رمزاً تلقائياً (AST-…) يُطبع على ملصق الـ QR.'" />
        <form class="space-y-6" @submit.prevent="submit">
            <div class="card p-6">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label="الاسم" id="n" :error="form.errors.name" required class="lg:col-span-2"><input id="n" v-model="form.name" placeholder="كاميرا Sony A7 IV" class="field-input" /></Field>
                    <Field label="الفئة" id="c"><select id="c" v-model="form.asset_category_id" class="field-input"><option value="">—</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></Field>
                    <Field label="العلامة التجارية" id="b"><input id="b" v-model="form.brand" class="field-input" /></Field>
                    <Field label="الطراز" id="m"><input id="m" v-model="form.model" class="field-input" /></Field>
                    <Field label="الرقم التسلسلي" id="s"><input id="s" v-model="form.serial" dir="ltr" class="field-input" /></Field>
                    <Field label="الحالة الفنية" id="cd"><select id="cd" v-model="form.condition" class="field-input"><option v-for="(l, k) in vocab.conditions" :key="k" :value="k">{{ l }}</option></select></Field>
                    <Field label="مكان الحفظ" id="l" hint="عند عدم وجوده في عهدة أحد"><input id="l" v-model="form.location" placeholder="خزانة المعدات" class="field-input" /></Field>
                </div>
            </div>
            <div class="card p-6">
                <h2 class="mb-4 font-semibold text-navy">الشراء والإهلاك</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Field label="تاريخ الشراء" id="pd" :error="form.errors.purchase_date"><input id="pd" v-model="form.purchase_date" type="date" :max="today" class="field-input" /></Field>
                    <Field label="التكلفة" id="co" :error="form.errors.cost" required><input id="co" v-model="form.cost" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                    <Field label="العملة" id="cu" :error="form.errors.currency"><select id="cu" v-model="form.currency" class="field-input"><option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></select></Field>
                    <Field label="المورد" id="v"><select id="v" v-model="form.vendor_id" class="field-input"><option value="">—</option><option v-for="v in vendors" :key="v.id" :value="v.id">{{ v.name }}</option></select></Field>
                    <Field label="العمر الإنتاجي (شهر)" id="ul" :hint="catLife ? `فارغ = عمر الفئة (${catLife} شهراً)` : 'فارغ = بلا إهلاك'"><input id="ul" v-model="form.useful_life_months" type="number" min="1" class="field-input" /></Field>
                    <Field label="مزود الضمان" id="wp"><input id="wp" v-model="form.warranty_provider" class="field-input" /></Field>
                    <Field label="انتهاء الضمان" id="we"><input id="we" v-model="form.warranty_expires_at" type="date" class="field-input" /></Field>
                </div>
            </div>
            <div class="card p-6"><Field label="ملاحظات" id="nt"><textarea id="nt" v-model="form.notes" rows="3" class="field-input" placeholder="الملحقات المرفقة (بطاريات، شاحن، حقيبة…)" /></Field></div>
            <div class="flex justify-end gap-3">
                <Btn variant="secondary" :href="editing ? `/assets/${a.id}` : '/assets'">تراجع</Btn>
                <Btn type="submit" :loading="form.processing">{{ editing ? 'حفظ' : 'تسجيل الأصل' }}</Btn>
            </div>
        </form>
    </AppLayout>
</template>
