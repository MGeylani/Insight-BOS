<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Check, X, ChevronRight, ChevronLeft, Settings2, Plus, Pencil } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { leaveTone, shiftMonth } from '@/lib/hr';

const props = defineProps({
    status: String, month: String, year: Number, people: Array, requests: Array, calendar: Array, focus: Object,
    pending_count: Number, types: Array, kinds: Object, periods: Object, units: Object, statuses: Object, can: Object,
});
const keep = { preserveScroll: true, preserveState: true };
const visit = (p) => router.get('/hr/leaves', { status: props.status, month: props.month, user: props.focus?.id, year: props.year, ...p }, { preserveScroll: true });

// Absence calendar: people × days of the month.
const monthDays = computed(() => {
    const [y, m] = props.month.split('-').map(Number);
    const n = new Date(y, m, 0).getDate();
    return Array.from({ length: n }, (_, i) => {
        const d = new Date(y, m - 1, i + 1);
        return { date: `${props.month}-${String(i + 1).padStart(2, '0')}`, day: i + 1, weekend: d.getDay() === 5 };
    });
});
const calPeople = computed(() => props.people.filter((p) => props.calendar.some((c) => c.user_id === p.id)));
const cell = (uid, date) => props.calendar.find((c) => c.user_id === uid && c.start <= date && c.end >= date);

const approve = (r) => router.post(`/hr/leaves/${r.id}/approve`, {}, keep);
const rejecting = ref(null);
const rej = useForm({ note: '' });
const reject = () => rej.post(`/hr/leaves/${rejecting.value.id}/reject`, { ...keep, onSuccess: () => { rejecting.value = null; rej.reset(); } });
const cancel = (r) => confirm(`إلغاء إجازة ${r.name} المعتمدة؟`) && router.post(`/hr/leaves/${r.id}/cancel`, {}, keep);

const typesOpen = ref(false);
const blankType = { id: null, name: '', kind: 'vacation', period: 'yearly', unit: 'day', color: '#0082F6', days_per_year: '', counts_lateness: false, is_paid: true, is_active: true };
const typeForm = useForm({ ...blankType });
const editType = (t = null) => {
    typeForm.clearErrors();
    Object.assign(typeForm, t ? { ...blankType, ...t, days_per_year: t.days_per_year ?? '' } : { ...blankType });
};
const saveType = () => {
    typeForm.transform((d) => ({ ...d, days_per_year: d.days_per_year === '' ? null : d.days_per_year }));
    typeForm.id ? typeForm.put(`/hr/leave-types/${typeForm.id}`, { ...keep, onSuccess: () => editType() }) : typeForm.post('/hr/leave-types', { ...keep, onSuccess: () => editType() });
};
const setAllowance = (b) => {
    const v = prompt(`رصيد «${b.name}» لسنة ${props.year} (اتركه فارغاً للعودة إلى الافتراضي):`, b.allowance ?? '');
    if (v === null) return;
    router.post(`/hr/leave-allowances/${props.focus.id}`, { leave_type_id: b.type_id, year: props.year, days: v === '' ? null : v }, keep);
};
</script>

<template>
    <AppLayout title="الإجازات">
        <PageHeader title="الموارد البشرية" subtitle="طلبات الإجازة واعتمادها، تقويم غياب الفريق، والأرصدة.">
            <template #actions><Btn v-if="can.manage" variant="secondary" @click="typesOpen = true; editType()"><Settings2 class="size-4" /> أنواع الإجازات</Btn></template>
        </PageHeader>
        <HrTabs />

        <div class="card mb-6 overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100" @click="visit({ month: shiftMonth(month, -1) })"><ChevronRight class="size-4" /></button>
                <span class="font-semibold text-navy">تقويم الغياب · <span class="num">{{ month }}</span></span>
                <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100" @click="visit({ month: shiftMonth(month, 1) })"><ChevronLeft class="size-4" /></button>
            </div>
            <div v-if="calPeople.length" class="overflow-x-auto">
                <table class="w-full border-collapse text-xs">
                    <thead><tr><th class="sticky start-0 bg-white px-3 py-2 text-start font-medium text-slate-500">الموظف</th><th v-for="d in monthDays" :key="d.date" class="num w-7 py-2 font-normal" :class="d.weekend ? 'text-slate-300' : 'text-slate-500'">{{ d.day }}</th></tr></thead>
                    <tbody>
                        <tr v-for="p in calPeople" :key="p.id" class="border-t border-slate-100">
                            <td class="sticky start-0 whitespace-nowrap bg-white px-3 py-1.5 font-medium">{{ p.name }}</td>
                            <td v-for="d in monthDays" :key="d.date" class="p-0.5" :class="d.weekend ? 'bg-slate-50' : ''">
                                <div v-if="cell(p.id, d.date)" class="h-5 rounded" :title="`${cell(p.id, d.date).type}${cell(p.id, d.date).pending ? ' (بانتظار الاعتماد)' : ''}`"
                                    :style="{ background: cell(p.id, d.date).color, opacity: cell(p.id, d.date).pending ? 0.4 : 1 }" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="px-5 py-6 text-sm text-slate-500">لا إجازات في هذا الشهر.</p>
        </div>

        <div class="grid gap-6" :class="focus ? 'lg:grid-cols-3' : ''">
            <div class="card overflow-hidden" :class="focus ? 'lg:col-span-2' : ''">
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-5 py-3">
                    <button v-for="(l, k) in { pending: 'بانتظار الاعتماد', approved: 'معتمدة', rejected: 'مرفوضة', all: 'الكل' }" :key="k" type="button"
                        class="rounded-lg px-3 py-1.5 text-sm" :class="status === k ? 'bg-navy text-white' : 'text-slate-600 hover:bg-slate-100'" @click="visit({ status: k })">
                        {{ l }}<span v-if="k === 'pending' && pending_count" class="num ms-1 rounded-full bg-amber-400 px-1.5 text-xs text-navy-900">{{ pending_count }}</span>
                    </button>
                    <select :value="focus?.id ?? ''" class="field-input ms-auto w-auto py-1.5" @change="visit({ user: $event.target.value || undefined })">
                        <option value="">كل الموظفين</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table v-if="requests.length" class="tbl">
                        <thead><tr><th>الموظف</th><th>النوع</th><th>الفترة</th><th>الأيام</th><th>الحالة</th><th /></tr></thead>
                        <tbody>
                            <tr v-for="r in requests" :key="r.id">
                                <td class="font-medium">{{ r.name }}<p v-if="r.reason" class="text-xs font-normal text-slate-500">{{ r.reason }}</p></td>
                                <td><span class="me-1 inline-block size-2 rounded-full" :style="{ background: r.color }" />{{ r.type }}</td>
                                <td class="num whitespace-nowrap text-sm">{{ r.starts_on }}<template v-if="r.minutes"> {{ r.start_time }}–{{ r.end_time }}</template><template v-else-if="r.ends_on !== r.starts_on"> → {{ r.ends_on }}</template></td>
                                <td class="num">{{ r.minutes ? +(r.minutes / 60).toFixed(2) + ' س' : r.days }}</td>
                                <td><Badge :tone="leaveTone[r.status]">{{ statuses[r.status] }}</Badge><p v-if="r.decision_note" class="mt-0.5 max-w-48 text-xs text-slate-500">{{ r.decision_note }}</p></td>
                                <td class="whitespace-nowrap">
                                    <template v-if="r.can_decide">
                                        <Btn size="sm" @click="approve(r)"><Check class="size-3.5" /> اعتماد</Btn>
                                        <Btn size="sm" variant="secondary" class="ms-1" @click="rejecting = r"><X class="size-3.5" /> رفض</Btn>
                                    </template>
                                    <button v-else-if="r.can_cancel" type="button" class="text-xs text-red-600 hover:underline" @click="cancel(r)">إلغاء</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <EmptyState v-else title="لا طلبات" text="لا شيء هنا بهذا الفلتر." />
                </div>
            </div>

            <div v-if="focus" class="card p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold text-navy">أرصدة {{ focus.name }}</h3>
                    <div class="flex items-center gap-1 text-sm"><button type="button" class="rounded p-1 hover:bg-slate-100" @click="visit({ year: year - 1 })"><ChevronRight class="size-4" /></button><span class="num">{{ year }}</span><button type="button" class="rounded p-1 hover:bg-slate-100" @click="visit({ year: year + 1 })"><ChevronLeft class="size-4" /></button></div>
                </div>
                <ul class="space-y-3">
                    <li v-for="b in focus.balances" :key="b.type_id" class="flex items-center gap-3 text-sm">
                        <span class="size-2.5 rounded-full" :style="{ background: b.color }" />
                        <span class="flex-1">{{ b.name }}</span>
                        <span class="num text-xs text-slate-500">{{ b.used }}{{ b.pending ? ` + ${b.pending}` : '' }} / {{ b.allowance ?? '∞' }} {{ b.unit === 'hour' ? 'س' : 'ي' }}{{ b.period === 'monthly' ? ' · ' + b.window : '' }}</span>
                        <span class="num w-10 text-end font-semibold">{{ b.remaining ?? '∞' }}</span>
                        <button v-if="can.manage" type="button" class="text-slate-400 hover:text-brand" title="تعديل رصيد هذه السنة" @click="setAllowance(b)"><Pencil class="size-3.5" /></button>
                    </li>
                </ul>
                <p class="mt-3 text-xs text-slate-500">المستخدم + المعلّق / الرصيد. الرصيد الخاص بالموظف (ترحيل، أقدمية) يحل محل الافتراضي لتلك السنة.</p>
            </div>
        </div>

        <Modal :model-value="!!rejecting" title="رفض طلب الإجازة" @update:model-value="rejecting = null">
            <Field label="السبب" id="rn" :error="rej.errors.note" required><textarea id="rn" v-model="rej.note" rows="3" class="field-input" /></Field>
            <template #footer><Btn variant="secondary" @click="rejecting = null">تراجع</Btn><Btn variant="danger" :loading="rej.processing" @click="reject">رفض</Btn></template>
        </Modal>

        <Modal v-model="typesOpen" title="أنواع الإجازات">
            <ul class="mb-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                <li v-for="t in types" :key="t.id" class="flex items-center gap-3 px-3 py-2 text-sm" :class="!t.is_active ? 'opacity-50' : ''">
                    <span class="size-3 rounded-full" :style="{ background: t.color }" />
                    <span class="flex-1">{{ t.name }} <span class="text-xs text-slate-500">· {{ kinds[t.kind] }}{{ t.is_paid ? '' : ' · بدون أجر' }}{{ t.counts_lateness ? ' · يُخصم منه التأخير' : '' }}</span></span>
                    <span class="num text-xs text-slate-500">{{ t.days_per_year ?? '∞' }} {{ t.unit === 'hour' ? 'ساعة' : 'يوم' }}/{{ t.period === 'monthly' ? 'شهر' : 'سنة' }}</span>
                    <button type="button" class="text-slate-400 hover:text-brand" @click="editType(t)"><Pencil class="size-3.5" /></button>
                </li>
            </ul>
            <div class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-2">
                <Field label="الاسم" id="tn" :error="typeForm.errors.name"><input id="tn" v-model="typeForm.name" class="field-input" /></Field>
                <Field label="الفئة" id="tk"><select id="tk" v-model="typeForm.kind" class="field-input"><option v-for="(l, k) in kinds" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field label="الاحتساب" id="tp"><select id="tp" v-model="typeForm.period" class="field-input"><option v-for="(l, k) in periods" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field label="الوحدة" id="tu"><select id="tu" v-model="typeForm.unit" class="field-input"><option v-for="(l, k) in units" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field :label="`الرصيد لكل ${typeForm.period === 'monthly' ? 'شهر' : 'سنة'} (${typeForm.unit === 'hour' ? 'ساعات' : 'أيام'})`" id="td" hint="فارغ = بلا حد"><input id="td" v-model="typeForm.days_per_year" type="number" step="0.5" min="0" class="field-input" /></Field>
                <Field label="اللون" id="tc"><input id="tc" v-model="typeForm.color" type="color" class="field-input h-10 p-1" /></Field>
                <div class="flex flex-wrap gap-6 sm:col-span-2"><Toggle v-model="typeForm.is_paid" label="مدفوعة" /><Toggle v-model="typeForm.is_active" label="مفعّلة" /><Toggle v-if="typeForm.period === 'monthly'" v-model="typeForm.counts_lateness" label="يُخصم منه التأخير (إن فُعّل في الإعدادات)" /></div>
            </div>
            <template #footer>
                <Btn v-if="typeForm.id" variant="ghost" @click="editType()"><Plus class="size-4" /> نوع جديد</Btn>
                <Btn variant="secondary" @click="typesOpen = false">إغلاق</Btn>
                <Btn :loading="typeForm.processing" @click="saveType">{{ typeForm.id ? 'حفظ التعديل' : 'إضافة' }}</Btn>
            </template>
        </Modal>
    </AppLayout>
</template>
