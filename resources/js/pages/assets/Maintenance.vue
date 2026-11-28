<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Check, Repeat } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import EmptyState from '@/components/EmptyState.vue';
import AssetTabs from '@/components/assets/AssetTabs.vue';
import { money } from '@/lib/hr';

const props = defineProps({ status: String, rows: Array, assets: Array, vendors: Array, currencies: Array, types: Object, can: Object });
const keep = { preserveScroll: true, preserveState: true };
const preset = Number(new URLSearchParams(window.location.search).get('asset')) || '';
const open = ref(Boolean(preset) && props.can.manage);
const form = useForm({ asset_id: preset, type: 'preventive', title: '', vendor_id: '', scheduled_on: new Date().toISOString().slice(0, 10), currency: 'USD', interval_months: '', notes: '' });
const save = () => form.transform((d) => ({ ...d, vendor_id: d.vendor_id || null, interval_months: d.interval_months || null })).post('/assets/maintenance', { ...keep, onSuccess: () => { open.value = false; form.reset('title', 'notes'); } });
const doing = ref(null);
const done = useForm({ done_on: new Date().toISOString().slice(0, 10), cost: '', notes: '' });
const complete = () => done.transform((d) => ({ ...d, cost: d.cost === '' ? null : d.cost })).post(`/assets/maintenance/${doing.value.id}/complete`, { ...keep, onSuccess: () => { doing.value = null; done.reset(); } });
const cancel = (m) => confirm('إلغاء هذه الصيانة؟') && router.post(`/assets/maintenance/${m.id}/cancel`, {}, keep);
const tabs = { scheduled: 'المجدولة', done: 'المنجزة', cancelled: 'الملغاة', all: 'الكل' };
</script>

<template>
    <AppLayout title="الصيانة">
        <PageHeader title="الأصول والعهد" subtitle="الصيانة الدورية والإصلاحات، وتكلفتها، مع تذكير قبل الموعد.">
            <template #actions><Btn v-if="can.manage" @click="open = true"><Plus class="size-4" /> صيانة</Btn></template>
        </PageHeader>
        <AssetTabs />

        <div class="card overflow-hidden">
            <div class="flex gap-1 border-b border-slate-100 p-3">
                <button v-for="(l, k) in tabs" :key="k" type="button" class="rounded-lg px-3 py-1.5 text-sm" :class="status === k ? 'bg-navy text-white' : 'text-slate-600 hover:bg-slate-100'" @click="router.get('/assets/maintenance', { status: k })">{{ l }}</button>
            </div>
            <div class="overflow-x-auto">
                <table v-if="rows.length" class="tbl">
                    <thead><tr><th>الأصل</th><th>الصيانة</th><th>المورد</th><th>الموعد</th><th>التكلفة</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="m in rows" :key="m.id">
                            <td><a :href="`/assets/${m.asset_id}`" class="font-medium text-navy hover:underline">{{ m.asset }}</a></td>
                            <td>{{ m.title }} <span class="text-xs text-slate-500">· {{ types[m.type] }}</span> <Repeat v-if="m.interval_months" class="inline size-3.5 text-slate-400" :title="`كل ${m.interval_months} شهر`" /></td>
                            <td class="text-slate-600">{{ m.vendor || '—' }}</td>
                            <td class="num whitespace-nowrap">
                                <template v-if="m.done_on">{{ m.done_on }}</template>
                                <template v-else>{{ m.scheduled_on }} <Badge v-if="m.overdue" tone="red">متأخرة</Badge></template>
                            </td>
                            <td class="num">{{ m.cost !== null ? money(m.cost, m.currency) : '—' }}</td>
                            <td class="whitespace-nowrap">
                                <template v-if="can.manage && m.status === 'scheduled'">
                                    <Btn size="sm" @click="doing = m"><Check class="size-3.5" /> تمّت</Btn>
                                    <button type="button" class="ms-2 text-xs text-slate-500 hover:text-red-600" @click="cancel(m)">إلغاء</button>
                                </template>
                                <Badge v-else-if="m.status === 'cancelled'" tone="slate">ملغاة</Badge>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا شيء هنا" text="جدول تنظيف الحساسات ومعايرة العدسات وفحص البطاريات دورياً." />
            </div>
        </div>

        <Modal v-model="open" title="جدولة صيانة">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الأصل" id="ma" :error="form.errors.asset_id" class="sm:col-span-2"><select id="ma" v-model="form.asset_id" class="field-input"><option value="">—</option><option v-for="a in assets" :key="a.id" :value="a.id">{{ a.tag }} · {{ a.name }}</option></select></Field>
                <Field label="العنوان" id="mt" :error="form.errors.title" class="sm:col-span-2"><input id="mt" v-model="form.title" placeholder="تنظيف الحساس" class="field-input" /></Field>
                <Field label="النوع" id="my"><select id="my" v-model="form.type" class="field-input"><option v-for="(l, k) in types" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field label="الموعد" id="ms" :error="form.errors.scheduled_on"><input id="ms" v-model="form.scheduled_on" type="date" class="field-input" /></Field>
                <Field label="المورد" id="mv"><select id="mv" v-model="form.vendor_id" class="field-input"><option value="">—</option><option v-for="v in vendors" :key="v.id" :value="v.id">{{ v.name }}</option></select></Field>
                <Field label="العملة" id="mc"><select id="mc" v-model="form.currency" class="field-input"><option v-for="c in currencies" :key="c" :value="c">{{ c }}</option></select></Field>
                <Field label="تتكرر كل (شهر)" id="mi" hint="فارغ = مرة واحدة"><input id="mi" v-model="form.interval_months" type="number" min="1" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="open = false">تراجع</Btn><Btn :loading="form.processing" @click="save">حفظ</Btn></template>
        </Modal>

        <Modal :model-value="!!doing" :title="`تمّت: ${doing?.title ?? ''}`" @update:model-value="doing = null">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="تاريخ الإنجاز" id="dd" :error="done.errors.done_on"><input id="dd" v-model="done.done_on" type="date" class="field-input" /></Field>
                <Field :label="`التكلفة (${doing?.currency})`" id="dc"><input id="dc" v-model="done.cost" type="number" step="0.01" min="0" class="field-input" /></Field>
                <Field label="ملاحظات" id="dn" class="sm:col-span-2"><textarea id="dn" v-model="done.notes" rows="2" class="field-input" /></Field>
            </div>
            <p v-if="doing?.interval_months" class="mt-3 text-xs text-slate-500">تُجدول الصيانة القادمة تلقائياً بعد {{ doing.interval_months }} شهر.</p>
            <template #footer><Btn variant="secondary" @click="doing = null">تراجع</Btn><Btn :loading="done.processing" @click="complete">حفظ</Btn></template>
        </Modal>
    </AppLayout>
</template>
