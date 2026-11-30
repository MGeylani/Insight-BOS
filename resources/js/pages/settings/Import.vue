<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Download, FileUp, CircleCheck, TriangleAlert, Copy, ArrowRight } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Field from '@/components/Field.vue';

const props = defineProps({ types: Array, preview: Object, maxRows: Number, result: Object });

const form = useForm({ type: props.types[0].key, file: null });
const current = computed(() => props.types.find((t) => t.key === form.type));
const picker = ref(null);
const upload = () => form.post('/settings/import', { forceFormData: true });

const show = ref('all');
const rows = computed(() => (props.preview?.rows ?? []).filter((r) => show.value === 'all' || r.status === show.value));
const running = ref(false);
const run = () => confirm(`استيراد ${props.preview.counts.ok} سجل؟ الصفوف الموجودة أصلاً أو التي فيها أخطاء لا تُستورد.`)
    && router.post('/settings/import/run', { token: props.preview.token }, { onStart: () => (running.value = true), onFinish: () => (running.value = false) });
const tones = { ok: 'green', duplicate: 'amber', error: 'red' };
const labels = { ok: 'جاهز', duplicate: 'موجود', error: 'خطأ' };
</script>

<template>
    <AppLayout title="الاستيراد من Excel">
        <PageHeader title="الاستيراد من Excel" subtitle="لإدخال بيانات البداية دفعة واحدة: حمّل القالب، املأه، ارفعه، راجع الصفوف ثم أكّد. لا يُعدَّل ولا يُحذف أي سجل موجود." />

        <div v-if="result" class="card mb-6 p-5">
            <p class="flex items-center gap-2 font-semibold text-navy"><CircleCheck class="size-5 text-emerald-600" /> {{ result.type }}: أُنشئ {{ result.created }} سجل<template v-if="result.skipped"> · تُرك {{ result.skipped }}</template></p>
            <ul v-if="result.failed.length" class="mt-3 space-y-1 text-sm text-red-700">
                <li v-for="f in result.failed" :key="f.n">الصف {{ f.n }}: {{ f.error }}</li>
            </ul>
        </div>

        <!-- Step 2: review -->
        <template v-if="preview">
            <div class="card mb-4 flex flex-wrap items-center gap-3 p-4">
                <Btn variant="ghost" href="/settings/import"><ArrowRight class="size-4" /> ملف آخر</Btn>
                <p class="me-auto text-sm text-slate-600"><span class="font-semibold text-navy">{{ types.find((t) => t.key === preview.type)?.label }}</span> · {{ preview.file }}</p>
                <button class="rounded-full px-3 py-1 text-sm" :class="show === 'all' ? 'bg-navy text-white' : 'bg-slate-100 text-slate-600'" @click="show = 'all'">الكل {{ preview.counts.total }}</button>
                <button class="rounded-full px-3 py-1 text-sm" :class="show === 'ok' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-800'" @click="show = 'ok'">جاهز {{ preview.counts.ok }}</button>
                <button class="rounded-full px-3 py-1 text-sm" :class="show === 'duplicate' ? 'bg-amber-500 text-white' : 'bg-amber-50 text-amber-800'" @click="show = 'duplicate'">موجود {{ preview.counts.duplicate }}</button>
                <button class="rounded-full px-3 py-1 text-sm" :class="show === 'error' ? 'bg-red-600 text-white' : 'bg-red-50 text-red-700'" @click="show = 'error'">أخطاء {{ preview.counts.error }}</button>
                <Btn :loading="running" :disabled="!preview.counts.ok" @click="run"><FileUp class="size-4" /> استيراد {{ preview.counts.ok }}</Btn>
            </div>
            <div v-if="preview.missing.length" class="mb-4 rounded-2xl bg-red-50 p-4 text-sm text-red-800">
                <TriangleAlert class="me-1 inline size-4" /> أعمدة مطلوبة غير موجودة في الملف: <strong>{{ preview.missing.join('، ') }}</strong>. استخدم عناوين القالب كما هي.
            </div>
            <div v-if="preview.unknown.length" class="mb-4 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900">أعمدة لم تُعرف وستُهمل: {{ preview.unknown.join('، ') }}</div>
            <div class="card overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th class="w-12">#</th><th class="w-24">الحالة</th><th v-for="c in preview.columns" :key="c.key">{{ c.label }}</th><th>ملاحظة</th></tr></thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.n" :class="r.status === 'error' ? 'bg-red-50/50' : r.status === 'duplicate' ? 'bg-amber-50/40' : ''">
                            <td class="num text-slate-400">{{ r.n }}</td>
                            <td><Badge :tone="tones[r.status]">{{ labels[r.status] }}</Badge></td>
                            <td v-for="c in preview.columns" :key="c.key" class="max-w-56 truncate" :title="r.raw[c.key]">{{ r.raw[c.key] }}</td>
                            <td class="min-w-56 text-xs" :class="r.status === 'error' ? 'text-red-700' : 'text-amber-800'">{{ r.errors.join(' · ') || r.duplicate }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!rows.length" class="p-6 text-center text-sm text-slate-500">لا صفوف بهذه الحالة.</p>
            </div>
        </template>

        <!-- Step 1: choose and upload -->
        <div v-else class="grid gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="card space-y-5 p-6">
                <Field label="ماذا تستورد؟" id="imp-type">
                    <select id="imp-type" v-model="form.type" class="field-input"><option v-for="t in types" :key="t.key" :value="t.key">{{ t.label }}</option></select>
                </Field>
                <div>
                    <p class="field-label">الأعمدة</p>
                    <div class="flex flex-wrap gap-1.5">
                        <span v-for="c in current.columns" :key="c.key" class="rounded-full px-2.5 py-1 text-xs" :class="c.required ? 'bg-navy text-white' : 'bg-slate-100 text-slate-600'">{{ c.label }}<template v-if="c.required"> *</template></span>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">المعلَّمة بنجمة مطلوبة. الصف الأول عناوين الأعمدة كما في القالب (بأي ترتيب)، والأعمدة غير المستخدمة تُحذف أو تُترك فارغة.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <a :href="`/settings/import/template/${form.type}`" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"><Download class="size-4" /> تحميل القالب</a>
                    <input ref="picker" type="file" accept=".xlsx,.csv" class="hidden" @change="form.file = $event.target.files[0] ?? null" />
                    <Btn variant="secondary" @click="picker.click()"><Copy class="size-4" /> {{ form.file ? form.file.name : 'اختر الملف (xlsx أو csv)' }}</Btn>
                    <Btn :loading="form.processing" :disabled="!form.file" @click="upload"><FileUp class="size-4" /> رفع ومعاينة</Btn>
                </div>
                <p v-if="form.errors.file" class="field-error">{{ form.errors.file }}</p>
            </div>
            <div class="card space-y-3 p-6 text-sm text-slate-600">
                <h3 class="font-semibold text-navy">ترتيب الاستيراد</h3>
                <ol class="list-decimal space-y-1.5 ps-5">
                    <li>العملاء (مع جهة اتصال أولى إن وُجدت)، ثم بقية جهات الاتصال.</li>
                    <li>الخدمات، والموظفون، والأصول.</li>
                    <li>الأرصدة الافتتاحية للحسابات.</li>
                    <li>الذمم الافتتاحية: كل مستحق يصبح فاتورة صادرة باسم «رصيد افتتاحي»، وتُسدَّد بسند قبض عادي.</li>
                </ol>
                <p>الحد {{ maxRows }} صف للملف. التواريخ بصيغة <span class="num">2026-12-31</span>. التصنيفات والأقسام والفئات غير الموجودة تُنشأ تلقائياً.</p>
                <p>الموظفون المستوردون بلا صلاحيات: امنحها من «المستخدمون»، وأرسل لكل منهم رابط تعيين كلمة المرور.</p>
            </div>
        </div>
    </AppLayout>
</template>
