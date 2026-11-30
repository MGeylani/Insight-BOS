<script setup>
// A deliverable from the team's side: versions, sending to the client, the review link, the client's decisions.
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Upload, Send, Link2, Pencil, Trash2, AlertTriangle, ReceiptText, ListChecks, Unlink, RotateCcw } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import LinkBox from '@/components/LinkBox.vue';
import ReviewBoard from '@/components/portal/ReviewBoard.vue';
import DeliverableForm from '@/components/projects/DeliverableForm.vue';
import { formatDate, formatDateTime } from '@/lib/format';
import { money } from '@/lib/crm';
import { deliverableTone, roundsLabel } from '@/lib/portal';

const props = defineProps({
    project: Object, deliverable: Object, board: Object, reviews: Array, portalUsers: Number, can: Object, statuses: Object,
    taskOptions: Array, scheduleOptions: Array,
});
const page = usePage();
const d = computed(() => props.deliverable);
const base = computed(() => `/projects/${props.project.id}/deliverables/${d.value.id}`);
const src = (id) => `/attachments/${id}/inline`;
const errors = computed(() => Object.entries(page.props.errors ?? {}).filter(([k]) => !['body', 'parent_id'].includes(k)).map(([, v]) => v));
const open = computed(() => ['draft', 'sent', 'changes'].includes(d.value.status));
const latestId = computed(() => d.value.file?.id);
const unsentLatest = computed(() => latestId.value && d.value.file.version !== d.value.sent_version);
const keep = { preserveScroll: true };

const fileInput = ref(null);
const progress = ref(null);
const upload = (e) => {
    // Several files at once are one version (a carousel). They join the version being prepared, or start the next one once it was sent.
    const f = Array.from(e.target.files ?? []);
    if (f.length) router.post(`${base.value}/files`, { files: f }, { forceFormData: true, onProgress: (p) => (progress.value = p?.percentage ?? null), onFinish: () => { progress.value = null; e.target.value = ''; } });
};
const withLink = ref(props.portalUsers === 0);
const send = () => router.post(`${base.value}/send`, { link: withLink.value }, keep);
// Project manager: an approved deliverable goes back for another round while rounds remain.
const reopen = () => { const note = prompt('سبب إعادة الفتح (يُحفظ في سجل القرارات):'); if (note !== null) router.post(`${base.value}/reopen`, { note }, keep); };
const makeLink = () => router.post(`${base.value}/link`, {}, keep);
const revoke = () => confirm('إلغاء رابط المراجعة؟ لن يعمل الرابط المرسل.') && router.delete(`${base.value}/link`, keep);
const remove = () => confirm(d.value.sent_at ? 'إلغاء هذا التسليم؟ يبقى في سجل العميل ملغى.' : 'حذف هذا التسليم؟') && router.delete(base.value);

const editing = ref(false);
const f = useForm({ title: '', description: '', due_date: '', task_id: '', contract_schedule_id: '', revisions_allowed: '' });
function edit() {
    Object.assign(f, { title: d.value.title, description: d.value.description ?? '', due_date: d.value.due_date ?? '', task_id: d.value.task_id ?? '',
        contract_schedule_id: d.value.contract_schedule_id ?? '', revisions_allowed: d.value.revisions_allowed ?? '' });
    f.clearErrors();
    editing.value = true;
}
const save = () => f.put(base.value, { ...keep, onSuccess: () => (editing.value = false) });
</script>

<template>
    <AppLayout :title="d.title" wide>
        <nav class="mb-2 text-xs text-slate-500">
            <Link :href="`/projects/${project.id}#deliverables`" class="hover:underline">{{ project.number }} {{ project.name }}</Link> ← التسليمات
        </nav>
        <PageHeader :title="d.title" :subtitle="project.client">
            <template #actions>
                <Badge :tone="deliverableTone[d.status]">{{ statuses[d.status] }}</Badge>
                <template v-if="can.edit && open">
                    <input ref="fileInput" type="file" multiple class="hidden" @change="upload" />
                    <Btn variant="secondary" @click="fileInput.click()"><Upload class="size-4" /> {{ !d.file ? 'رفع الملفات' : unsentLatest ? `إضافة ملفات إلى ن${d.file.version}` : 'نسخة جديدة' }}</Btn>
                    <Btn variant="ghost" title="تعديل" @click="edit"><Pencil class="size-4" /></Btn>
                </template>
                <Btn v-if="can.reopen && d.status === 'approved'" variant="secondary" @click="reopen"><RotateCcw class="size-4" /> إعادة فتح</Btn>
                <Btn v-if="can.edit && d.status !== 'approved' && d.status !== 'cancelled'" variant="ghost" :title="d.sent_at ? 'إلغاء التسليم' : 'حذف'" @click="remove"><Trash2 class="size-4" /></Btn>
            </template>
        </PageHeader>
        <div v-if="progress !== null" class="mb-4 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full bg-brand transition-all" :style="{ width: progress + '%' }" /></div>
        <div v-if="errors.length" class="mb-4 rounded-2xl bg-red-50 p-4 text-sm text-red-800"><p v-for="e in errors" :key="e">{{ e }}</p></div>
        <LinkBox class="mb-4" hint="أرسله للعميل؛ يراجع ويعلّق ويعتمد باسمه دون حساب. يتوقف الرابط عند الاعتماد أو انتهاء صلاحيته." />

        <div class="grid gap-6 2xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div>
                <ReviewBoard v-if="board" :board="board" :base="base" :src="src" :remove-base="can.edit ? `${base}/files` : null" />
                <div v-else class="card p-10 text-center text-sm text-slate-500">ارفع ملف التسليم (صورة، فيديو، PDF أو أي ملف) ليراجعه العميل.</div>
            </div>

            <aside class="space-y-4">
                <div v-if="can.edit && open" class="card space-y-3 p-5">
                    <h3 class="font-semibold text-navy">الإرسال للعميل</h3>
                    <p v-if="!d.file" class="text-sm text-slate-500">ارفع الملف أولاً.</p>
                    <template v-else-if="d.status !== 'sent' || unsentLatest">
                        <p class="text-sm text-slate-600">تُرسل النسخة ن{{ d.file.version }} (<span class="num">{{ d.files_count }}</span> ملف) وتظهر في بوابة العميل<template v-if="portalUsers"> (<span class="num">{{ portalUsers }}</span> حساب)</template>.</p>
                        <p v-if="!portalUsers" class="text-xs text-amber-700">لا حساب بوابة لهذا العميل؛ افتحه من جهات الاتصال، أو أرسل رابط مراجعة.</p>
                        <label class="flex items-center gap-2 text-sm text-slate-600"><input v-model="withLink" type="checkbox" class="rounded" /> مع رابط مراجعة مؤقت (لمن لا حساب له)</label>
                        <Btn class="w-full" @click="send"><Send class="size-4" /> إرسال للعميل</Btn>
                    </template>
                    <template v-else>
                        <p class="text-sm text-slate-600">النسخة ن{{ d.file.version }} (<span class="num">{{ d.files_count }}</span> ملف) عند العميل منذ {{ formatDateTime(d.sent_at) }}.</p>
                        <div class="flex flex-wrap gap-2">
                            <Btn size="sm" variant="secondary" @click="makeLink"><Link2 class="size-4" /> {{ d.link_expires_at ? 'رابط جديد' : 'رابط مراجعة' }}</Btn>
                            <Btn v-if="d.link_expires_at" size="sm" variant="ghost" @click="revoke"><Unlink class="size-4" /> إلغاء الرابط</Btn>
                        </div>
                        <p v-if="d.link_expires_at" class="text-xs text-slate-500">الرابط الحالي صالح حتى {{ formatDate(d.link_expires_at) }}.</p>
                    </template>
                </div>

                <div class="card p-5 text-sm">
                    <dl class="space-y-2.5">
                        <div v-if="roundsLabel(d) || d.revisions_allowed !== null" class="flex items-center gap-1" :class="d.over ? 'text-red-600' : 'text-slate-600'">
                            <AlertTriangle v-if="d.over" class="size-4" />{{ roundsLabel(d) ?? `جولات التعديل: 0 من ${d.revisions_allowed}` }}
                        </div>
                        <p v-if="d.over" class="rounded-xl bg-red-50 p-3 text-xs text-red-800">تجاوز العميل الجولات المتفق عليها.
                            <Link v-if="can.invoice" :href="`/finance/invoices/create?project_id=${project.id}`" class="font-semibold underline">فوترة الجولات الإضافية</Link></p>
                        <div v-if="d.due_date"><dt class="text-xs text-slate-500">الموعد</dt><dd :class="d.overdue ? 'text-red-600' : ''">{{ formatDate(d.due_date) }}</dd></div>
                        <div v-if="d.task"><dt class="text-xs text-slate-500">المهمة</dt><dd><Link :href="`/tasks/${d.task.id}`" class="inline-flex items-center gap-1 text-brand hover:underline"><ListChecks class="size-3.5" /> {{ d.task.code }} {{ d.task.title }}</Link></dd></div>
                        <div v-if="d.schedule"><dt class="text-xs text-slate-500">دفعة العقد</dt><dd>{{ d.schedule.title }} · <span class="num">{{ money(d.schedule.amount) }}</span></dd></div>
                        <div v-if="d.invoice"><dt class="text-xs text-slate-500">الفاتورة</dt><dd><Link :href="`/finance/invoices/${d.invoice.id}`" class="inline-flex items-center gap-1 text-brand hover:underline"><ReceiptText class="size-3.5" /> {{ d.invoice.number ?? 'مسودة' }}</Link></dd></div>
                        <div v-if="d.approved_at"><dt class="text-xs text-slate-500">الاعتماد</dt><dd>{{ d.approved_by }} · {{ formatDateTime(d.approved_at) }}</dd></div>
                        <div v-if="d.description"><dt class="text-xs text-slate-500">الوصف</dt><dd class="whitespace-pre-line text-slate-700">{{ d.description }}</dd></div>
                    </dl>
                </div>

                <div class="card p-5">
                    <h3 class="mb-3 font-semibold text-navy">قرارات العميل</h3>
                    <ul v-if="reviews.length" class="space-y-3 text-sm">
                        <li v-for="r in reviews" :key="r.id">
                            <p class="text-xs text-slate-500"><span class="font-medium" :class="r.decision === 'approved' ? 'text-emerald-700' : 'text-amber-700'">{{ { approved: 'اعتماد', changes: 'طلب تعديل', reopened: 'إعادة فتح بعد الاعتماد' }[r.decision] ?? r.decision }}</span>
                                <template v-if="r.version"> ن{{ r.version }}</template> · {{ r.author }}<template v-if="r.via === 'link'"> (رابط)</template> · {{ formatDateTime(r.created_at) }}</p>
                            <p v-if="r.note" class="whitespace-pre-line text-slate-700">{{ r.note }}</p>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-slate-500">لا قرارات بعد.</p>
                </div>
            </aside>
        </div>

        <Modal v-model="editing" title="تعديل التسليم">
            <form class="space-y-4 p-6" @submit.prevent="save">
                <DeliverableForm :form="f" :task-options="taskOptions" :schedule-options="scheduleOptions" />
                <div class="flex justify-end gap-2"><Btn variant="ghost" @click="editing = false">إلغاء</Btn><Btn type="submit" :loading="f.processing">حفظ</Btn></div>
            </form>
        </Modal>
    </AppLayout>
</template>
