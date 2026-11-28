<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { ChevronRight, ChevronLeft, Plus, Pencil, Trash2, Settings2, AlertTriangle, X } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Avatar from '@/components/Avatar.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { hoursLabel, shiftMonth, thisMonth, weekday } from '@/lib/hr';

const props = defineProps({ date: String, month: String, board: Array, report: Array, focus: Object, settings: Object, can: Object });
const keep = { preserveScroll: true, preserveState: true };
const today = new Date().toISOString().slice(0, 10);
const visit = (params) => router.get('/hr/attendance', { date: props.date, month: props.month, user: props.focus?.id, ...params }, { preserveScroll: true });

const counts = computed(() => ({
    in: props.board.filter((b) => b.open).length,
    came: props.board.filter((b) => b.first_in).length,
    late: props.board.filter((b) => b.late).length,
    leave: props.board.filter((b) => b.leave).length,
    absent: props.board.filter((b) => b.work_day && !b.first_in && !b.leave).length,
}));
const state = (b) => (b.leave ? ['sky', b.leave.name] : b.open ? ['green', 'حاضر الآن'] : b.first_in ? ['navy', 'انصرف'] : !b.work_day ? ['slate', 'عطلة'] : ['red', props.date < today ? 'غائب' : 'لم يحضر بعد']);

const editing = ref(false);
const s = useForm({ id: null, user_id: null, check_in_at: '', check_out_at: '', note: '' });
function edit(session = null, day = null) {
    s.clearErrors();
    Object.assign(s, session
        ? { id: session.id, user_id: props.focus.id, check_in_at: session.in, check_out_at: session.out ?? '', note: session.note ?? '' }
        : { id: null, user_id: props.focus.id, check_in_at: `${day}T${props.settings.work_start}`, check_out_at: '', note: '' });
    editing.value = true;
}
function save() {
    s.transform((d) => ({ ...d, check_out_at: d.check_out_at || null }));
    const done = { ...keep, onSuccess: () => (editing.value = false) };
    s.id ? s.put(`/hr/attendance/${s.id}`, done) : s.post('/hr/attendance', done);
}
const remove = (session) => confirm('حذف هذه الجلسة؟') && router.delete(`/hr/attendance/${session.id}`, keep);

const setOpen = ref(false);
const cfg = useForm({ work_start: props.settings.work_start, late_grace: props.settings.late_grace, office_ips: props.settings.office_ips.join('\n') });
const saveCfg = () => cfg.transform((d) => ({ ...d, office_ips: d.office_ips.split(/[\s,]+/).filter(Boolean) })).put('/hr/attendance-settings', { ...keep, onSuccess: () => (setOpen.value = false) });
</script>

<template>
    <AppLayout title="الحضور">
        <PageHeader title="الموارد البشرية" subtitle="من حضر اليوم، ومن تأخر أو غاب، وتقرير الشهر لكل موظف.">
            <template #actions><Btn v-if="can.settings" variant="secondary" @click="setOpen = true"><Settings2 class="size-4" /> إعدادات الحضور</Btn></template>
        </PageHeader>
        <HrTabs />

        <div class="card mb-6 overflow-hidden">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3">
                <h2 class="font-semibold text-navy">لوحة اليوم</h2>
                <input type="date" :value="date" :max="today" class="field-input w-auto py-1.5" @change="visit({ date: $event.target.value })" />
                <div class="ms-auto flex flex-wrap gap-2 text-xs">
                    <Badge tone="green">حاضر الآن {{ counts.in }}</Badge><Badge tone="navy">حضر {{ counts.came }}</Badge>
                    <Badge tone="amber">تأخير {{ counts.late }}</Badge><Badge tone="sky">إجازة {{ counts.leave }}</Badge><Badge tone="red">لم يحضر {{ counts.absent }}</Badge>
                </div>
            </div>
            <div class="grid gap-px bg-slate-100 sm:grid-cols-2 lg:grid-cols-4">
                <button v-for="b in board" :key="b.id" type="button" class="flex items-center gap-3 bg-white p-4 text-start hover:bg-slate-50" @click="visit({ user: b.id })">
                    <span class="relative"><Avatar :name="b.name" size="size-9 text-xs" /><span v-if="b.online" class="absolute -bottom-0.5 -end-0.5 size-3 rounded-full bg-emerald-500 ring-2 ring-white" title="متصل الآن" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">{{ b.name }}</p>
                        <p class="num text-xs text-slate-500">{{ b.first_in || '—' }} → {{ b.open ? '…' : b.last_out || '—' }} · {{ hoursLabel(b.minutes) }}</p>
                    </div>
                    <div class="flex flex-col items-end gap-1"><Badge :tone="state(b)[0]">{{ state(b)[1] }}</Badge><Badge v-if="b.late" tone="amber">متأخر</Badge></div>
                </button>
            </div>
        </div>

        <div class="grid gap-6" :class="focus ? 'lg:grid-cols-5' : ''">
            <div class="card overflow-hidden" :class="focus ? 'lg:col-span-2' : ''">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                    <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100" @click="visit({ month: shiftMonth(month, -1) })"><ChevronRight class="size-4" /></button>
                    <span class="font-semibold text-navy">تقرير <span class="num">{{ month }}</span></span>
                    <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100 disabled:opacity-30" :disabled="month >= thisMonth()" @click="visit({ month: shiftMonth(month, 1) })"><ChevronLeft class="size-4" /></button>
                </div>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>الموظف</th><th>حضور</th><th>الساعات</th><th>تأخير</th><th>غياب</th><th>إجازة</th></tr></thead>
                        <tbody>
                            <tr v-for="r in report" :key="r.id" class="cursor-pointer" :class="focus?.id === r.id ? 'bg-navy-50' : ''" @click="visit({ user: r.id })">
                                <td class="font-medium">{{ r.name }}</td>
                                <td class="num">{{ r.present }}</td>
                                <td class="num">{{ hoursLabel(r.minutes) }}</td>
                                <td class="num" :class="r.late ? 'text-amber-600' : ''">{{ r.late }}</td>
                                <td class="num" :class="r.absent ? 'text-red-600' : ''">{{ r.absent }}</td>
                                <td class="num">{{ r.leave }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="focus" class="card overflow-hidden lg:col-span-3">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                    <h3 class="font-semibold text-navy">{{ focus.name }} · <span class="num">{{ month }}</span></h3>
                    <button type="button" class="text-slate-400 hover:text-slate-700" @click="visit({ user: undefined })"><X class="size-4" /></button>
                </div>
                <div class="max-h-[34rem] overflow-y-auto">
                    <table class="tbl">
                        <thead><tr><th>اليوم</th><th>الجلسات</th><th>المدة</th><th /></tr></thead>
                        <tbody>
                            <tr v-for="d in focus.days" :key="d.date" :class="!d.work_day ? 'bg-slate-50/60' : ''">
                                <td class="whitespace-nowrap"><span class="num">{{ d.date }}</span><p class="text-xs text-slate-500">{{ weekday(d.date) }}</p></td>
                                <td>
                                    <div v-for="x in d.sessions" :key="x.id" class="group flex items-center gap-2 text-sm">
                                        <span class="num">{{ x.in.slice(11) }} → {{ x.out ? x.out.slice(11) : '…' }}</span>
                                        <AlertTriangle v-if="x.auto_closed" class="size-3.5 text-amber-600" title="أُغلقت تلقائياً" />
                                        <span v-if="x.note" class="text-xs text-slate-400">{{ x.note }}</span>
                                        <template v-if="focus.can_edit">
                                            <button type="button" class="text-slate-300 opacity-0 hover:text-brand group-hover:opacity-100" @click="edit(x)"><Pencil class="size-3.5" /></button>
                                            <button type="button" class="text-slate-300 opacity-0 hover:text-red-600 group-hover:opacity-100" @click="remove(x)"><Trash2 class="size-3.5" /></button>
                                        </template>
                                    </div>
                                    <Badge v-if="d.leave" tone="sky">{{ d.leave.name }}</Badge>
                                    <Badge v-if="d.absent" tone="red">غياب</Badge>
                                    <Badge v-if="d.late" tone="amber">تأخير</Badge>
                                </td>
                                <td class="num">{{ d.minutes ? hoursLabel(d.minutes) : '—' }}</td>
                                <td><button v-if="focus.can_edit" type="button" class="text-slate-400 hover:text-brand" title="إضافة جلسة" @click="edit(null, d.date)"><Plus class="size-4" /></button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <Modal v-model="editing" :title="s.id ? 'تعديل جلسة' : 'إضافة جلسة'">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الحضور" id="ci" :error="s.errors.check_in_at" required><input id="ci" v-model="s.check_in_at" type="datetime-local" class="field-input" /></Field>
                <Field label="الانصراف" id="co" :error="s.errors.check_out_at"><input id="co" v-model="s.check_out_at" type="datetime-local" class="field-input" /></Field>
                <Field label="ملاحظة" id="cn" class="sm:col-span-2" hint="سبب التعديل"><input id="cn" v-model="s.note" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="editing = false">تراجع</Btn><Btn :loading="s.processing" @click="save">حفظ</Btn></template>
        </Modal>

        <Modal v-model="setOpen" title="إعدادات الحضور">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="بداية الدوام" id="ws" :error="cfg.errors.work_start"><input id="ws" v-model="cfg.work_start" type="time" class="field-input" /></Field>
                <Field label="دقائق السماح قبل احتساب التأخير" id="lg" :error="cfg.errors.late_grace"><input id="lg" v-model="cfg.late_grace" type="number" min="0" class="field-input" /></Field>
                <Field label="عناوين IP لشبكة المكتب" id="ip" class="sm:col-span-2" :error="cfg.errors['office_ips.0']" hint="سطر لكل عنوان. اتركه فارغاً للسماح بالتسجيل من أي مكان (العمل عن بعد).">
                    <textarea id="ip" v-model="cfg.office_ips" rows="3" dir="ltr" class="field-input font-mono text-sm" />
                </Field>
            </div>
            <template #footer><Btn variant="secondary" @click="setOpen = false">تراجع</Btn><Btn :loading="cfg.processing" @click="saveCfg">حفظ</Btn></template>
        </Modal>
    </AppLayout>
</template>
