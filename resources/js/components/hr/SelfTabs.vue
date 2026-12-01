<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { CalendarCheck, Palmtree, NotebookPen, IdCard, Award, ShieldCheck, HandCoins } from '@lucide/vue';

const page = usePage();
const tabs = [
    { label: 'حضوري', href: '/self/attendance', icon: CalendarCheck },
    { label: 'إجازاتي', href: '/self/leave', icon: Palmtree },
    { label: 'سجل عملي', href: '/self/work-log', icon: NotebookPen },
    // Only when staff may request an advance (payroll setting); no financial records are shown to staff.
    page.props.advance_requests && { label: 'طلب سلفة', href: '/self/advances', icon: HandCoins },
    { label: 'تقييماتي', href: '/hr/reviews', icon: Award },
    { label: 'ملفي الوظيفي', href: '/hr/me', icon: IdCard },
    { label: 'سياسة الخصوصية', href: '/privacy', icon: ShieldCheck },
].filter(Boolean);
const active = (href) => page.url === href || page.url.startsWith(href + '?');
</script>

<template>
    <nav class="mb-6 flex gap-1 overflow-x-auto rounded-2xl border border-slate-200/80 bg-white p-1">
        <Link v-for="t in tabs" :key="t.href" :href="t.href" class="flex items-center gap-2 whitespace-nowrap rounded-xl px-4 py-2 text-sm transition"
            :class="active(t.href) ? 'bg-navy text-white font-semibold' : 'text-slate-600 hover:bg-slate-100'">
            <component :is="t.icon" class="size-4" /> {{ t.label }}
        </Link>
    </nav>
</template>
