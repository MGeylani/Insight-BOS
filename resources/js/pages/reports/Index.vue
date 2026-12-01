<script setup>
import { Link } from '@inertiajs/vue3';
import { ListChecks, Clock, Gauge, Briefcase, TrendingUp, CalendarCheck, Wallet, Package, LineChart, Banknote, ReceiptText, PieChart, FileBarChart } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';

defineProps({ groups: Array });
const icons = {
    tasks: ListChecks, time: Clock, utilization: Gauge, projects: Briefcase, sales: TrendingUp, attendance: CalendarCheck,
    payroll: Wallet, payroll_cost: PieChart, assets: Package, pnl: LineChart, cashflow: Banknote, profit: PieChart, receivables: ReceiptText,
};
</script>

<template>
    <AppLayout title="التقارير">
        <PageHeader title="التقارير" subtitle="اختر تقريراً، ثم الفترة والفلاتر. كل تقرير يُصدَّر Excel أو PDF بهوية الشركة." />

        <EmptyState v-if="!groups.length" class="card" title="لا تقارير متاحة لك" text="كل تقرير يحتاج صلاحية الموديول الذي يعرضه (المهام، المشاريع، المبيعات، الموارد البشرية، الرواتب، الأصول)." />

        <section v-for="g in groups" :key="g.key" class="mb-8">
            <h2 class="mb-3 text-sm font-semibold text-slate-500">{{ g.label }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link v-for="r in g.items" :key="r.key" :href="r.href" class="card group flex gap-4 p-5 transition hover:-translate-y-0.5 hover:shadow-md">
                    <div class="brand-gradient flex size-11 shrink-0 items-center justify-center rounded-xl text-white">
                        <component :is="icons[r.key] || FileBarChart" class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <div class="font-semibold text-navy group-hover:text-brand">{{ r.label }}</div>
                        <p class="mt-1 text-sm leading-6 text-slate-500">{{ r.description }}</p>
                    </div>
                </Link>
            </div>
        </section>
    </AppLayout>
</template>
