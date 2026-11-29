<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { CircleCheckBig } from '@lucide/vue';

const page = usePage();
const company = computed(() => page.props.company?.name ?? 'Insight Media');
</script>

<template>
    <Head :title="company" />
    <div class="flex min-h-screen flex-col bg-slate-50" dir="rtl">
        <header class="brand-gradient px-6 py-6"><img src="/images/logo-white.svg" :alt="company" class="mx-auto h-9" /></header>
        <main class="mx-auto mt-10 w-full max-w-md px-4">
            <div class="card p-8 text-center">
                <CircleCheckBig class="mx-auto size-12 text-emerald-600" />
                <p class="mt-3 text-lg font-semibold text-navy">{{ page.props.flash?.success ?? 'شكراً لك.' }}</p>
                <p class="mt-1 text-sm text-slate-500">سيتابع فريق {{ company }} الخطوة التالية معك.</p>
            </div>
        </main>
    </div>
</template>
