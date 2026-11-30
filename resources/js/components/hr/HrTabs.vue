<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Users, Network, CalendarCheck, Palmtree, NotebookPen, Award, Settings2, Banknote } from '@lucide/vue';
import { useAuth } from '@/lib/auth';

const page = usePage();
const { can, perms } = useAuth();
const hrAll = computed(() => Boolean(perms.value['*']) || perms.value['hr.edit'] === 'all');
const tabs = computed(() => [
    can('hr.view') && { label: 'الموظفون', href: '/hr/employees', icon: Users },
    can('hr.view') && { label: 'الحضور', href: '/hr/attendance', icon: CalendarCheck },
    (can('hr.view') || can('hr.approve_leave')) && { label: 'الإجازات', href: '/hr/leaves', icon: Palmtree },
    can('hr.view') && { label: 'سجل العمل', href: '/hr/work-logs', icon: NotebookPen },
    can('hr.view') && { label: 'تقييم الأداء', href: '/hr/reviews', icon: Award },
    can('payroll.view') && { label: 'الرواتب', href: '/hr/payroll', icon: Banknote },
    can('hr.view') && { label: 'الأقسام والفرق', href: '/hr/structure', icon: Network },
    hrAll.value && { label: 'الإعدادات', href: '/hr/settings', icon: Settings2 },
].filter(Boolean));
const active = (href) => page.url === href || page.url.startsWith(href + '/') || page.url.startsWith(href + '?');
</script>

<template>
    <nav v-if="tabs.length" class="mb-6 flex gap-1 overflow-x-auto rounded-2xl border border-slate-200/80 bg-white p-1">
        <Link v-for="t in tabs" :key="t.href" :href="t.href" class="flex items-center gap-2 whitespace-nowrap rounded-xl px-4 py-2 text-sm transition"
            :class="active(t.href) ? 'bg-navy text-white font-semibold' : 'text-slate-600 hover:bg-slate-100'">
            <component :is="t.icon" class="size-4" /> {{ t.label }}
        </Link>
    </nav>
</template>
