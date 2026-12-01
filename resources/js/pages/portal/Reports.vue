<script setup>
import { FileBarChart, Download, Eye } from '@lucide/vue';
import PortalLayout from '@/layouts/PortalLayout.vue';

defineProps({ client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object, months: Array });
</script>

<template>
    <PortalLayout title="التقارير الشهرية" :client="client" :section="section" :nav="nav">
        <h1 class="mb-1 text-2xl font-bold text-navy">التقارير الشهرية</h1>
        <p class="mb-5 text-sm text-slate-500">ما أنجزناه لكم في كل شهر: المشاريع وتقدمها، المراحل، التسليمات المرسلة والمعتمدة، وما ينتظر مراجعتكم.</p>
        <ul v-if="months.length" class="card divide-y divide-slate-100">
            <li v-for="m in months" :key="m.month" class="flex items-center gap-3 px-4 py-3">
                <div class="brand-gradient flex size-9 shrink-0 items-center justify-center rounded-lg text-white"><FileBarChart class="size-4" /></div>
                <a :href="`/portal/reports/${m.month}`" target="_blank" rel="noopener" class="flex-1 font-medium text-slate-800 hover:text-brand hover:underline">تقرير {{ m.label }}</a>
                <a :href="`/portal/reports/${m.month}`" target="_blank" rel="noopener" class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-brand" title="عرض"><Eye class="size-4" /></a>
                <a :href="`/portal/reports/${m.month}?download=1`" class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-brand" title="تنزيل"><Download class="size-4" /></a>
            </li>
        </ul>
        <p v-else class="card p-10 text-center text-slate-500">يظهر أول تقرير هنا بعد انتهاء أول شهر من عملنا معاً.</p>
    </PortalLayout>
</template>
