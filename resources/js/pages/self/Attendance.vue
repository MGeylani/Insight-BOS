<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { LogIn, LogOut, ChevronRight, ChevronLeft, AlertTriangle } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';
import { hoursLabel, weekday } from '@/lib/hr';
import { currentPosition } from '@/lib/geo';
import { Link } from '@inertiajs/vue3';

const props = defineProps({ month: String, months: Array, days: Array, totals: Object, open: String, today_minutes: Number, settings: Object, privacy_ack: Boolean });
const page = usePage();
const now = ref(Date.now());
const loaded = ref(Date.now());
let h;
onMounted(() => (h = setInterval(() => (now.value = Date.now()), 1000)));
onBeforeUnmount(() => clearInterval(h));
const live = computed(() => {
    const s = props.today_minutes * 60 + (props.open ? Math.floor((now.value - loaded.value) / 1000) : 0);
    const pad = (n) => String(n).padStart(2, '0');
    return `${Math.floor(s / 3600)}:${pad(Math.floor((s % 3600) / 60))}:${pad(s % 60)}`;
});
const keep = { preserveScroll: true, onSuccess: () => (loaded.value = Date.now()) };
const busy = ref(false);
async function send(url) {
    busy.value = true;
    const geo = await currentPosition();
    router.post(url, geo, { ...keep, onFinish: () => (busy.value = false) });
}
const go = (m) => router.get('/self/attendance', { month: m }, { preserveState: true });
// Only open months: this one, and last month until its payroll is approved (newest first).
const older = computed(() => props.months[props.months.indexOf(props.month) + 1]);
const newer = computed(() => props.months[props.months.indexOf(props.month) - 1]);
</script>

<template>
    <AppLayout title="حضوري">
        <PageHeader title="حضوري وإجازاتي" subtitle="يُسجَّل الوقت بساعة الخادم، فلا يتأثر بساعة جهازك." />
        <SelfTabs />

        <div class="mb-6 grid gap-4 lg:grid-cols-3">
            <div class="card flex flex-col items-center justify-center gap-3 p-6 text-center">
                <p class="text-sm text-slate-500">مجموع اليوم</p>
                <p class="num text-4xl font-bold text-navy" dir="ltr">{{ live }}</p>
                <p v-if="open" class="text-xs text-emerald-700">حاضر منذ {{ new Date(open).toLocaleTimeString('ar', { hour: '2-digit', minute: '2-digit' }) }}</p>
                <p v-if="page.props.errors?.attendance" class="text-sm text-red-600">{{ page.props.errors.attendance }}</p>
                <Btn v-if="open" variant="secondary" :loading="busy" @click="send('/attendance/check-out')"><LogOut class="size-4" /> تسجيل الانصراف</Btn>
                <Btn v-else :loading="busy" @click="send('/attendance/check-in')"><LogIn class="size-4" /> تسجيل الحضور</Btn>
                <p class="text-xs text-slate-400">الدوام {{ settings.work_start }}–{{ settings.work_end }} · سماح {{ settings.late_grace }} دقيقة</p>
                <p class="text-xs text-slate-500">يُسجَّل موقعك وعنوان IP لحظة الضغط فقط. <Link href="/privacy" class="text-brand hover:underline">سياسة الخصوصية</Link><span v-if="!privacy_ack" class="text-amber-700"> (لم تطّلع عليها بعد)</span></p>
            </div>
            <div class="card grid grid-cols-2 gap-4 p-6 lg:col-span-2 sm:grid-cols-4">
                <div><p class="text-xs text-slate-500">أيام الحضور</p><p class="num mt-1 text-2xl font-bold text-navy">{{ totals.present }}</p></div>
                <div><p class="text-xs text-slate-500">الساعات</p><p class="num mt-1 text-2xl font-bold text-navy">{{ hoursLabel(totals.minutes) }}</p></div>
                <div><p class="text-xs text-slate-500">تأخير</p><p class="num mt-1 text-2xl font-bold text-amber-600">{{ totals.late }}<span v-if="totals.late_minutes" class="text-sm font-normal"> ({{ hoursLabel(totals.late_minutes) }})</span></p></div>
                <div><p class="text-xs text-slate-500">غياب / إجازة</p><p class="num mt-1 text-2xl font-bold text-slate-700">{{ totals.absent }} / {{ totals.leave }}</p></div>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100 disabled:opacity-30" :disabled="!older" @click="go(older)"><ChevronRight class="size-4" /></button>
                <span class="num font-semibold text-navy">{{ month }}</span>
                <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100 disabled:opacity-30" :disabled="!newer" @click="go(newer)"><ChevronLeft class="size-4" /></button>
            </div>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>اليوم</th><th>الحضور</th><th>الانصراف</th><th>المدة</th><th>الحالة</th></tr></thead>
                    <tbody>
                        <tr v-for="d in days" :key="d.date" :class="!d.work_day ? 'bg-slate-50/60 text-slate-400' : ''">
                            <td><span class="num">{{ d.date }}</span> <span class="text-xs text-slate-500">{{ weekday(d.date) }}</span></td>
                            <td class="num">{{ d.first_in || '—' }}</td>
                            <td class="num">{{ d.open ? 'حاضر' : d.last_out || '—' }}</td>
                            <td class="num">{{ d.minutes ? hoursLabel(d.minutes) : '—' }}</td>
                            <td class="space-x-1 space-x-reverse">
                                <Badge v-if="d.leave" tone="sky">{{ d.leave.name }}<template v-if="d.leave.half"> · نصف يوم ({{ { start: 'بداية الدوام', end: 'نهاية الدوام', time: `${d.leave.from}–${d.leave.to}` }[d.leave.half_part ?? 'start'] }})</template></Badge>
                                <Badge v-if="d.holiday" tone="sky">{{ d.holiday }}</Badge>
                                <Badge v-if="d.late" tone="amber">تأخير {{ d.late_minutes }} د</Badge>
                                <Badge v-if="d.compensated" tone="green">عوّض التأخير</Badge>
                                <Badge v-if="d.early_minutes" tone="amber">خروج مبكر {{ d.early_minutes }} د</Badge>
                                <Badge v-if="d.permission" tone="plum">{{ d.permission.name }} {{ d.permission.from }}–{{ d.permission.to }}</Badge>
                                <Badge v-if="d.absent" tone="red">غياب</Badge>
                                <span v-if="d.auto_closed" class="inline-flex items-center gap-1 text-xs text-amber-700" title="لم يُسجَّل الانصراف فأُغلق تلقائياً"><AlertTriangle class="size-3" /> إغلاق تلقائي</span>
                                <span v-if="!d.work_day && !d.minutes && !d.holiday" class="text-xs">عطلة</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
