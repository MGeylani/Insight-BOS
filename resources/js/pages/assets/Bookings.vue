<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';
import arLocale from '@fullcalendar/core/locales/ar';
import { Plus } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import AssetTabs from '@/components/assets/AssetTabs.vue';

const props = defineProps({ month: String, asset: Number, bookings: Array, assets: Array, projects: Array, people: Array });
const palette = ['#0082F6', '#864690', '#00BEF2', '#481C4E', '#0e7490', '#b45309', '#047857', '#be123c'];
const events = computed(() => props.bookings.map((b) => ({
    id: String(b.id), title: `${b.asset} — ${b.user}`, start: b.start, end: b.end,
    backgroundColor: palette[b.asset_id % palette.length], borderColor: palette[b.asset_id % palette.length], extendedProps: { b },
})));

const open = ref(false);
const pad = (n) => String(n).padStart(2, '0');
const local = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
const form = useForm({ asset_ids: props.asset ? [props.asset] : [], starts_at: '', ends_at: '', project_id: '', purpose: '', user_id: '' });
function newBooking(start = null, end = null) {
    form.clearErrors();
    const s = start ?? new Date(new Date().setHours(9, 0, 0, 0) + 86400000);
    form.starts_at = local(s);
    form.ends_at = local(end ?? new Date(s.getTime() + 8 * 3600000));
    open.value = true;
}
const save = () => form.transform((d) => ({ ...d, project_id: d.project_id || null, user_id: d.user_id || null })).post('/assets/bookings', { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false; form.reset('purpose', 'project_id'); } });

const picked = ref(null);
const cancel = () => router.post(`/assets/bookings/${picked.value.id}/cancel`, {}, { preserveScroll: true, preserveState: true, onSuccess: () => (picked.value = null) });
const filter = (id) => router.get('/assets/bookings', { month: props.month, asset: id || undefined }, { preserveState: true });

const options = computed(() => ({
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
    locale: arLocale, direction: 'rtl', firstDay: 6, height: 'auto',
    initialView: 'dayGridMonth', initialDate: `${props.month}-01`,
    headerToolbar: { start: 'prev,next today', center: 'title', end: 'dayGridMonth,timeGridWeek' },
    events: events.value, selectable: true, dayMaxEvents: 4,
    select: (i) => newBooking(i.allDay ? new Date(i.start.setHours(9)) : i.start, i.allDay ? new Date(new Date(i.end.getTime() - 86400000).setHours(17)) : i.end),
    eventClick: (i) => (picked.value = i.event.extendedProps.b),
    datesSet: (i) => {
        const mid = new Date((i.start.getTime() + i.end.getTime()) / 2);
        const m = `${mid.getFullYear()}-${pad(mid.getMonth() + 1)}`;
        if (m !== props.month) router.get('/assets/bookings', { month: m, asset: props.asset || undefined }, { preserveState: true, preserveScroll: true });
    },
}));
if (props.asset) setTimeout(() => newBooking(), 0);
</script>

<template>
    <AppLayout title="حجز المعدات">
        <PageHeader title="الأصول والعهد" subtitle="احجز المعدات لجلسة تصوير أو مشروع؛ لا يمكن حجز قطعة مرتين في الوقت نفسه.">
            <template #actions><Btn @click="newBooking()"><Plus class="size-4" /> حجز</Btn></template>
        </PageHeader>
        <AssetTabs />

        <div class="card p-4">
            <div class="mb-3 flex justify-end">
                <select :value="asset ?? ''" class="field-input w-auto py-1.5" @change="filter($event.target.value)">
                    <option value="">كل المعدات</option><option v-for="a in assets" :key="a.id" :value="a.id">{{ a.tag }} · {{ a.name }}</option>
                </select>
            </div>
            <FullCalendar :options="options" />
        </div>

        <Modal v-model="open" title="حجز معدات">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <p class="field-label">المعدات</p>
                    <div class="grid max-h-52 grid-cols-1 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 sm:grid-cols-2">
                        <label v-for="a in assets" :key="a.id" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50">
                            <input v-model="form.asset_ids" type="checkbox" :value="a.id" class="rounded border-slate-300 text-brand" />
                            <span class="num text-xs text-slate-500">{{ a.tag }}</span><span class="truncate">{{ a.name }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors.asset_ids" class="field-error">اختر قطعة واحدة على الأقل.</p>
                </div>
                <Field label="من" id="bs" :error="form.errors.starts_at"><input id="bs" v-model="form.starts_at" type="datetime-local" class="field-input" /></Field>
                <Field label="إلى" id="be" :error="form.errors.ends_at"><input id="be" v-model="form.ends_at" type="datetime-local" class="field-input" /></Field>
                <Field label="المشروع" id="bp"><select id="bp" v-model="form.project_id" class="field-input"><option value="">—</option><option v-for="p in projects" :key="p.id" :value="p.id">{{ p.number }} · {{ p.name }}</option></select></Field>
                <Field label="المستخدم" id="bu" hint="فارغ = أنت"><select id="bu" v-model="form.user_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select></Field>
                <Field label="الغرض" id="bg" class="sm:col-span-2"><input id="bg" v-model="form.purpose" placeholder="تصوير بوث ULFED في معرض STK" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="open = false">تراجع</Btn><Btn :loading="form.processing" @click="save">حجز</Btn></template>
        </Modal>

        <Modal :model-value="!!picked" :title="picked?.asset ?? ''" @update:model-value="picked = null">
            <dl v-if="picked" class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">المستخدم</dt><dd>{{ picked.user }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">من</dt><dd class="num">{{ picked.start.replace('T', ' ') }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">إلى</dt><dd class="num">{{ picked.end.replace('T', ' ') }}</dd></div>
                <div v-if="picked.project" class="flex justify-between"><dt class="text-slate-500">المشروع</dt><dd>{{ picked.project }}</dd></div>
                <div v-if="picked.purpose"><dt class="text-slate-500">الغرض</dt><dd>{{ picked.purpose }}</dd></div>
            </dl>
            <template #footer><Btn variant="secondary" @click="picked = null">إغلاق</Btn><Btn v-if="picked?.can_cancel" variant="danger" @click="cancel">إلغاء الحجز</Btn></template>
        </Modal>
    </AppLayout>
</template>
