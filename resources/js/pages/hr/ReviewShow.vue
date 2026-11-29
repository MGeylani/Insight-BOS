<script setup>
import { reactive, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2, Send, CheckCheck, Lock } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Field from '@/components/Field.vue';
import StarInput from '@/components/hr/StarInput.vue';
import { reviewTone, reviewLabels, ratingLabels } from '@/lib/hr';

const props = defineProps({ review: Object, metrics: Object, people: Array, can: Object });
const r = props.review;
const keep = { preserveScroll: true, preserveState: true };

// Reviewer: goals and feedback.
const goal = useForm({ title: '', target: '', weight: 1 });
const addGoal = () => goal.post(`/hr/reviews/${r.id}/goals`, { ...keep, onSuccess: () => goal.reset() });
const saveGoal = (g, patch) => router.put(`/hr/review-goals/${g.id}`, { ...g, ...patch }, keep);
const removeGoal = (g) => confirm('حذف الهدف؟') && router.delete(`/hr/review-goals/${g.id}`, keep);
const fb = useForm({ strengths: r.strengths ?? '', improvements: r.improvements ?? '', summary: r.summary ?? '', overall_rating: r.overall_rating ?? null, reviewer_id: r.reviewer_id ?? '' });
const saveFeedback = () => fb.transform((d) => ({ ...d, ...(props.can.reassign ? { reviewer_id: d.reviewer_id || null } : { reviewer_id: undefined }) })).put(`/hr/reviews/${r.id}`, keep);
const share = () => confirm('مشاركة المراجعة مع الموظف؟ لن تُعدَّل بعد اطّلاعه عليها.') && fb.transform((d) => d).put(`/hr/reviews/${r.id}`, { ...keep, onSuccess: () => router.post(`/hr/reviews/${r.id}/share`, {}, keep) });

// The person: self-assessment.
const self = reactive({ self_assessment: r.self_assessment ?? '', scores: Object.fromEntries(r.goals.map((g) => [g.id, g.self_score])) });
const selfBusy = ref(false);
const saveSelf = (submit) => router.post(`/hr/reviews/${r.id}/self`, { ...self, submit }, { ...keep, onStart: () => (selfBusy.value = true), onFinish: () => (selfBusy.value = false) });
const ack = useForm({ comment: '' });
const acknowledge = () => ack.post(`/hr/reviews/${r.id}/acknowledge`, keep);

const m = props.metrics;
const metricCards = [
    ['الساعات المسجلة', m.hours],
    ['قابلة للفوترة', m.billable_pct === null ? '—' : m.billable_pct + '%'],
    ['مهام منجزة', m.tasks_done],
    ['في الموعد', m.on_time_pct === null ? '—' : m.on_time_pct + '%'],
    // Contractors keep no hours: no lateness or absence cards for them.
    ...(m.late_days === null ? [] : [['أيام تأخير', m.late_days], ['أيام غياب', m.absent_days]]),
    ['تقييم سجل العمل', m.work_log_rating ?? '—'],
];
</script>

<template>
    <AppLayout :title="r.title">
        <PageHeader :title="`${r.name} — ${r.title}`" :subtitle="`الفترة ${r.period_start} → ${r.period_end}${r.reviewer ? ' · المقيّم: ' + r.reviewer : ''}`">
            <template #actions>
                <Badge :tone="reviewTone[r.status]">{{ reviewLabels[r.status] }}</Badge>
                <Badge v-if="r.cycle?.closed" tone="slate"><Lock class="size-3" /> الدورة مغلقة</Badge>
                <Btn v-if="can.manage && r.status === 'draft'" @click="share"><Send class="size-4" /> مشاركة مع الموظف</Btn>
            </template>
        </PageHeader>

        <div class="card mb-6 grid grid-cols-2 gap-4 p-5 sm:grid-cols-4 lg:grid-cols-7">
            <div v-for="[l, v] in metricCards" :key="l"><p class="text-xs text-slate-500">{{ l }}</p><p class="num mt-1 text-lg font-bold text-navy">{{ v }}</p></div>
        </div>

        <div class="card mb-6 overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                <h2 class="font-semibold text-navy">الأهداف ومؤشرات الأداء</h2>
                <div class="flex gap-4 text-sm">
                    <span v-if="r.self_score">ذاتي <span class="num font-semibold">{{ r.self_score }}</span>/5</span>
                    <span v-if="r.goal_score">المقيّم <span class="num font-semibold">{{ r.goal_score }}</span>/5</span>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>الهدف</th><th>المستهدف</th><th>الوزن</th><th>ذاتي</th><th v-if="'manager_score' in (r.goals[0] ?? {}) || can.manage">المقيّم</th><th v-if="can.manage" /></tr></thead>
                    <tbody>
                        <tr v-for="g in r.goals" :key="g.id">
                            <td class="font-medium">
                                <input v-if="can.manage" :value="g.title" class="field-input py-1" @change="saveGoal(g, { title: $event.target.value })" />
                                <template v-else>{{ g.title }}</template>
                                <p v-if="g.comment && !can.manage" class="mt-0.5 text-xs font-normal text-slate-500">{{ g.comment }}</p>
                            </td>
                            <td><input v-if="can.manage" :value="g.target" class="field-input py-1" @change="saveGoal(g, { target: $event.target.value })" /><span v-else class="text-slate-600">{{ g.target || '—' }}</span></td>
                            <td class="w-20"><input v-if="can.manage" :value="g.weight" type="number" min="1" max="100" class="field-input num py-1" @change="saveGoal(g, { weight: +$event.target.value })" /><span v-else class="num">{{ g.weight }}</span></td>
                            <td><StarInput v-if="can.self" v-model="self.scores[g.id]" size="size-4" /><StarInput v-else :model-value="g.self_score" readonly size="size-4" /></td>
                            <td v-if="'manager_score' in g || can.manage"><StarInput :model-value="g.manager_score" :readonly="!can.manage" size="size-4" @update:model-value="(v) => saveGoal(g, { manager_score: v })" /></td>
                            <td v-if="can.manage"><button type="button" class="text-slate-300 hover:text-red-600" @click="removeGoal(g)"><Trash2 class="size-4" /></button></td>
                        </tr>
                        <tr v-if="!r.goals.length"><td colspan="6" class="text-sm text-slate-500">لا أهداف بعد{{ can.manage ? '؛ أضف 3–5 أهداف قابلة للقياس.' : '.' }}</td></tr>
                    </tbody>
                </table>
            </div>
            <form v-if="can.manage" class="flex flex-wrap gap-2 border-t border-slate-100 p-3" @submit.prevent="addGoal">
                <input v-model="goal.title" class="field-input flex-1" placeholder="الهدف، مثلاً: تسليم تصاميم حملات العملاء في موعدها" required />
                <input v-model="goal.target" class="field-input w-56" placeholder="المستهدف، مثلاً: 90% في الموعد" />
                <input v-model="goal.weight" type="number" min="1" max="100" class="field-input num w-20" title="الوزن" />
                <Btn type="submit" size="sm" :loading="goal.processing"><Plus class="size-3.5" /> هدف</Btn>
            </form>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="card p-6">
                <h2 class="mb-3 font-semibold text-navy">التقييم الذاتي</h2>
                <template v-if="can.self">
                    <textarea v-model="self.self_assessment" rows="7" class="field-input" placeholder="ما أبرز ما أنجزته في هذه الفترة؟ ما الذي تعلمته؟ ما الذي تحتاجه لتتطور؟" />
                    <div class="mt-3 flex justify-end gap-2">
                        <Btn variant="secondary" :loading="selfBusy" @click="saveSelf(false)">حفظ مسودة</Btn>
                        <Btn :loading="selfBusy" @click="saveSelf(true)"><Send class="size-4" /> إرسال للمقيّم</Btn>
                    </div>
                    <p v-if="r.self_submitted_at" class="mt-2 text-xs text-emerald-700">أُرسل للمقيّم. يمكنك تعديله حتى يشارك المراجعة.</p>
                </template>
                <p v-else-if="r.self_assessment" class="whitespace-pre-line text-sm text-slate-700">{{ r.self_assessment }}</p>
                <p v-else class="text-sm text-slate-400">لم يكتب الموظف تقييمه الذاتي.</p>
            </div>

            <div class="card p-6">
                <h2 class="mb-3 font-semibold text-navy">تقييم المقيّم</h2>
                <template v-if="can.manage">
                    <div class="grid gap-4">
                        <Field v-if="can.reassign" label="المقيّم" id="rv"><select id="rv" v-model="fb.reviewer_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select></Field>
                        <Field label="نقاط القوة" id="st"><textarea id="st" v-model="fb.strengths" rows="3" class="field-input" /></Field>
                        <Field label="مجالات التحسين" id="im"><textarea id="im" v-model="fb.improvements" rows="3" class="field-input" /></Field>
                        <Field label="الخلاصة والخطوات القادمة" id="sm"><textarea id="sm" v-model="fb.summary" rows="3" class="field-input" /></Field>
                        <Field label="التقييم العام" id="ov" :error="fb.errors.overall_rating || $page.props.errors?.overall_rating">
                            <div class="flex items-center gap-3"><StarInput v-model="fb.overall_rating" /><span class="text-sm text-slate-600">{{ ratingLabels[fb.overall_rating] }}</span></div>
                        </Field>
                    </div>
                    <div class="mt-4 flex justify-end"><Btn :loading="fb.processing" @click="saveFeedback">حفظ</Btn></div>
                </template>
                <template v-else-if="r.status !== 'draft' || 'summary' in r">
                    <div v-if="r.overall_rating" class="mb-4 flex items-center gap-3"><StarInput :model-value="r.overall_rating" readonly /><span class="font-medium">{{ ratingLabels[r.overall_rating] }}</span></div>
                    <dl class="space-y-4 text-sm">
                        <div v-if="r.strengths"><dt class="text-xs text-slate-500">نقاط القوة</dt><dd class="mt-1 whitespace-pre-line">{{ r.strengths }}</dd></div>
                        <div v-if="r.improvements"><dt class="text-xs text-slate-500">مجالات التحسين</dt><dd class="mt-1 whitespace-pre-line">{{ r.improvements }}</dd></div>
                        <div v-if="r.summary"><dt class="text-xs text-slate-500">الخلاصة</dt><dd class="mt-1 whitespace-pre-line">{{ r.summary }}</dd></div>
                    </dl>
                </template>
                <p v-else class="text-sm text-slate-400">يظهر هنا تقييم المقيّم بعد أن يشاركه معك.</p>

                <div v-if="can.acknowledge" class="mt-5 border-t border-slate-100 pt-4">
                    <Field label="تعليقك (اختياري)" id="ac"><textarea id="ac" v-model="ack.comment" rows="2" class="field-input" /></Field>
                    <div class="mt-3 flex justify-end"><Btn :loading="ack.processing" @click="acknowledge"><CheckCheck class="size-4" /> اطّلعت على التقييم</Btn></div>
                </div>
                <p v-if="r.employee_comment" class="mt-4 rounded-xl bg-slate-50 p-3 text-sm"><span class="text-xs text-slate-500">تعليق الموظف:</span> {{ r.employee_comment }}</p>
            </div>
        </div>
    </AppLayout>
</template>
