<script setup>
import { computed, reactive, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { FileSpreadsheet, FileText, ChevronRight, ExternalLink } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Badge from '@/components/Badge.vue';
import { formatNumber, formatDate } from '@/lib/format';

const props = defineProps({ report: Object, filters: Array, params: Object, result: Object, canExport: Boolean });

// Selects keep '' for «any» (null on the server).
const p = reactive(Object.fromEntries(Object.entries(props.params).map(([k, v]) => [k, v ?? ''])));
const query = computed(() => Object.fromEntries(Object.entries(p).filter(([, v]) => v !== '' && v !== null)));
watch(p, () => router.get(`/reports/${props.report.key}`, query.value, { preserveState: true, preserveScroll: true, replace: true }));
const exportUrl = (kind) => `/reports/${props.report.key}/${kind}?` + new URLSearchParams(query.value).toString();

const period = computed(() => props.filters.find((f) => f.type === 'period'));
const monthly = computed(() => period.value?.unit === 'month');
const selects = computed(() => props.filters.filter((f) => f.type === 'select'));

const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const ym = (d) => iso(d).slice(0, 7);
const presets = computed(() => {
    const n = new Date();
    const y = n.getFullYear();
    const m = n.getMonth();
    if (monthly.value) {
        return {
            'هذه السنة': [new Date(y, 0, 1), n],
            'السنة الماضية': [new Date(y - 1, 0, 1), new Date(y - 1, 11, 1)],
            'آخر 12 شهراً': [new Date(y, m - 11, 1), n],
        };
    }
    return {
        'هذا الأسبوع': [new Date(y, m, n.getDate() - n.getDay()), n],
        'هذا الشهر': [new Date(y, m, 1), n],
        'الشهر الماضي': [new Date(y, m - 1, 1), new Date(y, m, 0)],
        'هذا الربع': [new Date(y, Math.floor(m / 3) * 3, 1), n],
        'هذه السنة': [new Date(y, 0, 1), n],
    };
});
const preset = ([a, b]) => Object.assign(p, monthly.value ? { from: ym(a), to: ym(b) } : { from: iso(a), to: iso(b) });
const presetActive = ([a, b]) => (monthly.value ? p.from === ym(a) && p.to === ym(b) : p.from === iso(a) && p.to === iso(b));

const numeric = (f) => ['int', 'money', 'hours', 'days', 'percent'].includes(f);
const show = (v, f) => {
    if (v === null || v === undefined || v === '') return '—';
    switch (f) {
        case 'money': return formatNumber(v, 2);
        case 'percent': return formatNumber(v, 1) + '%';
        case 'hours': case 'days': return formatNumber(v, 1);
        case 'int': return typeof v === 'number' ? formatNumber(v, 1) : v;
        case 'date': return formatDate(v);
        default: return v;
    }
};
const tones = { good: 'green', bad: 'red', warn: 'amber' };
const statTone = { good: 'text-emerald-700', bad: 'text-red-600', warn: 'text-amber-700' };
</script>

<template>
    <AppLayout :title="report.label" wide>
        <Link href="/reports" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-brand"><ChevronRight class="size-4" /> التقارير</Link>
        <PageHeader :title="report.label" :subtitle="report.description">
            <template v-if="canExport" #actions>
                <a :href="exportUrl('xlsx')" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"><FileSpreadsheet class="size-4" /> Excel</a>
                <a :href="exportUrl('pdf')" target="_blank" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"><FileText class="size-4" /> PDF</a>
            </template>
        </PageHeader>

        <div class="card mb-6 flex flex-wrap items-center gap-2 p-4">
            <template v-if="period">
                <input v-model="p.from" :type="monthly ? 'month' : 'date'" dir="ltr" class="field-input w-auto" />
                <span class="text-slate-400">–</span>
                <input v-model="p.to" :type="monthly ? 'month' : 'date'" dir="ltr" class="field-input w-auto" />
                <button v-for="(range, l) in presets" :key="l" class="rounded-lg px-2 py-1 text-xs" :class="presetActive(range) ? 'bg-brand/10 font-semibold text-brand' : 'text-brand hover:bg-brand/5'" @click="preset(range)">{{ l }}</button>
                <span class="mx-1 hidden h-6 w-px bg-slate-200 sm:block" />
            </template>
            <select v-for="f in selects" :key="f.key" v-model="p[f.key]" class="field-input w-auto max-w-56">
                <option v-if="f.all" value="">{{ f.all }}</option>
                <option v-for="(l, v) in f.options" :key="v" :value="v">{{ f.always ? `${f.label}: ${l}` : l }}</option>
            </select>
        </div>

        <div v-if="result.summary.length" class="mb-6 grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
            <div v-for="s in result.summary" :key="s.label" class="card p-4">
                <div class="text-xs text-slate-500">{{ s.label }}</div>
                <div class="num mt-1 text-xl font-bold" :class="statTone[s.tone] || 'text-navy'">{{ show(s.value, s.format) }}<span v-if="s.format === 'money' && s.value !== null" class="ms-1 text-xs font-medium text-slate-400">USD</span></div>
                <div v-if="s.hint" class="mt-0.5 text-xs text-slate-400">{{ s.hint }}</div>
            </div>
        </div>

        <div v-for="sec in result.sections" :key="sec.key" class="card mb-6 overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                <h2 class="font-semibold text-navy">{{ sec.title }}</h2>
                <span class="text-xs text-slate-400">{{ sec.rows.length }} صف</span>
            </div>
            <div class="overflow-x-auto">
                <table class="tbl text-sm">
                    <thead>
                        <tr><th v-for="(c, i) in sec.columns" :key="c.key" class="whitespace-nowrap" :class="[numeric(c.format) ? 'text-center' : '', i === 0 ? 'sticky start-0 z-10 bg-white' : '']">{{ c.label }}</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, ri) in sec.rows" :key="ri">
                            <td v-for="(c, i) in sec.columns" :key="c.key" :class="[numeric(c.format) ? 'num text-center' : '', i === 0 ? 'sticky start-0 bg-white font-medium' : '']">
                                <Link v-if="c.link && row[c.link]" :href="row[c.link]" class="text-brand hover:underline">{{ show(row[c.key], c.format) }}</Link>
                                <Badge v-else-if="c.format === 'badge'" :tone="tones[row.tone] || 'slate'">{{ show(row[c.key]) }}</Badge>
                                <template v-else-if="c.format === 'percent' && row[c.key] !== null && row[c.key] !== undefined">
                                    <div class="mx-auto flex w-24 items-center gap-2">
                                        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full" :class="row[c.key] > 100 ? 'bg-red-500' : 'bg-brand'" :style="{ width: Math.min(100, row[c.key]) + '%' }" /></div>
                                        <span class="w-10 text-xs">{{ show(row[c.key], 'percent') }}</span>
                                    </div>
                                </template>
                                <span v-else :class="c.key === 'days' && row[c.key] < 0 ? 'font-semibold text-red-600' : ''">{{ show(row[c.key], c.format) }}</span>
                            </td>
                        </tr>
                        <tr v-if="!sec.rows.length"><td :colspan="sec.columns.length" class="py-8 text-center text-slate-500">لا بيانات لهذه الفلاتر.</td></tr>
                        <tr v-else-if="sec.totals" class="bg-slate-50 font-bold">
                            <td v-for="(c, i) in sec.columns" :key="c.key" :class="[numeric(c.format) ? 'num text-center' : '', i === 0 ? 'sticky start-0 bg-slate-50' : '']">{{ sec.totals[c.key] === undefined || sec.totals[c.key] === null ? '' : show(sec.totals[c.key], numeric(c.format) ? c.format : 'text') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="sec.note" class="border-t border-slate-100 px-5 py-2.5 text-xs text-slate-500">{{ sec.note }}</p>
        </div>

        <div v-if="result.notes.length || result.links.length" class="space-y-1 text-xs leading-6 text-slate-500">
            <p v-for="n in result.notes" :key="n">{{ n }}</p>
            <Link v-for="l in result.links" :key="l.href" :href="l.href" class="inline-flex items-center gap-1 text-brand hover:underline"><ExternalLink class="size-3.5" /> {{ l.label }}</Link>
        </div>
    </AppLayout>
</template>
