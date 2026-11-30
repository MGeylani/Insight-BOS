<script setup>
// Create / edit an announcement (in a modal).
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Btn from '@/components/Btn.vue';
import Toggle from '@/components/Toggle.vue';
import RichEditor from '@/components/RichEditor.vue';
import PeoplePicker from '@/components/tasks/PeoplePicker.vue';

const open = defineModel({ type: Boolean, default: false });
const props = defineProps({ options: Object, announcement: { type: Object, default: null } });
const blank = () => ({ title: '', body: null, kind: 'news', audience: 'all', audience_ids: [], pinned: false, pinned_until: null, requires_ack: false, ack_due: null, mode: 'publish', publish_at: null });
const form = useForm(blank());
watch(open, (v) => {
    if (!v) return;
    form.clearErrors();
    const a = props.announcement;
    Object.assign(form, a ? {
        title: a.title, body: a.body, kind: a.kind, audience: a.audience_value, audience_ids: a.audience_ids ?? [],
        pinned: a.pinned, pinned_until: a.pinned_until, requires_ack: a.requires_ack, ack_due: a.ack_due,
        // An unpublished one keeps its state unless changed here.
        mode: a.state === 'scheduled' ? 'schedule' : a.state === 'draft' ? 'draft' : 'publish', publish_at: a.publish_at ?? null,
    } : blank());
});
watch(() => form.audience, (v, old) => { if (old && v !== old) form.audience_ids = []; });
// Timing can be chosen for a new announcement and for one not published yet.
const unpublished = computed(() => !props.announcement || props.announcement.state !== 'published');
const groups = computed(() => (form.audience === 'departments' ? props.options.departments : form.audience === 'teams' ? props.options.teams : []));
const toggleGroup = (id) => { form.audience_ids = form.audience_ids.includes(id) ? form.audience_ids.filter((x) => x !== id) : [...form.audience_ids, id]; };
const save = () => (props.announcement
    ? form.put(`/announcements/${props.announcement.id}`, { preserveScroll: true, onSuccess: () => (open.value = false) })
    : form.post('/announcements', { onSuccess: () => (open.value = false) }));
</script>

<template>
    <Modal v-model="open" :title="announcement ? 'تعديل الإعلان' : 'إعلان جديد'" wide>
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-[1fr_10rem]">
                <Field label="العنوان" id="an-t" :error="form.errors.title" required><input id="an-t" v-model="form.title" class="field-input" maxlength="255" /></Field>
                <Field label="النوع" id="an-k"><select id="an-k" v-model="form.kind" class="field-input"><option v-for="(l, k) in options.kinds" :key="k" :value="k">{{ l }}</option></select></Field>
            </div>
            <Field label="النص" id="an-b" :error="form.errors.body"><RichEditor v-model="form.body" :users="options.people" placeholder="نص الإعلان…" /></Field>
            <Field label="يصل إلى" id="an-a" :error="form.errors.audience_ids">
                <div class="flex flex-wrap gap-1.5">
                    <button v-for="(l, k) in options.audiences" :key="k" type="button" class="rounded-full border px-3 py-1 text-sm"
                        :class="form.audience === k ? 'border-brand bg-brand/10 text-navy' : 'border-slate-200 text-slate-600 hover:border-slate-300'" @click="form.audience = k">{{ l }}</button>
                </div>
                <div v-if="groups.length" class="mt-2 flex flex-wrap gap-1.5">
                    <button v-for="g in groups" :key="g.id" type="button" class="rounded-lg border px-2.5 py-1 text-xs"
                        :class="form.audience_ids.includes(g.id) ? 'border-navy bg-navy text-white' : 'border-slate-200 text-slate-600'" @click="toggleGroup(g.id)">{{ g.name }}</button>
                </div>
                <p v-else-if="['departments', 'teams'].includes(form.audience)" class="mt-2 text-xs text-slate-500">لا توجد {{ form.audience === 'teams' ? 'فرق' : 'أقسام' }} بعد (من الموارد البشرية ← الهيكل).</p>
                <div v-if="form.audience === 'users'" class="mt-2"><PeoplePicker v-model="form.audience_ids" :users="options.people" editable :max="10" placeholder="اختر الأشخاص" /></div>
            </Field>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2 rounded-xl border border-slate-200 p-3">
                    <Toggle v-model="form.pinned" label="تثبيت في الأعلى وفي لوحة القيادة" />
                    <Field v-if="form.pinned" label="مثبّت حتى (اختياري)" id="an-pu"><input id="an-pu" v-model="form.pinned_until" type="date" class="field-input" /></Field>
                </div>
                <div class="space-y-2 rounded-xl border border-slate-200 p-3">
                    <Toggle v-model="form.requires_ack" label="يحتاج تأكيد اطلاع" />
                    <Field v-if="form.requires_ack" label="آخر موعد للتأكيد (اختياري)" id="an-ad"><input id="an-ad" v-model="form.ack_due" type="date" class="field-input" /></Field>
                </div>
            </div>
            <div v-if="unpublished" class="space-y-2 rounded-xl border border-slate-200 p-3">
                <p class="text-sm font-medium text-slate-700">النشر</p>
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-1.5"><input v-model="form.mode" type="radio" value="publish" /> الآن</label>
                    <label class="flex items-center gap-1.5"><input v-model="form.mode" type="radio" value="draft" /> حفظ مسودة</label>
                    <label class="flex items-center gap-1.5"><input v-model="form.mode" type="radio" value="schedule" /> جدولة</label>
                </div>
                <Field v-if="form.mode === 'schedule'" label="تاريخ ووقت النشر" id="an-at" :error="form.errors.publish_at">
                    <input id="an-at" v-model="form.publish_at" type="datetime-local" class="field-input w-auto" />
                </Field>
            </div>
            <p class="text-xs text-slate-500">يصل إشعار لكل من في الجمهور عند النشر. الملفات (PDF وغيرها) تُرفق من صفحة الإعلان بعد نشره.</p>
        </div>
        <template #footer>
            <Btn variant="secondary" @click="open = false">إلغاء</Btn>
            <Btn :loading="form.processing" @click="save">{{ !unpublished ? 'حفظ' : { publish: 'نشر', draft: 'حفظ المسودة', schedule: 'جدولة' }[form.mode] }}</Btn>
        </template>
    </Modal>
</template>
