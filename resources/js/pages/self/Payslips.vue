<script setup>
import { reactive } from 'vue';
import { ChevronDown, FileText, Download } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';
import { formatDate } from '@/lib/format';
import { money, monthLabel } from '@/lib/crm';

defineProps({ payslips: Array, methods: Object });
const opened = reactive({});
</script>

<template>
    <AppLayout title="قسائمي">
        <PageHeader title="حضوري وإجازاتي" subtitle="قسيمة كل شهر صُرف راتبه، بالدولار، مع بنودها وملف PDF." />
        <SelfTabs />

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table v-if="payslips.length" class="tbl">
                    <thead><tr><th /><th>الشهر</th><th>صُرف في</th><th>الطريقة</th><th>المستحقات</th><th>الخصومات</th><th>الصافي</th><th /></tr></thead>
                    <tbody>
                        <template v-for="p in payslips" :key="p.id">
                            <tr class="cursor-pointer" @click="opened[p.id] = !opened[p.id]">
                                <td class="w-8"><ChevronDown class="size-4 text-slate-400 transition" :class="{ '-rotate-90': !opened[p.id] }" /></td>
                                <td class="font-semibold text-navy">{{ monthLabel(p.month) }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ p.paid_on ? formatDate(p.paid_on) : '—' }}</td>
                                <td class="text-sm text-slate-600">{{ methods[p.payment_method] ?? '—' }}</td>
                                <td class="num">{{ money(p.earnings) }}</td>
                                <td class="num text-red-700">{{ p.deductions ? money(p.deductions) : '—' }}</td>
                                <td class="num font-semibold text-plum">{{ money(p.net) }}</td>
                                <td class="whitespace-nowrap" @click.stop>
                                    <a :href="`/self/payslips/${p.id}/pdf`" target="_blank" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-medium text-brand hover:bg-slate-100"><FileText class="size-4" /> عرض</a>
                                    <a :href="`/self/payslips/${p.id}/pdf?download=1`" class="inline-flex items-center rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-navy" title="تنزيل"><Download class="size-4" /></a>
                                </td>
                            </tr>
                            <tr v-if="opened[p.id]" class="bg-slate-50/60">
                                <td />
                                <td colspan="7" class="py-3">
                                    <ul class="grid gap-1.5 text-sm sm:grid-cols-2">
                                        <li v-for="(i, k) in p.items" :key="k" class="flex items-center justify-between gap-3 rounded-lg bg-white px-3 py-2 ring-1 ring-slate-200/70">
                                            <span>{{ i.label }}</span>
                                            <span class="num font-medium" :class="i.direction === 'earning' ? 'text-emerald-700' : 'text-red-700'">{{ i.direction === 'earning' ? '+' : '−' }}{{ money(i.amount) }}</span>
                                        </li>
                                    </ul>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <EmptyState v-else title="لا قسائم بعد" text="تظهر قسيمة الشهر هنا عند صرف الرواتب، وتصلك نسخة منها بالبريد." />
            </div>
        </div>
    </AppLayout>
</template>
