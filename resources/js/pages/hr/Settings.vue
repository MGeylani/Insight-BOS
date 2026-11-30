<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2, CalendarClock, PartyPopper, SlidersHorizontal, MapPin, ShieldCheck, Crosshair } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { mapLink, parseCoords, currentPosition } from '@/lib/geo';

const props = defineProps({ schedules: Array, holidays: Array, policy: Object, locations: Array, people: Array, privacy: String, privacy_custom: Boolean });
const keep = { preserveScroll: true, preserveState: true };
const dayNames = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
const today = new Date().toISOString().slice(0, 10);
const current = computed(() => props.schedules.find((s) => s.current) ?? props.schedules[0]);

// Schedule (dated).
const sch = useForm({ effective_from: today, work_days: [...(current.value?.work_days ?? [0, 1, 2, 3, 4])], start_time: current.value?.start_time ?? '09:00', end_time: current.value?.end_time ?? '17:00', grace_minutes: current.value?.grace_minutes ?? 15 });
const saveSchedule = () => sch.post('/hr/schedules', keep);
const removeSchedule = (s) => confirm(`حذف الجدول الساري من ${s.effective_from}؟`) && router.delete(`/hr/schedules/${s.id}`, keep);

// Holidays.
const hol = useForm({ name: '', starts_on: '', ends_on: '' });
const addHoliday = () => hol.transform((d) => ({ ...d, ends_on: d.ends_on || null })).post('/hr/holidays', { ...keep, onSuccess: () => hol.reset() });
const removeHoliday = (h) => router.delete(`/hr/holidays/${h.id}`, keep);

// Policy switches.
const pol = useForm({ late_compensation: props.policy.late_compensation, deduct_lateness: props.policy.deduct_lateness, require_location: props.policy.require_location, week_start: props.policy.week_start, office_ips: props.policy.office_ips.join('\n') });
const savePolicy = () => pol.transform((d) => ({ ...d, office_ips: d.office_ips.split(/[\s,]+/).filter(Boolean) })).put('/hr/policy', keep);

// Work places.
const loc = useForm({ name: '', user_id: '', where: '', radius_m: 300 });
const coords = computed(() => parseCoords(loc.where));
const addLocation = () => loc.transform((d) => ({ name: d.name, user_id: d.user_id || null, radius_m: d.radius_m, lat: coords.value?.lat, lng: coords.value?.lng })).post('/hr/locations', { ...keep, onSuccess: () => loc.reset() });
const removeLocation = (l) => confirm(`حذف «${l.name}»؟`) && router.delete(`/hr/locations/${l.id}`, keep);
const locating = ref(false);
async function useHere() {
    locating.value = true;
    const g = await currentPosition();
    locating.value = false;
    if (g.lat) loc.where = `${g.lat.toFixed(6)}, ${g.lng.toFixed(6)}`;
}

// Privacy notice.
const priv = useForm({ text: props.privacy, reset_acks: false });
const savePrivacy = () => priv.put('/hr/privacy', keep);
</script>

<template>
    <AppLayout title="إعدادات الموارد البشرية">
        <PageHeader title="الموارد البشرية" subtitle="الدوام والعطل وسياسات الحضور وأماكن العمل وسياسة الخصوصية. كل شيء هنا قابل للتعديل لاحقاً." />
        <HrTabs />

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="card p-6">
                <h2 class="mb-1 flex items-center gap-2 font-semibold text-navy"><CalendarClock class="size-4" /> جدول الدوام</h2>
                <p class="mb-4 text-xs text-slate-500">يسري الجدول من تاريخه؛ الأيام السابقة تُحسب بالجدول الذي كان سارياً. للموظف أيام خاصة من ملفه (دوام جزئي).</p>
                <ul class="mb-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                    <li v-for="s in schedules" :key="s.id" class="flex items-center gap-3 px-3 py-2 text-sm">
                        <span class="num w-24 text-xs text-slate-500">من {{ s.effective_from }}</span>
                        <span class="flex-1">{{ s.work_days.map((d) => dayNames[d]).join('، ') }}</span>
                        <span class="num">{{ s.start_time }}–{{ s.end_time }}</span>
                        <span class="num text-xs text-slate-500">سماح {{ s.grace_minutes }}د</span>
                        <Badge v-if="s.current" tone="green">الحالي</Badge>
                        <button v-if="schedules.length > 1" type="button" class="text-slate-300 hover:text-red-600" @click="removeSchedule(s)"><Trash2 class="size-3.5" /></button>
                    </li>
                </ul>
                <div class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <p class="field-label">أيام الدوام</p>
                        <div class="flex flex-wrap gap-2">
                            <label v-for="(n, i) in dayNames" :key="i" class="flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-sm" :class="sch.work_days.includes(i) ? 'border-brand bg-white text-navy' : 'border-slate-200 text-slate-400'">
                                <input v-model="sch.work_days" type="checkbox" :value="i" class="hidden" />{{ n }}
                            </label>
                        </div>
                        <p v-if="sch.errors.work_days" class="field-error">{{ sch.errors.work_days }}</p>
                    </div>
                    <Field label="بداية الدوام" id="ss"><input id="ss" v-model="sch.start_time" type="time" class="field-input" /></Field>
                    <Field label="نهاية الدوام" id="se" :error="sch.errors.end_time"><input id="se" v-model="sch.end_time" type="time" class="field-input" /></Field>
                    <Field label="دقائق السماح للتأخير" id="sg"><input id="sg" v-model="sch.grace_minutes" type="number" min="0" class="field-input" /></Field>
                    <Field label="يسري من" id="sf" :error="sch.errors.effective_from"><input id="sf" v-model="sch.effective_from" type="date" class="field-input" /></Field>
                </div>
                <div class="mt-3 flex justify-end"><Btn :loading="sch.processing" @click="saveSchedule">حفظ الجدول</Btn></div>
            </div>

            <div class="card p-6">
                <h2 class="mb-1 flex items-center gap-2 font-semibold text-navy"><PartyPopper class="size-4" /> العطل الرسمية</h2>
                <p class="mb-4 text-xs text-slate-500">لا تُحسب غياباً ولا تُخصم من الإجازات.</p>
                <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="addHoliday">
                    <input v-model="hol.name" class="field-input sm:col-span-2" placeholder="عيد الفطر" required />
                    <input v-model="hol.starts_on" type="date" class="field-input" required />
                    <input v-model="hol.ends_on" type="date" :min="hol.starts_on" class="field-input" title="حتى (اختياري)" />
                    <p v-if="hol.errors.ends_on" class="field-error sm:col-span-4">{{ hol.errors.ends_on }}</p>
                    <Btn type="submit" size="sm" class="sm:col-span-4 sm:justify-self-end" :loading="hol.processing"><Plus class="size-3.5" /> عطلة</Btn>
                </form>
                <ul class="max-h-72 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200">
                    <li v-for="h in holidays" :key="h.id" class="flex items-center gap-3 px-3 py-2 text-sm" :class="h.ends_on < today ? 'text-slate-400' : ''">
                        <span class="flex-1">{{ h.name }}</span>
                        <span class="num text-xs">{{ h.starts_on }}<template v-if="h.ends_on !== h.starts_on"> → {{ h.ends_on }}</template></span>
                        <button type="button" class="text-slate-300 hover:text-red-600" @click="removeHoliday(h)"><Trash2 class="size-3.5" /></button>
                    </li>
                    <li v-if="!holidays.length" class="px-3 py-3 text-sm text-slate-500">لا عطل مسجلة.</li>
                </ul>
            </div>

            <div class="card p-6">
                <h2 class="mb-4 flex items-center gap-2 font-semibold text-navy"><SlidersHorizontal class="size-4" /> سياسات الحضور</h2>
                <div class="space-y-4">
                    <div><Toggle v-model="pol.late_compensation" label="تعويض التأخير" /><p class="ms-14 text-xs text-slate-500">من وصل متأخراً وأكمل ساعات الدوام كاملة (بالبقاء بعد نهايته) لا يُحسب متأخراً.</p></div>
                    <div><Toggle v-model="pol.deduct_lateness" label="خصم التأخير من رصيد الإذن الشهري" /><p class="ms-14 text-xs text-slate-500">دقائق التأخير في الوصول والخروج المبكر تُخصم من أنواع الإجازة الشهرية المعلَّمة «يُخصم منه التأخير» (مثل «إذن / تأخير»).</p></div>
                    <div><Toggle v-model="pol.require_location" label="إلزام مشاركة الموقع عند التسجيل" /><p class="ms-14 text-xs text-slate-500">لا يُقيَّد التسجيل بالمكتب؛ يُقارن الموقع بأماكن عمل الموظف ويُعلَّم ما يقع خارجها.</p></div>
                    <Field label="بداية الأسبوع" id="ws" hint="تُحسب عليه جداول الساعات و«وقتي» وبطاقات الأسبوع في لوحة القيادة.">
                        <select id="ws" v-model="pol.week_start" class="field-input w-auto">
                            <option v-for="(d, i) in ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت']" :key="i" :value="i">{{ d }}</option>
                        </select>
                    </Field>
                    <Field label="تقييد بشبكة المكتب (عناوين IP)" id="ip" hint="اتركه فارغاً — تعمل مع موظفين عن بعد." :error="pol.errors['office_ips.0']">
                        <textarea id="ip" v-model="pol.office_ips" rows="2" dir="ltr" class="field-input font-mono text-sm" />
                    </Field>
                </div>
                <div class="mt-3 flex justify-end"><Btn :loading="pol.processing" @click="savePolicy">حفظ</Btn></div>
            </div>

            <div class="card p-6">
                <h2 class="mb-1 flex items-center gap-2 font-semibold text-navy"><MapPin class="size-4" /> أماكن العمل</h2>
                <p class="mb-4 text-xs text-slate-500">المكتب للجميع، ومكان كل موظف يعمل عن بعد له وحده. يمكن أيضاً حفظ موقع أي تسجيل كمكان عمل من صفحة الحضور.</p>
                <ul class="mb-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                    <li v-for="l in locations" :key="l.id" class="flex items-center gap-3 px-3 py-2 text-sm">
                        <a :href="mapLink(l)" target="_blank" rel="noopener" class="flex-1 hover:text-brand">{{ l.name }}</a>
                        <span class="text-xs text-slate-500">{{ l.user || 'للجميع' }}</span>
                        <span class="num text-xs text-slate-400">{{ l.radius_m }} م</span>
                        <button type="button" class="text-slate-300 hover:text-red-600" @click="removeLocation(l)"><Trash2 class="size-3.5" /></button>
                    </li>
                    <li v-if="!locations.length" class="px-3 py-3 text-sm text-slate-500">لا أماكن بعد؛ التسجيلات تُحفظ بموقعها دون مقارنة.</li>
                </ul>
                <div class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-2">
                    <Field label="الاسم" id="ln" :error="loc.errors.name"><input id="ln" v-model="loc.name" placeholder="مكتب إسطنبول" class="field-input" /></Field>
                    <Field label="لمن" id="lu"><select id="lu" v-model="loc.user_id" class="field-input"><option value="">للجميع</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select></Field>
                    <Field label="الإحداثيات أو رابط خرائط Google" id="lw" class="sm:col-span-2" :error="loc.errors.lat ? 'الصق إحداثيات صحيحة' : null" :hint="coords ? `${coords.lat}, ${coords.lng}` : 'مثال: 41.0082, 28.9784'">
                        <div class="flex gap-2"><input id="lw" v-model="loc.where" dir="ltr" class="field-input" /><Btn variant="secondary" size="sm" :loading="locating" title="موقعي الحالي" @click="useHere"><Crosshair class="size-3.5" /></Btn></div>
                    </Field>
                    <Field label="نصف القطر (متر)" id="lr"><input id="lr" v-model="loc.radius_m" type="number" min="50" class="field-input" /></Field>
                    <div class="flex items-end justify-end"><Btn :disabled="!coords || !loc.name" :loading="loc.processing" @click="addLocation"><Plus class="size-4" /> إضافة</Btn></div>
                </div>
            </div>

            <div class="card p-6 lg:col-span-2">
                <h2 class="mb-1 flex items-center gap-2 font-semibold text-navy"><ShieldCheck class="size-4" /> سياسة الخصوصية للموظفين</h2>
                <p class="mb-4 text-xs text-slate-500">تظهر لكل موظف في «حضوري وإجازاتي ← سياسة الخصوصية» مع زر «اطّلعت». {{ privacy_custom ? 'نص مخصص.' : 'النص الافتراضي؛ عدّله ليناسب الشركة.' }} احذف النص كله للعودة إلى الافتراضي.</p>
                <textarea v-model="priv.text" rows="14" class="field-input leading-relaxed" />
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-sm"><input v-model="priv.reset_acks" type="checkbox" class="rounded border-slate-300" /> اطلب من الجميع الاطلاع من جديد (تغيير جوهري)</label>
                    <Btn :loading="priv.processing" @click="savePrivacy">حفظ السياسة</Btn>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
