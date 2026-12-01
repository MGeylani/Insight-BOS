<script setup>
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { FileSpreadsheet } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Badge from '@/components/Badge.vue';
import EmptyState from '@/components/EmptyState.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { formatNumber } from '@/lib/format';
import { money, monthLabel } from '@/lib/crm';
import { payrollTone } from '@/lib/hr';

const props = defineProps({ report: Object, statuses: Object });
const f = reactive({ from: props.report.from, to: props.report.to, drafts: props.report.drafts });
const apply = () => router.get('/hr/payroll/report', { from: f.from, to: f.to, drafts: f.drafts ? 1 : undefined }, { preserveState: true, preserveScroll: true });
const exportUrl = computed(() => `/hr/payroll/report/export?from=${props.report.from}&to=${props.report.to}${props.report.drafts ? '&drafts=1' : ''}`);
const t = computed(() => props.report.totals);
const share = (v) => (t.value.cost ? (v / t.value.cost) * 100 : 0);
const pct = (v) => `${formatNumber(share(v), 1)}%`;
</script>

<template>
    <AppLayout title="تكلفة الرواتب">
        <PageHeader title="تكلفة الرواتب" subtitle="ما كلّفته الرواتب لكل قسم ومشروع وموظف. التكلفة = المستحقات − الخصومات (أقساط السلف ليست تكلفة).">
            <template #actions><a :href="exportUrl" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"><FileSpreadsheet class="size-4" /> Excel</a></template>
        </PageHeader>
        <HrTabs />

        <div class="card mb-6 flex flex-wrap items-end gap-4 p-4">
            <label class="text-sm"><span class="field-label">من شهر</span><input v-model="f.from" type="month" dir="ltr" class="field-input" @change="apply" /></label>
            <label class="text-sm"><span class="field-label">إلى شهر</span><input v-model="f.to" type="month" dir="ltr" class="field-input" @change="apply" /></label>
            <label class="flex items-center gap-2 pb-2.5 text-sm text-slate-600"><input v-model="f.drafts" type="checkbox" class="rounded" @change="apply" /> تضمين المسودات وما ينتظر الاعتماد</label>
            <div class="ms-auto flex flex-wrap gap-1 pb-2">
                <Badge v-for="r in report.runs" :key="r.month" :tone="payrollTone[r.status]">{{ r.month }} · {{ statuses[r.status] }}</Badge>
            </div>
        </div>

        <template v-if="report.runs.length">
            <div class="mb-6 grid gap-4 sm:grid-cols-4">
                <div class="card p-4"><p class="text-xs text-slate-500">الموظفون</p><p class="num mt-1 text-2xl font-bold text-navy">{{ t.people }}</p></div>
                <div class="card p-4"><p class="text-xs text-slate-500">تكلفة الرواتب</p><p class="num mt-1 text-xl font-bold text-plum">{{ money(t.cost) }}</p></div>
                <div class="card p-4"><p class="text-xs text-slate-500">منها مكافآت وعمولات</p><p class="num mt-1 text-xl font-bold text-emerald-700">{{ money(t.bonus + t.commission) }}</p></div>
                <div class="card p-4"><p class="text-xs text-slate-500">الساعات المسجّلة</p><p class="num mt-1 text-xl font-bold text-navy">{{ formatNumber(t.hours, 1) }}</p></div>
            </div>

            <div class="grid gap-6 xl:grid-cols-2">
                <div class="card overflow-hidden">
                    <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-navy">حسب القسم</h3>
                    <div class="overflow-x-auto">
                        <table class="tbl">
                            <thead><tr><th>القسم</th><th>الموظفون</th><th>الرواتب والبدلات</th><th>مكافآت وعمولات</th><th>الخصومات</th><th>التكلفة</th></tr></thead>
                            <tbody>
                                <tr v-for="d in report.departments" :key="d.id ?? 0">
                                    <td class="font-medium">{{ d.name }}</td>
                                    <td class="num">{{ d.people }}</td>
                                    <td class="num">{{ money(d.salary) }}</td>
                                    <td class="num text-emerald-700">{{ d.bonus + d.commission ? money(d.bonus + d.commission) : '—' }}</td>
                                    <td class="num text-red-700">{{ d.deductions ? money(d.deductions) : '—' }}</td>
                                    <td class="num font-semibold">{{ money(d.cost) }} <span class="text-xs font-normal text-slate-400">{{ pct(d.cost) }}</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-navy">حسب المشروع <span class="font-normal text-slate-500">· تكلفة كل شخص بنسبة ساعاته المسجّلة في الشهر</span></h3>
                    <div class="overflow-x-auto">
                        <table class="tbl">
                            <thead><tr><th>المشروع</th><th>الموظفون</th><th>الساعات</th><th>التكلفة</th></tr></thead>
                            <tbody>
                                <tr v-for="p in report.projects" :key="p.id ?? p.kind">
                                    <td>
                                        <a v-if="p.id" :href="`/projects/${p.id}`" class="font-medium text-navy hover:underline">{{ p.name }}</a>
                                        <span v-else class="font-medium text-slate-500">{{ p.name }}</span>
                                        <p v-if="p.client" class="text-xs text-slate-500">{{ p.client }}</p>
                                        <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full brand-gradient" :style="{ width: `${Math.min(100, share(p.cost))}%` }" /></div>
                                    </td>
                                    <td class="num">{{ p.people }}</td>
                                    <td class="num">{{ p.hours ? formatNumber(p.hours, 1) : '—' }}</td>
                                    <td class="num font-semibold">{{ money(p.cost) }} <span class="text-xs font-normal text-slate-400">{{ pct(p.cost) }}</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card mt-6 overflow-hidden">
                <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-navy">حسب الموظف</h3>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>الموظف</th><th>القسم</th><th>الرواتب والبدلات</th><th>مكافآت وعمولات</th><th>الخصومات</th><th>التكلفة</th><th>الصافي المصروف</th><th>الساعات</th><th>المشاريع</th></tr></thead>
                        <tbody>
                            <tr v-for="p in report.people" :key="p.id">
                                <td class="font-medium">{{ p.name }}</td>
                                <td class="text-slate-600">{{ p.department ?? '—' }}</td>
                                <td class="num">{{ money(p.salary) }}</td>
                                <td class="num text-emerald-700">{{ p.bonus + p.commission ? money(p.bonus + p.commission) : '—' }}</td>
                                <td class="num text-red-700">{{ p.deductions ? money(p.deductions) : '—' }}</td>
                                <td class="num font-semibold">{{ money(p.cost) }}</td>
                                <td class="num">{{ money(p.net) }}</td>
                                <td class="num">{{ p.hours ? formatNumber(p.hours, 1) : '—' }}</td>
                                <td class="num">{{ p.projects }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-if="report.months.length > 1" class="card mt-6 overflow-hidden">
                <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-navy">حسب الشهر</h3>
                <table class="tbl">
                    <thead><tr><th>الشهر</th><th>الموظفون</th><th>الرواتب والبدلات</th><th>مكافآت وعمولات</th><th>الخصومات</th><th>التكلفة</th><th>الصافي المصروف</th></tr></thead>
                    <tbody>
                        <tr v-for="m in report.months" :key="m.month">
                            <td class="font-medium">{{ monthLabel(m.month) }}</td>
                            <td class="num">{{ m.people }}</td>
                            <td class="num">{{ money(m.salary) }}</td>
                            <td class="num text-emerald-700">{{ m.bonus + m.commission ? money(m.bonus + m.commission) : '—' }}</td>
                            <td class="num text-red-700">{{ m.deductions ? money(m.deductions) : '—' }}</td>
                            <td class="num font-semibold">{{ money(m.cost) }}</td>
                            <td class="num">{{ money(m.net) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
        <div v-else class="card"><EmptyState title="لا كشوف في هذه الفترة" :text="report.drafts ? 'لا كشف رواتب بين الشهرين المختارين.' : 'لا كشف معتمد أو مصروف بين الشهرين المختارين. فعّل «تضمين المسودات» لرؤية التقدير.'" /></div>
    </AppLayout>
</template>
