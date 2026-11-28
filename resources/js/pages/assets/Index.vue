<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Search, Printer, ScanLine, Tags, Pencil, Trash2, ShieldAlert } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import EmptyState from '@/components/EmptyState.vue';
import AssetTabs from '@/components/assets/AssetTabs.vue';
import { usd } from '@/lib/crm';
import { assetTone, conditionTone } from '@/lib/hr';

const props = defineProps({ assets: Array, summary: Object, categories: Array, people: Array, filters: Object, vocab: Object, can: Object });
const f = reactive({ search: props.filters.search ?? '', category: props.filters.category ?? '', status: props.filters.status ?? 'active', holder: props.filters.holder ?? '' });
let t;
watch(f, () => {
    clearTimeout(t);
    t = setTimeout(() => router.get('/assets', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true }), 250);
});
const selected = ref([]);
const allSelected = computed({ get: () => props.assets.length > 0 && selected.value.length === props.assets.length, set: (v) => (selected.value = v ? props.assets.map((a) => a.id) : []) });
const printLabels = () => window.open('/assets/labels?' + selected.value.map((id) => `ids[]=${id}`).join('&'), '_blank');

const catOpen = ref(false);
const cat = useForm({ id: null, name: '', useful_life_months: '', salvage_percent: 0 });
const editCat = (c = null) => { cat.clearErrors(); Object.assign(cat, c ? { id: c.id, name: c.name, useful_life_months: c.useful_life_months ?? '', salvage_percent: c.salvage_percent } : { id: null, name: '', useful_life_months: '', salvage_percent: 0 }); };
const saveCat = () => {
    cat.transform((d) => ({ ...d, useful_life_months: d.useful_life_months || null }));
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => editCat() };
    cat.id ? cat.put(`/assets/categories/${cat.id}`, done) : cat.post('/assets/categories', done);
};
const removeCat = (c) => confirm(`حذف الفئة «${c.name}»؟`) && router.delete(`/assets/categories/${c.id}`, { preserveScroll: true, preserveState: true });
</script>

<template>
    <AppLayout title="الأصول">
        <PageHeader title="الأصول والعهد" subtitle="المعدات والأجهزة برمز وملصق QR، من يحملها، وقيمتها الدفترية.">
            <template #actions>
                <Btn variant="secondary" href="/assets/scan"><ScanLine class="size-4" /> مسح QR</Btn>
                <Btn v-if="can.categories" variant="secondary" @click="catOpen = true; editCat()"><Tags class="size-4" /> الفئات</Btn>
                <Btn v-if="can.create" href="/assets/create"><Plus class="size-4" /> أصل</Btn>
            </template>
        </PageHeader>
        <AssetTabs />

        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="card p-5"><p class="text-xs text-slate-500">الأصول</p><p class="num mt-1 text-2xl font-bold text-navy">{{ summary.count }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">في عهدة / صيانة</p><p class="num mt-1 text-2xl font-bold text-navy">{{ summary.assigned }} / {{ summary.maintenance }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">تكلفة الشراء</p><p class="num mt-1 text-2xl font-bold text-navy">{{ usd(summary.cost_usd) }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">القيمة الدفترية</p><p class="num mt-1 text-2xl font-bold text-brand">{{ usd(summary.book_usd) }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">ضمان ينتهي قريباً</p><p class="num mt-1 text-2xl font-bold" :class="summary.warranty_soon ? 'text-amber-600' : 'text-slate-400'">{{ summary.warranty_soon }}</p></div>
        </div>

        <div class="card overflow-hidden">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                <div class="relative w-full max-w-xs"><Search class="absolute inset-y-0 start-3 my-auto size-4 text-slate-400" /><input v-model="f.search" type="search" placeholder="الاسم، الرمز، الرقم التسلسلي" class="field-input ps-9" /></div>
                <select v-model="f.category" class="field-input w-auto"><option value="">كل الفئات</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                <select v-model="f.status" class="field-input w-auto"><option value="active">الحالية</option><option v-for="(l, k) in vocab.statuses" :key="k" :value="k">{{ l }}</option><option value="all">الكل</option></select>
                <select v-model="f.holder" class="field-input w-auto"><option value="">كل الحاملين</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                <Btn v-if="selected.length" size="sm" variant="secondary" class="ms-auto" @click="printLabels"><Printer class="size-3.5" /> طباعة {{ selected.length }} ملصق</Btn>
            </div>
            <div class="overflow-x-auto">
                <table v-if="assets.length" class="tbl">
                    <thead><tr><th class="w-8"><input v-model="allSelected" type="checkbox" class="rounded border-slate-300" /></th><th>الرمز</th><th>الأصل</th><th>الفئة</th><th>الحالة</th><th>في عهدة</th><th>الحالة الفنية</th><th>القيمة الدفترية</th></tr></thead>
                    <tbody>
                        <tr v-for="a in assets" :key="a.id" class="cursor-pointer" @click="router.visit(`/assets/${a.id}`)">
                            <td @click.stop><input v-model="selected" type="checkbox" :value="a.id" class="rounded border-slate-300" /></td>
                            <td class="num font-medium text-navy">{{ a.tag }}</td>
                            <td><p class="font-medium">{{ a.name }}</p><p class="text-xs text-slate-500">{{ [a.brand, a.model, a.serial].filter(Boolean).join(' · ') }}</p></td>
                            <td class="text-slate-600">{{ a.category || '—' }}</td>
                            <td><Badge :tone="assetTone[a.status]">{{ vocab.statuses[a.status] }}</Badge></td>
                            <td class="text-slate-600">{{ a.holder || (a.location ? a.location : '—') }}</td>
                            <td><Badge :tone="conditionTone[a.condition]">{{ vocab.conditions[a.condition] }}</Badge> <ShieldAlert v-if="a.warranty === 'soon'" class="inline size-4 text-amber-500" title="الضمان ينتهي قريباً" /></td>
                            <td class="num">{{ usd(a.book_usd) }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا أصول" text="سجّل الكاميرات والعدسات والحواسيب، واطبع لكل منها ملصق QR." />
            </div>
        </div>

        <Modal v-model="catOpen" title="فئات الأصول">
            <ul class="mb-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                <li v-for="c in categories" :key="c.id" class="flex items-center gap-3 px-3 py-2 text-sm">
                    <span class="flex-1">{{ c.name }}</span>
                    <span class="num text-xs text-slate-500">{{ c.useful_life_months ? `${c.useful_life_months} شهراً` : 'بلا إهلاك' }}</span>
                    <span class="num text-xs text-slate-400">{{ c.assets_count }}</span>
                    <button type="button" class="text-slate-400 hover:text-brand" @click="editCat(c)"><Pencil class="size-3.5" /></button>
                    <button type="button" class="text-slate-400 hover:text-red-600" @click="removeCat(c)"><Trash2 class="size-3.5" /></button>
                </li>
            </ul>
            <div class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-3">
                <Field label="الاسم" id="cn" :error="cat.errors.name"><input id="cn" v-model="cat.name" class="field-input" /></Field>
                <Field label="العمر الإنتاجي (شهر)" id="cl" hint="فارغ = بلا إهلاك"><input id="cl" v-model="cat.useful_life_months" type="number" min="1" class="field-input" /></Field>
                <Field label="قيمة الخردة %" id="cs"><input id="cs" v-model="cat.salvage_percent" type="number" min="0" max="100" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="catOpen = false">إغلاق</Btn><Btn :loading="cat.processing" @click="saveCat">{{ cat.id ? 'حفظ التعديل' : 'إضافة' }}</Btn></template>
        </Modal>
    </AppLayout>
</template>
