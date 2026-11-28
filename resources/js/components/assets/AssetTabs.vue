<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { Package, CalendarRange, Wrench, CreditCard } from '@lucide/vue';

const page = usePage();
const tabs = [
    { label: 'السجل', href: '/assets', icon: Package, exact: true },
    { label: 'الحجوزات', href: '/assets/bookings', icon: CalendarRange },
    { label: 'الصيانة', href: '/assets/maintenance', icon: Wrench },
    { label: 'الاشتراكات والتراخيص', href: '/assets/subscriptions', icon: CreditCard },
];
const active = (t) => (t.exact ? page.url === t.href || page.url.startsWith(t.href + '?') : page.url === t.href || page.url.startsWith(t.href + '?') || page.url.startsWith(t.href + '/'));
</script>

<template>
    <nav class="mb-6 flex gap-1 overflow-x-auto rounded-2xl border border-slate-200/80 bg-white p-1">
        <Link v-for="t in tabs" :key="t.href" :href="t.href" class="flex items-center gap-2 whitespace-nowrap rounded-xl px-4 py-2 text-sm transition"
            :class="active(t) ? 'bg-navy text-white font-semibold' : 'text-slate-600 hover:bg-slate-100'">
            <component :is="t.icon" class="size-4" /> {{ t.label }}
        </Link>
    </nav>
</template>
