<script setup>
import { Link } from '@inertiajs/vue3';
import { PackageCheck, Briefcase, Wallet, MessageSquarePlus, ArrowLeft } from '@lucide/vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import Badge from '@/components/Badge.vue';
import ProgressBar from '@/components/portal/ProgressBar.vue';
import { formatDate } from '@/lib/format';
import { usd } from '@/lib/crm';
import { deliverableTone, projectTone } from '@/lib/portal';

defineProps({
    client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object,
    projects: Array, awaiting: Array, recent: Array, balance: Object, requests: Array,
});
</script>

<template>
    <PortalLayout title="الرئيسية" :client="client" :section="section" :nav="nav">
        <h1 class="text-2xl font-bold text-navy">أهلاً بك</h1>
        <p class="mt-1 text-sm text-slate-500">هنا تتابع مشاريعك مع Insight Media، وتعتمد التسليمات، وترسل طلباتك الجديدة.</p>

        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <Link href="/portal/deliverables" class="card flex items-center gap-3 p-5 transition hover:shadow-md">
                <span class="flex size-11 items-center justify-center rounded-xl bg-amber-50 text-amber-600"><PackageCheck class="size-5" /></span>
                <div><p class="text-xs text-slate-500">بانتظار اعتمادك</p><p class="num text-2xl font-bold text-navy">{{ awaiting.length }}</p></div>
            </Link>
            <Link href="/portal/projects" class="card flex items-center gap-3 p-5 transition hover:shadow-md">
                <span class="flex size-11 items-center justify-center rounded-xl bg-sky/10 text-brand"><Briefcase class="size-5" /></span>
                <div><p class="text-xs text-slate-500">مشاريع جارية</p><p class="num text-2xl font-bold text-navy">{{ projects.length }}</p></div>
            </Link>
            <Link v-if="balance" href="/portal/invoices" class="card flex items-center gap-3 p-5 transition hover:shadow-md">
                <span class="flex size-11 items-center justify-center rounded-xl" :class="balance.overdue > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600'"><Wallet class="size-5" /></span>
                <div><p class="text-xs text-slate-500">الرصيد المستحق</p><p class="num text-2xl font-bold text-navy">{{ usd(balance.due) }}</p>
                    <p v-if="balance.overdue > 0" class="text-xs text-red-600">منها متأخر <span class="num">{{ usd(balance.overdue) }}</span></p></div>
            </Link>
            <Link v-else href="/portal/requests" class="card flex items-center gap-3 p-5 transition hover:shadow-md">
                <span class="flex size-11 items-center justify-center rounded-xl bg-orchid/10 text-orchid"><MessageSquarePlus class="size-5" /></span>
                <div><p class="text-xs text-slate-500">طلب جديد</p><p class="text-sm font-semibold text-navy">أرسل طلبك للفريق</p></div>
            </Link>
        </div>

        <section v-if="awaiting.length" class="mt-8">
            <h2 class="mb-3 font-semibold text-navy">بانتظار اعتمادك</h2>
            <div class="grid gap-3 md:grid-cols-2">
                <Link v-for="d in awaiting" :key="d.id" :href="`/portal/deliverables/${d.id}`" class="card flex items-center gap-4 p-4 transition hover:shadow-md">
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-slate-800">{{ d.title }}</p>
                        <p class="text-xs text-slate-500">{{ d.project?.name }} · النسخة ن{{ d.file?.version }} · أُرسل {{ formatDate(d.sent_at) }}</p>
                    </div>
                    <span class="flex items-center gap-1 text-sm font-medium text-brand">راجِع <ArrowLeft class="size-4" /></span>
                </Link>
            </div>
        </section>

        <div class="mt-8 grid gap-6 lg:grid-cols-2">
            <section>
                <h2 class="mb-3 font-semibold text-navy">مشاريعك الجارية</h2>
                <div v-if="projects.length" class="space-y-3">
                    <Link v-for="p in projects" :key="p.id" :href="`/portal/projects/${p.id}`" class="card block p-4 transition hover:shadow-md">
                        <div class="flex items-center gap-2">
                            <p class="min-w-0 flex-1 truncate font-semibold text-slate-800">{{ p.name }}</p>
                            <Badge :tone="projectTone[p.status]">{{ projectStatuses[p.status] }}</Badge>
                        </div>
                        <ProgressBar class="mt-3" :value="p.progress" />
                        <p class="mt-2 text-xs text-slate-500"><template v-if="p.due_date">التسليم المتوقع {{ formatDate(p.due_date) }}</template>
                            <template v-if="p.awaiting"> · <span class="text-amber-700"><span class="num">{{ p.awaiting }}</span> بانتظار اعتمادك</span></template></p>
                    </Link>
                </div>
                <p v-else class="card p-6 text-center text-sm text-slate-500">لا مشاريع جارية حالياً.</p>
            </section>
            <section>
                <div class="mb-3 flex items-center"><h2 class="me-auto font-semibold text-navy">آخر طلباتك</h2><Link href="/portal/requests" class="text-sm text-brand hover:underline">طلب جديد</Link></div>
                <div v-if="requests.length" class="card divide-y divide-slate-100">
                    <div v-for="r in requests" :key="r.id" class="flex items-center gap-3 px-4 py-3 text-sm">
                        <span class="num text-xs text-slate-400" dir="ltr">{{ r.code }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ r.title }}</span>
                        <span class="rounded-full px-2 py-0.5 text-xs" :style="{ background: (r.status?.color ?? '#94a3b8') + '22', color: r.status?.color }">{{ r.done ? 'منجز' : r.status?.name }}</span>
                    </div>
                </div>
                <p v-else class="card p-6 text-center text-sm text-slate-500">لم ترسل طلبات بعد.</p>
                <template v-if="recent.length">
                    <h2 class="mb-3 mt-6 font-semibold text-navy">آخر القرارات</h2>
                    <div class="card divide-y divide-slate-100">
                        <Link v-for="d in recent" :key="d.id" :href="`/portal/deliverables/${d.id}`" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-slate-50">
                            <span class="min-w-0 flex-1 truncate">{{ d.title }}</span>
                            <Badge :tone="deliverableTone[d.status]">{{ deliverableStatuses[d.status] }}</Badge>
                        </Link>
                    </div>
                </template>
            </section>
        </div>
    </PortalLayout>
</template>
