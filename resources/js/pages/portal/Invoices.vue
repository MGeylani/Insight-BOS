<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { FileDown } from '@lucide/vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import Badge from '@/components/Badge.vue';
import Btn from '@/components/Btn.vue';
import { formatDate } from '@/lib/format';
import { money, usd } from '@/lib/crm';
import { invoiceTone } from '@/lib/portal';

const props = defineProps({
    client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object,
    invoices: Array, balance: Object, statement: Object, range: Object, invoiceStatuses: Object,
});
const from = ref(props.range.from);
const to = ref(props.range.to);
const apply = () => router.get('/portal/invoices', { from: from.value, to: to.value }, { preserveScroll: true, preserveState: true });
const typeLabel = { invoice: 'فاتورة', receipt: 'دفعة', refund: 'مبلغ مردود' };
</script>

<template>
    <PortalLayout title="الفواتير والحساب" :client="client" :section="section" :nav="nav">
        <h1 class="mb-5 text-2xl font-bold text-navy">الفواتير والحساب</h1>
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="card p-5"><p class="text-xs text-slate-500">الرصيد المستحق</p><p class="num mt-1 text-2xl font-bold text-navy">{{ usd(balance.due) }}</p>
                <p class="text-xs text-slate-400"><span class="num">{{ balance.open_count }}</span> فاتورة مفتوحة</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">متأخر السداد</p><p class="num mt-1 text-2xl font-bold" :class="balance.overdue > 0 ? 'text-red-600' : 'text-slate-400'">{{ usd(balance.overdue) }}</p></div>
            <div class="card p-5"><p class="text-xs text-slate-500">رصيد دائن لكم</p><p class="num mt-1 text-2xl font-bold text-emerald-700">{{ usd(balance.credit) }}</p></div>
        </div>

        <h2 class="mb-3 mt-8 font-semibold text-navy">الفواتير</h2>
        <div class="card overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>الرقم</th><th>البيان</th><th>التاريخ</th><th>الاستحقاق</th><th>الإجمالي</th><th>المتبقي</th><th>الحالة</th><th /></tr></thead>
                <tbody>
                    <tr v-for="i in invoices" :key="i.id">
                        <td class="num whitespace-nowrap" dir="ltr">{{ i.number }}</td>
                        <td>{{ i.title }}<p v-if="i.project" class="text-xs text-slate-400">{{ i.project }}</p></td>
                        <td class="whitespace-nowrap">{{ formatDate(i.issue_date) }}</td>
                        <td class="whitespace-nowrap">{{ formatDate(i.due_date) }}</td>
                        <td class="num whitespace-nowrap">{{ money(i.total, i.currency) }}</td>
                        <td class="num whitespace-nowrap">{{ money(i.balance, i.currency) }}</td>
                        <td><Badge :tone="invoiceTone[i.status]">{{ i.status === 'issued' ? 'مستحقة للدفع' : invoiceStatuses[i.status] }}</Badge></td>
                        <td><a :href="`/portal/invoices/${i.id}/pdf`" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs text-brand hover:underline"><FileDown class="size-4" /> PDF</a></td>
                    </tr>
                    <tr v-if="!invoices.length"><td colspan="8" class="py-8 text-center text-slate-500">لا فواتير.</td></tr>
                </tbody>
            </table>
        </div>

        <div class="mb-3 mt-8 flex flex-wrap items-end gap-3">
            <h2 class="me-auto font-semibold text-navy">كشف الحساب <span class="text-xs font-normal text-slate-500">(بالدولار)</span></h2>
            <label class="text-xs text-slate-500">من <input v-model="from" type="date" dir="ltr" class="field-input mt-1 py-1.5" /></label>
            <label class="text-xs text-slate-500">إلى <input v-model="to" type="date" dir="ltr" class="field-input mt-1 py-1.5" /></label>
            <Btn size="sm" variant="secondary" @click="apply">عرض</Btn>
        </div>
        <div class="card overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>التاريخ</th><th>المستند</th><th>البيان</th><th>مدين</th><th>دائن</th><th>الرصيد</th></tr></thead>
                <tbody>
                    <tr class="bg-slate-50"><td colspan="5" class="font-medium">الرصيد الافتتاحي</td><td class="num">{{ usd(statement.opening) }}</td></tr>
                    <tr v-for="(r, k) in statement.rows" :key="k">
                        <td class="whitespace-nowrap">{{ formatDate(r.date) }}</td>
                        <td class="whitespace-nowrap">{{ typeLabel[r.type] ?? r.type }} <span class="num text-xs text-slate-400" dir="ltr">{{ r.number }}</span></td>
                        <td>{{ r.label }}</td>
                        <td class="num">{{ r.debit_usd ? usd(r.debit_usd) : '' }}</td>
                        <td class="num">{{ r.credit_usd ? usd(r.credit_usd) : '' }}</td>
                        <td class="num">{{ usd(r.balance_usd) }}</td>
                    </tr>
                    <tr class="bg-slate-50 font-semibold"><td colspan="3">الرصيد الختامي</td><td class="num">{{ usd(statement.debit) }}</td><td class="num">{{ usd(statement.credit) }}</td><td class="num">{{ usd(statement.closing) }}</td></tr>
                </tbody>
            </table>
        </div>
    </PortalLayout>
</template>
