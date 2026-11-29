<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Lock, Unlock, Pencil, Trash2, ClipboardList } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';
import StarInput from '@/components/hr/StarInput.vue';
import { useAuth } from '@/lib/auth';
import { reviewTone, reviewLabels } from '@/lib/hr';

const props = defineProps({ mine: Array, team: Array, cycles: Array, cycle: Number, people: Array, can: Object, templates: { type: Array, default: () => [] }, departments: { type: Array, default: () => [] } });
const { can: perm } = useAuth();
const open = (r) => router.visit(`/hr/reviews/${r.id}`);

const cycleOpen = ref(false);
const year = new Date().getFullYear();
const cf = useForm({ name: `تقييم ${year}`, period_start: `${year}-01-01`, period_end: `${year}-12-31`, due_date: '', freelancers: false, template_id: '', department_templates: {}, user_templates: {} });
// A form for everyone, with a different one for a department or a person when needed.
const override = ref({ kind: 'department', id: '', template_id: '' });
const overrides = ref([]);
const addOverride = () => {
    const o = override.value;
    if (!o.id || !o.template_id) return;
    const list = o.kind === 'department' ? props.departments : props.people;
    overrides.value = [...overrides.value.filter((x) => !(x.kind === o.kind && x.id === o.id)), { ...o, name: list.find((x) => x.id === o.id)?.name, template: props.templates.find((t) => t.id === o.template_id)?.name }];
    override.value = { kind: o.kind, id: '', template_id: '' };
};
const saveCycle = () => cf.transform((d) => ({
    ...d, template_id: d.template_id || null,
    department_templates: Object.fromEntries(overrides.value.filter((o) => o.kind === 'department').map((o) => [o.id, o.template_id])),
    user_templates: Object.fromEntries(overrides.value.filter((o) => o.kind === 'user').map((o) => [o.id, o.template_id])),
})).post('/hr/review-cycles', { onSuccess: () => { cycleOpen.value = false; overrides.value = []; } });

// Review forms: reusable items with weights.
const tplOpen = ref(false);
const tf = useForm({ id: null, name: '', description: '', items: [{ title: '', target: '', weight: 1 }] });
const editTpl = (t = null) => { tf.clearErrors(); Object.assign(tf, t ? { id: t.id, name: t.name, description: t.description ?? '', items: t.items.map((i) => ({ ...i, target: i.target ?? '' })) } : { id: null, name: '', description: '', items: [{ title: '', target: '', weight: 1 }] }); tplOpen.value = true; };
const saveTpl = () => { const o = { preserveScroll: true, onSuccess: () => (tplOpen.value = false) }; tf.id ? tf.put(`/hr/review-templates/${tf.id}`, o) : tf.post('/hr/review-templates', o); };
const removeTpl = (t) => confirm(`حذف نموذج «${t.name}»؟ المراجعات المنسوخة منه لا تتأثر.`) && router.delete(`/hr/review-templates/${t.id}`, { preserveScroll: true });
const toggleCycle = (c) => confirm(c.status === 'closed' ? 'إعادة فتح الدورة؟' : 'إغلاق الدورة؟ تصبح مراجعاتها للقراءة فقط.') && router.post(`/hr/review-cycles/${c.id}/toggle`, {}, { preserveScroll: true });

const oneOpen = ref(false);
const of = useForm({ user_id: '', title: 'تقييم نهاية فترة التجربة', period_start: '', period_end: new Date().toISOString().slice(0, 10), template_id: '' });
const saveOne = () => of.transform((d) => ({ ...d, template_id: d.template_id || null })).post('/hr/reviews');
const filter = (id) => router.get('/hr/reviews', id ? { cycle: id } : {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="تقييم الأداء">
        <PageHeader :title="perm('hr.view') ? 'الموارد البشرية' : 'حضوري وإجازاتي'" subtitle="أهداف قابلة للقياس، تقييم ذاتي، وملاحظات المدير، مع أرقام الفترة من النظام.">
            <template #actions>
                <Btn v-if="can.create" variant="secondary" @click="oneOpen = true"><Plus class="size-4" /> مراجعة فردية</Btn>
                <Btn v-if="can.cycles" @click="cycleOpen = true"><Plus class="size-4" /> دورة تقييم</Btn>
            </template>
        </PageHeader>
        <HrTabs v-if="perm('hr.view')" />
        <SelfTabs v-else />

        <div v-if="mine.length" class="card mb-6 overflow-hidden">
            <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-navy">تقييماتي</h2>
            <table class="tbl">
                <thead><tr><th>المراجعة</th><th>المقيّم</th><th>الحالة</th><th>تقييمي الذاتي</th><th>النتيجة</th></tr></thead>
                <tbody>
                    <tr v-for="r in mine" :key="r.id" class="cursor-pointer" @click="open(r)">
                        <td class="font-medium">{{ r.title }}<p class="num text-xs font-normal text-slate-500">حتى {{ r.period_end }}</p></td>
                        <td class="text-slate-600">{{ r.reviewer || '—' }}</td>
                        <td><Badge :tone="reviewTone[r.status]">{{ reviewLabels[r.status] }}</Badge></td>
                        <td><Badge :tone="r.self_done ? 'green' : 'amber'">{{ r.self_done ? 'أُرسل' : 'لم يُرسل' }}</Badge></td>
                        <td><StarInput v-if="r.overall_rating" :model-value="r.overall_rating" readonly size="size-4" /><span v-else class="text-slate-400">—</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="grid gap-6" :class="cycles.length && can.cycles ? 'lg:grid-cols-3' : ''">
            <div class="card overflow-hidden" :class="cycles.length && can.cycles ? 'lg:col-span-2' : ''">
                <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3">
                    <h2 class="font-semibold text-navy">مراجعات الفريق</h2>
                    <select v-if="cycles.length" :value="cycle ?? ''" class="field-input ms-auto w-auto py-1.5" @change="filter($event.target.value)">
                        <option value="">كل الدورات</option><option v-for="c in cycles" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table v-if="team.length" class="tbl">
                        <thead><tr><th>الموظف</th><th>المراجعة</th><th>المقيّم</th><th>ذاتي</th><th>الأهداف</th><th>الحالة</th><th>النتيجة</th></tr></thead>
                        <tbody>
                            <tr v-for="r in team" :key="r.id" class="cursor-pointer" @click="open(r)">
                                <td class="font-medium">{{ r.name }}</td>
                                <td class="text-slate-600">{{ r.title }}</td>
                                <td class="text-slate-600">{{ r.reviewer || '—' }}</td>
                                <td><span :class="r.self_done ? 'text-emerald-600' : 'text-slate-400'">{{ r.self_done ? '✓' : '—' }}</span></td>
                                <td class="num">{{ r.goals }}<span v-if="r.score" class="text-xs text-slate-500"> · {{ r.score }}</span></td>
                                <td><Badge :tone="reviewTone[r.status]">{{ reviewLabels[r.status] }}</Badge></td>
                                <td><StarInput v-if="r.overall_rating" :model-value="r.overall_rating" readonly size="size-4" /></td>
                            </tr>
                        </tbody>
                    </table>
                    <EmptyState v-else title="لا مراجعات" text="افتح دورة تقييم للفريق، أو أنشئ مراجعة فردية (نهاية فترة التجربة مثلاً)." />
                </div>
            </div>
            <div v-if="cycles.length && can.cycles" class="card overflow-hidden">
                <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-navy">الدورات</h2>
                <ul class="divide-y divide-slate-100">
                    <li v-for="c in cycles" :key="c.id" class="flex items-center gap-3 px-5 py-3">
                        <button type="button" class="flex-1 text-start" @click="filter(c.id)">
                            <p class="font-medium">{{ c.name }}</p>
                            <p class="num text-xs text-slate-500">{{ c.period_start }} → {{ c.period_end }} · شوركت {{ c.done_count }}/{{ c.reviews_count }}</p>
                            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full bg-brand" :style="{ width: (c.reviews_count ? (c.done_count / c.reviews_count) * 100 : 0) + '%' }" /></div>
                        </button>
                        <button type="button" class="text-slate-400 hover:text-navy" :title="c.status === 'closed' ? 'إعادة فتح' : 'إغلاق'" @click="toggleCycle(c)">
                            <Lock v-if="c.status === 'closed'" class="size-4" /><Unlock v-else class="size-4" />
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <div v-if="can.cycles" class="card mt-6 overflow-hidden">
            <div class="flex items-center gap-2 border-b border-slate-100 px-5 py-3">
                <ClipboardList class="size-4 text-plum" /><h2 class="me-auto font-semibold text-navy">نماذج التقييم</h2>
                <Btn size="sm" variant="secondary" @click="editTpl()"><Plus class="size-4" /> نموذج</Btn>
            </div>
            <ul v-if="templates.length" class="divide-y divide-slate-100">
                <li v-for="t in templates" :key="t.id" class="flex items-center gap-3 px-5 py-3">
                    <div class="min-w-0 flex-1"><p class="font-medium">{{ t.name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ t.items.length }} عنصر: {{ t.items.map((i) => i.title).join('، ') }}</p></div>
                    <button type="button" class="text-slate-400 hover:text-brand" @click="editTpl(t)"><Pencil class="size-4" /></button>
                    <button type="button" class="text-slate-400 hover:text-red-600" @click="removeTpl(t)"><Trash2 class="size-4" /></button>
                </li>
            </ul>
            <p v-else class="px-5 py-4 text-sm text-slate-500">لا نماذج بعد. النموذج قائمة عناصر بأوزان تُنسخ إلى مراجعات الدورة وتبقى قابلة للتعديل في كل مراجعة.</p>
        </div>

        <Modal v-model="tplOpen" :title="tf.id ? 'تعديل نموذج التقييم' : 'نموذج تقييم جديد'" wide>
            <div class="grid gap-4">
                <Field label="الاسم" id="tn" :error="tf.errors.name"><input id="tn" v-model="tf.name" class="field-input" placeholder="تقييم المصممين" /></Field>
                <Field label="وصف (اختياري)" id="td"><input id="td" v-model="tf.description" class="field-input" /></Field>
                <div>
                    <p class="field-label">العناصر</p>
                    <div v-for="(it, i) in tf.items" :key="i" class="mb-2 flex flex-wrap items-center gap-2">
                        <input v-model="it.title" class="field-input min-w-40 flex-1 py-1.5" placeholder="العنصر (مثل: جودة التصاميم)" />
                        <input v-model="it.target" class="field-input min-w-32 flex-1 py-1.5" placeholder="الهدف القابل للقياس (اختياري)" />
                        <input v-model="it.weight" type="number" min="1" max="10" class="field-input w-20 py-1.5" title="الوزن" />
                        <button type="button" class="text-slate-400 hover:text-red-600" @click="tf.items.splice(i, 1)"><Trash2 class="size-4" /></button>
                    </div>
                    <Btn size="sm" variant="secondary" @click="tf.items.push({ title: '', target: '', weight: 1 })"><Plus class="size-4" /> عنصر</Btn>
                    <p v-if="tf.errors.items" class="field-error">{{ tf.errors.items }}</p>
                </div>
            </div>
            <template #footer><Btn variant="secondary" @click="tplOpen = false">تراجع</Btn><Btn :loading="tf.processing" @click="saveTpl">حفظ</Btn></template>
        </Modal>

        <Modal v-model="cycleOpen" title="دورة تقييم جديدة">
            <p class="mb-4 text-sm text-slate-600">تُنشأ مراجعة لكل موظف حالي، والمقيّم مديره المباشر. بلا نموذج تُنقل الأهداف المستمرة من مراجعته السابقة.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الاسم" id="cn" :error="cf.errors.name" class="sm:col-span-2"><input id="cn" v-model="cf.name" class="field-input" /></Field>
                <Field label="بداية الفترة" id="cs" :error="cf.errors.period_start"><input id="cs" v-model="cf.period_start" type="date" class="field-input" /></Field>
                <Field label="نهاية الفترة" id="ce" :error="cf.errors.period_end"><input id="ce" v-model="cf.period_end" type="date" class="field-input" /></Field>
                <Field label="موعد الإنجاز" id="cd"><input id="cd" v-model="cf.due_date" type="date" class="field-input" /></Field>
                <div class="flex items-end"><Toggle v-model="cf.freelancers" label="تشمل المستقلين" /></div>
                <template v-if="templates.length">
                    <Field label="نموذج التقييم للجميع" id="ctp" class="sm:col-span-2" hint="عناصره تُنسخ إلى كل مراجعة وتُعدَّل فيها بحرية.">
                        <select id="ctp" v-model="cf.template_id" class="field-input"><option value="">بلا نموذج (أهداف المراجعة السابقة)</option><option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                    </Field>
                    <div class="rounded-xl border border-slate-200 p-3 sm:col-span-2">
                        <p class="mb-2 text-sm font-medium text-slate-700">نموذج مختلف لقسم أو شخص</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <select v-model="override.kind" class="field-input w-auto py-1.5" @change="override.id = ''"><option value="department">قسم</option><option value="user">شخص</option></select>
                            <select v-model="override.id" class="field-input w-auto flex-1 py-1.5"><option value="">—</option><option v-for="x in override.kind === 'department' ? departments : people" :key="x.id" :value="x.id">{{ x.name }}</option></select>
                            <select v-model="override.template_id" class="field-input w-auto flex-1 py-1.5"><option value="">النموذج</option><option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                            <Btn size="sm" variant="secondary" @click="addOverride"><Plus class="size-4" /></Btn>
                        </div>
                        <ul class="mt-2 space-y-1 text-sm">
                            <li v-for="(o, i) in overrides" :key="o.kind + o.id" class="flex items-center gap-2"><span class="flex-1">{{ o.kind === 'department' ? 'قسم' : '' }} {{ o.name }} ← {{ o.template }}</span>
                                <button type="button" class="text-slate-400 hover:text-red-600" @click="overrides.splice(i, 1)"><Trash2 class="size-3.5" /></button></li>
                        </ul>
                    </div>
                </template>
            </div>
            <template #footer><Btn variant="secondary" @click="cycleOpen = false">تراجع</Btn><Btn :loading="cf.processing" @click="saveCycle">فتح الدورة</Btn></template>
        </Modal>

        <Modal v-model="oneOpen" title="مراجعة فردية">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الموظف" id="ou" :error="of.errors.user_id" class="sm:col-span-2">
                    <select id="ou" v-model="of.user_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                </Field>
                <Field label="العنوان" id="ot" :error="of.errors.title" class="sm:col-span-2"><input id="ot" v-model="of.title" class="field-input" /></Field>
                <Field label="من" id="os" :error="of.errors.period_start"><input id="os" v-model="of.period_start" type="date" class="field-input" /></Field>
                <Field label="إلى" id="oe" :error="of.errors.period_end"><input id="oe" v-model="of.period_end" type="date" class="field-input" /></Field>
                <Field v-if="templates.length" label="نموذج التقييم" id="otp" class="sm:col-span-2">
                    <select id="otp" v-model="of.template_id" class="field-input"><option value="">بلا نموذج</option><option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                </Field>
            </div>
            <template #footer><Btn variant="secondary" @click="oneOpen = false">تراجع</Btn><Btn :loading="of.processing" @click="saveOne">إنشاء</Btn></template>
        </Modal>
    </AppLayout>
</template>
