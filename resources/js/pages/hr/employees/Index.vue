<script setup>
import { reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Plus, Search } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Avatar from '@/components/Avatar.vue';
import EmptyState from '@/components/EmptyState.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { statusTone, typeTone } from '@/lib/hr';

const props = defineProps({ employees: Array, counts: Object, departments: Array, filters: Object, vocab: Object, can: Object });
const f = reactive({ search: props.filters.search ?? '', department: props.filters.department ?? '', type: props.filters.type ?? '', status: props.filters.status ?? 'current' });
let t;
watch(f, () => {
    clearTimeout(t);
    t = setTimeout(() => router.get('/hr/employees', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true }), 250);
});
</script>

<template>
    <AppLayout title="الموظفون">
        <PageHeader title="الموارد البشرية" subtitle="ملفات الفريق والمستقلين، الأقسام والفرق، والتهيئة والمغادرة.">
            <template #actions><Btn v-if="can.create" href="/hr/employees/create"><Plus class="size-4" /> موظف</Btn></template>
        </PageHeader>
        <HrTabs />

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <div class="card p-5"><p class="text-xs text-slate-500">على رأس العمل</p><p class="num mt-1 text-2xl font-bold text-navy">{{ counts.current }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">قيد التهيئة</p><p class="num mt-1 text-2xl font-bold text-brand">{{ counts.onboarding }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">مستقلون</p><p class="num mt-1 text-2xl font-bold text-plum">{{ counts.freelancers }}</p></div>
        </div>

        <div class="card overflow-hidden">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                <div class="relative w-full max-w-xs"><Search class="absolute inset-y-0 start-3 my-auto size-4 text-slate-400" /><input v-model="f.search" type="search" placeholder="الاسم، المسمى، الرقم" class="field-input ps-9" /></div>
                <select v-model="f.department" class="field-input w-auto"><option value="">كل الأقسام</option><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option></select>
                <select v-model="f.type" class="field-input w-auto"><option value="">كل الأنواع</option><option v-for="(l, k) in vocab.types" :key="k" :value="k">{{ l }}</option></select>
                <select v-model="f.status" class="field-input w-auto">
                    <option value="current">الحاليون</option>
                    <option v-for="(l, k) in vocab.statuses" :key="k" :value="k">{{ l }}</option>
                    <option value="all">الكل</option>
                </select>
            </div>
            <div class="overflow-x-auto">
                <table v-if="employees.length" class="tbl">
                    <thead><tr><th>الموظف</th><th>المسمى</th><th>القسم</th><th>المدير</th><th>النوع</th><th>الحالة</th><th>تاريخ المباشرة</th></tr></thead>
                    <tbody>
                        <tr v-for="e in employees" :key="e.id" class="cursor-pointer" @click="router.visit(`/hr/employees/${e.id}`)">
                            <td>
                                <div class="flex items-center gap-3">
                                    <span class="relative"><Avatar :name="e.name" size="size-8 text-xs" /><span v-if="e.online" class="absolute -bottom-0.5 -end-0.5 size-2.5 rounded-full bg-emerald-500 ring-2 ring-white" title="متصل الآن" /></span>
                                    <div><p class="font-medium text-navy">{{ e.name }}</p><p class="text-xs text-slate-500"><span class="num">{{ e.employee_no }}</span><span v-if="e.teams.length"> · {{ e.teams.join('، ') }}</span></p></div>
                                </div>
                            </td>
                            <td class="text-slate-600">{{ e.job_title || '—' }}</td>
                            <td class="text-slate-600">{{ e.department || '—' }}</td>
                            <td class="text-slate-600">{{ e.manager || '—' }}</td>
                            <td><Badge :tone="typeTone[e.employment_type]">{{ vocab.types[e.employment_type] }}</Badge></td>
                            <td><Badge :tone="statusTone[e.status]">{{ vocab.statuses[e.status] }}</Badge></td>
                            <td class="num text-slate-600">{{ e.hire_date || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا نتائج" text="غيّر الفلاتر أو أضف موظفاً جديداً." />
            </div>
        </div>
    </AppLayout>
</template>
