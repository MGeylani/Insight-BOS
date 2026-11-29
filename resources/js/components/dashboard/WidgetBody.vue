<script setup>
// The content of one dashboard card, by key. Data comes from App\Services\Dashboard\Widgets.
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Pin, AtSign, Hash, Lock, MessageCircle, Megaphone, Building2, Briefcase, TrendingUp, TrendingDown, CircleCheck, Clock } from '@lucide/vue';
import Badge from '@/components/Badge.vue';
import { usd } from '@/lib/crm';
import { formatDate, formatNumber } from '@/lib/format';

const props = defineProps({ k: String, d: Object });
const hm = (m) => `${Math.floor((m ?? 0) / 60)}:${String((m ?? 0) % 60).padStart(2, '0')}`;
const pct = (a, b) => (b ? Math.round((a / b) * 100) : 0);
const chIcons = { general: Megaphone, public: Hash, private: Lock, department: Building2, project: Briefcase, dm: MessageCircle };
const trendMax = computed(() => Math.max(1, ...(props.d?.trend ?? []).flatMap((t) => [t.revenue, t.cost])));
const delta = (a, b) => (b ? Math.round(((a - b) / Math.abs(b)) * 100) : null);
const prio = { urgent: 'red', high: 'amber' };
</script>

<template>
    <!-- My tasks -->
    <div v-if="k === 'my_tasks'">
        <div class="grid grid-cols-4 gap-2 text-center">
            <Link href="/my-work" class="rounded-xl bg-red-50 p-2.5"><p class="num text-2xl font-bold text-red-600">{{ d.overdue }}</p><p class="text-xs text-red-700">متأخرة</p></Link>
            <Link href="/my-work" class="rounded-xl bg-brand/10 p-2.5"><p class="num text-2xl font-bold text-navy">{{ d.today }}</p><p class="text-xs text-navy">اليوم</p></Link>
            <Link href="/my-work" class="rounded-xl bg-slate-50 p-2.5"><p class="num text-2xl font-bold text-slate-700">{{ d.week }}</p><p class="text-xs text-slate-500">هذا الأسبوع</p></Link>
            <Link href="/my-work" class="rounded-xl bg-slate-50 p-2.5"><p class="num text-2xl font-bold text-slate-700">{{ d.open }}</p><p class="text-xs text-slate-500">مفتوحة</p></Link>
        </div>
        <ul v-if="d.tasks.length" class="mt-3 divide-y divide-slate-100">
            <li v-for="t in d.tasks" :key="t.id">
                <Link :href="`/tasks/${t.id}`" class="flex items-center gap-2 py-2 text-sm hover:text-brand">
                    <span class="size-2.5 shrink-0 rounded-full" :style="{ background: t.status?.color }" :title="t.status?.name" />
                    <span class="num shrink-0 text-xs text-slate-400">{{ t.code }}</span>
                    <span class="flex-1 truncate">{{ t.title }}</span>
                    <Badge v-if="prio[t.priority]" :tone="prio[t.priority]">{{ t.priority === 'urgent' ? 'عاجلة' : 'عالية' }}</Badge>
                    <span v-if="t.due" class="num shrink-0 text-xs" :class="t.overdue ? 'font-semibold text-red-600' : 'text-slate-500'">{{ formatDate(t.due.date ?? t.due) }}</span>
                </Link>
            </li>
        </ul>
        <p v-else class="mt-4 text-center text-sm text-slate-500">لا مهام عاجلة. يوم هادئ 🎉</p>
    </div>

    <!-- My day -->
    <div v-else-if="k === 'my_day'" class="space-y-3 text-sm">
        <div class="rounded-xl bg-slate-50 p-3">
            <p v-if="d.holiday" class="font-medium text-navy">عطلة: {{ d.holiday }}</p>
            <p v-else-if="!d.workday" class="font-medium text-slate-600">ليس يوم دوام لك.</p>
            <template v-else>
                <p class="text-slate-500">الدوام <span class="num">{{ d.schedule?.start }}–{{ d.schedule?.end }}</span></p>
                <p class="mt-1 font-semibold" :class="d.checked_in ? 'text-emerald-700' : 'text-amber-700'">
                    {{ d.checked_in ? 'مسجّل حضور منذ ' + new Date(d.checked_in).toLocaleTimeString('ar', { hour: 'numeric', minute: '2-digit' }) : 'لم تسجّل حضورك بعد' }}
                </p>
            </template>
            <p class="mt-1 text-slate-500">اليوم: <span class="num font-medium text-slate-700">{{ hm(d.today_minutes) }}</span> ساعة</p>
        </div>
        <div class="flex items-center justify-between"><span class="text-slate-500">ساعاتي هذا الأسبوع</span><span class="num font-semibold">{{ hm(d.week_minutes) }} <span class="text-xs font-normal text-slate-400">({{ pct(d.week_billable, d.week_minutes) }}% مفوترة)</span></span></div>
        <div v-for="b in d.leave" :key="b.name" class="flex items-center justify-between"><span class="text-slate-500">{{ b.name }}{{ b.period === 'monthly' ? ' (هذا الشهر)' : '' }}</span><span class="num font-semibold">{{ formatNumber(b.remaining, b.remaining % 1 ? 1 : 0) }} {{ b.unit === 'hour' ? 'ساعة' : 'يوم' }}</span></div>
        <Link v-if="d.pending_ack" href="/announcements?filter=ack" class="block rounded-lg bg-brand/10 px-3 py-2 text-navy"><Megaphone class="me-1 inline size-4" /> <span class="num">{{ d.pending_ack }}</span> تعميم ينتظر تأكيد اطلاعك</Link>
        <Link href="/self/attendance" class="block text-xs font-medium text-brand hover:underline">حضوري وإجازاتي ←</Link>
    </div>

    <!-- Approvals -->
    <div v-else-if="k === 'approvals'">
        <p v-if="!d.total" class="flex items-center gap-2 py-3 text-sm text-emerald-700"><CircleCheck class="size-5" /> لا شيء ينتظرك.</p>
        <ul class="space-y-1.5">
            <li v-for="i in d.items" :key="i.key">
                <Link :href="i.url" class="flex items-center justify-between rounded-lg px-3 py-2 text-sm hover:bg-slate-50" :class="i.count ? '' : 'opacity-50'">
                    <span>{{ i.label }}</span><span class="num rounded-full px-2 text-xs font-bold" :class="i.count ? 'bg-red-500 text-white' : 'bg-slate-100 text-slate-500'">{{ i.count }}</span>
                </Link>
            </li>
        </ul>
    </div>

    <!-- Announcements -->
    <div v-else-if="k === 'announcements'">
        <ul v-if="d.items.length" class="space-y-1">
            <li v-for="a in d.items" :key="a.id">
                <Link :href="`/announcements/${a.id}`" class="flex items-start gap-2 rounded-lg px-2 py-2 text-sm hover:bg-slate-50">
                    <Pin v-if="a.pinned" class="mt-0.5 size-4 shrink-0 text-orchid" /><span v-else class="mt-1.5 size-2 shrink-0 rounded-full" :class="a.unread ? 'bg-brand' : 'bg-slate-200'" />
                    <span class="flex-1"><span :class="a.unread ? 'font-semibold text-navy' : 'text-slate-700'">{{ a.title }}</span><span class="block text-[11px] text-slate-400">{{ a.kind }} · {{ formatDate(a.created_at) }}</span></span>
                </Link>
            </li>
        </ul>
        <p v-else class="py-3 text-sm text-slate-500">لا إعلانات بعد.</p>
        <Link href="/announcements" class="mt-1 block text-xs font-medium text-brand hover:underline">كل الإعلانات ←</Link>
    </div>

    <!-- Chat -->
    <div v-else-if="k === 'chat'">
        <p v-if="!d.channels.length" class="py-3 text-sm text-slate-500">قرأت كل شيء.</p>
        <ul class="space-y-0.5">
            <li v-for="c in d.channels" :key="c.id">
                <Link :href="`/chat/${c.id}`" class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-slate-50">
                    <component :is="chIcons[c.type]" class="size-4 text-slate-400" /><span class="flex-1 truncate">{{ c.name }}</span>
                    <AtSign v-if="c.mention" class="size-4 text-red-500" />
                    <span class="num rounded-full bg-red-500 px-1.5 text-[10px] font-bold text-white">{{ c.unread }}</span>
                </Link>
            </li>
        </ul>
        <Link href="/chat" class="mt-1 block text-xs font-medium text-brand hover:underline">فتح التواصل ←</Link>
    </div>

    <!-- Finance -->
    <div v-else-if="k === 'finance'">
        <div class="grid gap-3 sm:grid-cols-4">
            <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">النقد المتاح</p><p class="num mt-1 text-xl font-bold text-navy">{{ usd(d.cash.total) }}</p></div>
            <div class="rounded-xl bg-slate-50 p-3">
                <p class="text-xs text-slate-500">إيراد الشهر</p><p class="num mt-1 text-xl font-bold text-navy">{{ usd(d.month.revenue) }}</p>
                <p v-if="delta(d.month.revenue, d.month.last_revenue) !== null" class="num flex items-center gap-1 text-[11px]" :class="d.month.revenue >= d.month.last_revenue ? 'text-emerald-600' : 'text-red-600'">
                    <component :is="d.month.revenue >= d.month.last_revenue ? TrendingUp : TrendingDown" class="size-3" /> {{ delta(d.month.revenue, d.month.last_revenue) }}% عن الشهر الماضي
                </p>
            </div>
            <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">صافي الشهر</p><p class="num mt-1 text-xl font-bold" :class="d.month.net >= 0 ? 'text-emerald-700' : 'text-red-600'">{{ usd(d.month.net) }}</p></div>
            <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">مستحقات العملاء</p><p class="num mt-1 text-xl font-bold text-navy">{{ usd(d.receivables) }}</p><p class="num text-[11px] text-red-600">متأخر {{ usd(d.overdue) }}</p></div>
        </div>
        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
            <span>للموردين: <span class="num font-medium text-slate-700">{{ usd(d.payables) }}</span></span>
            <Link href="/finance/expenses?status=pending" class="hover:text-brand">مصروفات بانتظار الاعتماد: <span class="num font-medium text-slate-700">{{ d.pending_expenses }}</span></Link>
            <span v-for="b in d.budgets" :key="b.id" class="text-amber-700">ميزانية «{{ b.name }}» <span class="num">{{ b.percent }}%</span></span>
            <Link href="/finance" class="ms-auto font-medium text-brand hover:underline">لوحة المالية ←</Link>
        </div>
    </div>

    <!-- Revenue trend -->
    <div v-else-if="k === 'revenue_trend'">
        <div class="flex h-40 items-end gap-1.5">
            <div v-for="t in d.trend" :key="t.month" class="flex h-full flex-1 flex-col items-center justify-end gap-1" :title="`${t.month}: إيراد ${usd(t.revenue)} · تكلفة ${usd(t.cost)} · صافٍ ${usd(t.net)}`">
                <div class="flex h-full w-full items-end justify-center gap-0.5">
                    <div class="w-1/2 rounded-t bg-brand" :style="{ height: `${(t.revenue / trendMax) * 100}%` }" />
                    <div class="w-1/2 rounded-t bg-orchid/60" :style="{ height: `${(t.cost / trendMax) * 100}%` }" />
                </div>
                <span class="num text-[10px] text-slate-400">{{ t.month.slice(5) }}</span>
            </div>
        </div>
        <p class="mt-2 flex gap-4 text-xs text-slate-500"><span><span class="me-1 inline-block size-2 rounded-sm bg-brand" />الإيراد</span><span><span class="me-1 inline-block size-2 rounded-sm bg-orchid/60" />التكلفة</span></p>
    </div>

    <!-- Pipeline -->
    <div v-else-if="k === 'pipeline'" class="text-sm">
        <div class="grid grid-cols-2 gap-2">
            <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">فرص مفتوحة (<span class="num">{{ d.open_count }}</span>)</p><p class="num mt-1 text-lg font-bold text-navy">{{ usd(d.open_value) }}</p></div>
            <div class="rounded-xl bg-slate-50 p-3"><p class="text-xs text-slate-500">المتوقع الموزون</p><p class="num mt-1 text-lg font-bold text-brand">{{ usd(d.weighted) }}</p></div>
        </div>
        <div class="mt-3 space-y-1.5">
            <div v-for="s in d.stages" :key="s.key" class="flex items-center gap-2 text-xs">
                <span class="w-24 shrink-0 truncate text-slate-600">{{ s.label }}</span>
                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand" :style="{ width: `${pct(s.value, d.open_value)}%` }" /></div>
                <span class="num w-6 text-end text-slate-500">{{ s.count }}</span>
            </div>
        </div>
        <p class="mt-3 text-xs text-slate-500">هذا الشهر: كُسبت <span class="num font-medium text-emerald-700">{{ d.won_count }} ({{ usd(d.won_month) }})</span> · خُسرت <span class="num">{{ d.lost_count }}</span> · محتملون جدد <span class="num">{{ d.new_leads }}</span></p>
        <ul v-if="d.closing_soon.length" class="mt-2 space-y-1 border-t border-slate-100 pt-2 text-xs">
            <li v-for="o in d.closing_soon" :key="o.id" class="flex justify-between"><span class="truncate">{{ o.title }}</span><span class="num" :class="o.late ? 'text-red-600' : 'text-slate-500'">{{ formatDate(o.date) }}</span></li>
        </ul>
    </div>

    <!-- Projects -->
    <div v-else-if="k === 'projects'" class="text-sm">
        <div class="grid grid-cols-3 gap-2 text-center">
            <div class="rounded-xl bg-brand/10 p-2"><p class="num text-xl font-bold text-navy">{{ d.active }}</p><p class="text-[11px] text-navy">قيد التنفيذ</p></div>
            <div class="rounded-xl bg-red-50 p-2"><p class="num text-xl font-bold text-red-600">{{ d.late }}</p><p class="text-[11px] text-red-700">متأخرة</p></div>
            <div class="rounded-xl bg-amber-50 p-2"><p class="num text-xl font-bold text-amber-700">{{ d.due_soon }}</p><p class="text-[11px] text-amber-800">تسليم خلال أسبوع</p></div>
        </div>
        <p class="mt-2 text-xs text-slate-500">تخطيط <span class="num">{{ d.planning }}</span> · متوقفة <span class="num">{{ d.on_hold }}</span></p>
        <ul v-if="d.attention.length" class="mt-2 divide-y divide-slate-100">
            <li v-for="p in d.attention" :key="p.id">
                <Link :href="`/projects/${p.id}`" class="flex items-center gap-2 py-2 hover:text-brand">
                    <span class="flex-1 truncate">{{ p.name }} <span class="text-xs text-slate-400">{{ p.client }}</span></span>
                    <Badge v-if="p.late" tone="red">متأخر</Badge>
                    <span v-if="p.late_tasks" class="num text-xs text-red-600" title="مهام متأخرة">{{ p.late_tasks }} مهام</span>
                </Link>
            </li>
        </ul>
        <p v-else class="mt-3 text-center text-xs text-emerald-700">كل المشاريع في موعدها.</p>
    </div>

    <!-- Utilization -->
    <div v-else-if="k === 'utilization'" class="text-sm">
        <div class="mb-3 flex flex-wrap gap-4 text-xs text-slate-500">
            <span>منذ <span class="num">{{ formatDate(d.from) }}</span></span>
            <span>المسجّل <span class="num font-semibold text-slate-700">{{ hm(d.tracked) }}</span></span>
            <span>الاستغلال <span class="num font-semibold text-navy">{{ d.utilization }}%</span></span>
            <span>المفوتر <span class="num font-semibold text-brand">{{ d.billable_percent }}%</span></span>
            <Link href="/tasks/workload" class="ms-auto font-medium text-brand hover:underline">ضغط العمل ←</Link>
        </div>
        <div class="grid gap-x-6 gap-y-2 sm:grid-cols-2">
            <div v-for="p in d.people" :key="p.id" class="flex items-center gap-2 text-xs">
                <span class="w-28 shrink-0 truncate text-slate-700">{{ p.name }}</span>
                <div class="relative h-2.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                    <div class="absolute inset-y-0 start-0 rounded-full bg-brand/30" :style="{ width: `${Math.min(100, pct(p.tracked, p.capacity))}%` }" />
                    <div class="absolute inset-y-0 start-0 rounded-full bg-brand" :style="{ width: `${Math.min(100, pct(p.billable, p.capacity))}%` }" />
                </div>
                <span class="num w-10 text-end" :class="(p.percent ?? 0) > 100 ? 'font-semibold text-red-600' : 'text-slate-500'">{{ p.percent ?? '—' }}%</span>
            </div>
        </div>
        <p v-if="!d.people.length" class="text-center text-xs text-slate-500">لا ساعات مسجلة هذا الأسبوع.</p>
    </div>

    <!-- Attendance -->
    <div v-else-if="k === 'attendance'" class="text-sm">
        <div class="grid grid-cols-4 gap-1.5 text-center">
            <div class="rounded-xl bg-emerald-50 p-2"><p class="num text-lg font-bold text-emerald-700">{{ d.counts.present }}</p><p class="text-[11px] text-emerald-800">حاضر</p></div>
            <div class="rounded-xl bg-amber-50 p-2"><p class="num text-lg font-bold text-amber-700">{{ d.counts.late }}</p><p class="text-[11px] text-amber-800">متأخر</p></div>
            <div class="rounded-xl bg-sky/10 p-2"><p class="num text-lg font-bold text-[#00729a]">{{ d.counts.leave }}</p><p class="text-[11px] text-[#00729a]">إجازة</p></div>
            <div class="rounded-xl bg-slate-50 p-2"><p class="num text-lg font-bold text-slate-600">{{ d.counts.pending }}</p><p class="text-[11px] text-slate-500">لم يسجّل</p></div>
        </div>
        <p class="mt-2 text-xs text-slate-500">متصل الآن <span class="num">{{ d.online }}</span> · في الدوام <span class="num">{{ d.open_now }}</span> من <span class="num">{{ d.total }}</span></p>
        <ul v-if="d.late.length" class="mt-2 space-y-1 text-xs"><li v-for="l in d.late" :key="l.id" class="flex justify-between"><span>{{ l.name }}</span><span class="num text-amber-700"><Clock class="inline size-3" /> {{ l.minutes }} د</span></li></ul>
        <Link href="/hr/attendance" class="mt-2 block text-xs font-medium text-brand hover:underline">لوحة الحضور ←</Link>
    </div>

    <!-- Assets -->
    <div v-else-if="k === 'assets'" class="space-y-2 text-sm">
        <p class="text-xs font-semibold text-slate-500">تجديدات قريبة</p>
        <p v-if="!d.renewals.length" class="text-xs text-slate-400">لا شيء.</p>
        <div v-for="r in d.renewals" :key="r.id" class="flex justify-between text-xs"><span>{{ r.name }}</span><span class="num" :class="r.late ? 'text-red-600' : 'text-slate-500'">{{ formatDate(r.date) }}</span></div>
        <p class="pt-1 text-xs font-semibold text-slate-500">صيانة خلال أسبوع</p>
        <p v-if="!d.maintenance.length" class="text-xs text-slate-400">لا شيء.</p>
        <div v-for="m in d.maintenance" :key="m.id" class="flex justify-between text-xs"><span>{{ m.asset }} — {{ m.title }}</span><span class="num text-slate-500">{{ formatDate(m.date) }}</span></div>
        <Link href="/assets/subscriptions" class="block text-xs font-medium text-brand hover:underline">الاشتراكات ←</Link>
    </div>

    <!-- Rates -->
    <div v-else-if="k === 'rates'" class="space-y-2">
        <div v-for="r in d.rates" :key="r.code" class="flex items-center justify-between text-sm">
            <span class="text-slate-600">{{ r.name }}</span>
            <span><span class="num font-semibold text-navy">{{ formatNumber(r.rate, 4) }}</span> <Badge :tone="r.rate === null ? 'red' : r.stale ? 'amber' : 'green'">{{ r.rate === null ? 'غير مُدخل' : r.stale ? 'ليس سعر اليوم' : 'محدّث' }}</Badge></span>
        </div>
        <Link href="/settings/currencies" class="block text-xs font-medium text-brand hover:underline">أسعار الصرف ←</Link>
    </div>
</template>
