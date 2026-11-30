<script setup>
// Deliverables tab of the project workspace: what goes to the client for approval, and where each stands.
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Plus, PackageCheck, AlertTriangle, FileImage, FileVideo, FileText, File as FileIcon } from '@lucide/vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import DeliverableForm from '@/components/projects/DeliverableForm.vue';
import { formatDate } from '@/lib/format';
import { deliverableTone, roundsLabel } from '@/lib/portal';

const props = defineProps({ project: Object, deliverables: Array, statuses: Object, taskOptions: Array, scheduleOptions: Array, canEdit: Boolean });
const open = ref(false);
const f = useForm({ title: '', description: '', due_date: '', task_id: '', contract_schedule_id: '', revisions_allowed: '', files: [] });
const create = () => f.post(`/projects/${props.project.id}/deliverables`, { forceFormData: true, onSuccess: () => { open.value = false; f.reset(); } });
const icon = { image: FileImage, video: FileVideo, pdf: FileText, other: FileIcon };
</script>

<template>
    <div class="card overflow-hidden">
        <div class="flex items-center gap-2 border-b border-slate-100 px-5 py-3.5">
            <PackageCheck class="size-4 text-slate-400" /><h3 class="me-auto font-semibold text-navy">التسليمات</h3>
            <span class="hidden text-xs text-slate-500 sm:inline">ما يُرسل للعميل لمراجعته واعتماده من بوابته</span>
            <Btn v-if="canEdit" size="sm" @click="open = true"><Plus class="size-4" /> تسليم</Btn>
        </div>
        <ul v-if="deliverables.length" class="divide-y divide-slate-100">
            <li v-for="d in deliverables" :key="d.id">
                <Link :href="`/projects/${project.id}/deliverables/${d.id}`" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                    <component :is="icon[d.file?.kind ?? 'other']" class="size-5 shrink-0 text-slate-400" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-800">{{ d.title }}</p>
                        <p class="text-xs text-slate-500">
                            <template v-if="d.file">ن{{ d.file.version }}<template v-if="d.files_count > 1"> · {{ d.files_count }} ملفات</template></template><template v-else>بلا ملف بعد</template>
                            <template v-if="d.due_date"> · موعد {{ formatDate(d.due_date) }}</template>
                            <template v-if="d.sent_at"> · أُرسل {{ formatDate(d.sent_at) }}</template>
                        </p>
                    </div>
                    <span v-if="roundsLabel(d)" class="hidden items-center gap-1 text-xs sm:flex" :class="d.over ? 'text-red-600' : 'text-slate-500'"><AlertTriangle v-if="d.over" class="size-3.5" />{{ roundsLabel(d) }}</span>
                    <Badge v-if="d.overdue" tone="red">متأخر</Badge>
                    <Badge :tone="deliverableTone[d.status]">{{ statuses[d.status] }}</Badge>
                </Link>
            </li>
        </ul>
        <p v-else class="px-5 py-8 text-center text-sm text-slate-500">لا تسليمات بعد. أضف تسليماً، ارفع ملفه، ثم أرسله للعميل ليراجعه ويعتمده من بوابته.</p>

        <Modal v-model="open" title="تسليم جديد">
            <form class="space-y-4 p-6" @submit.prevent="create">
                <DeliverableForm :form="f" :task-options="taskOptions" :schedule-options="scheduleOptions" with-files />
                <div class="flex justify-end gap-2"><Btn variant="ghost" @click="open = false">إلغاء</Btn><Btn type="submit" :loading="f.processing">إضافة</Btn></div>
            </form>
        </Modal>
    </div>
</template>
