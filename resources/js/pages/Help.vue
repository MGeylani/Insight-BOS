<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { LifeBuoy, Printer } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';

const props = defineProps({ guide: Array });
const open = ref(props.guide[0]?.key);
const print = () => window.print();
</script>

<template>
    <AppLayout title="دليل الاستخدام">
        <PageHeader title="دليل الاستخدام" subtitle="صفحة واحدة لكل دور: ما تفعله في Insight BOS، بالترتيب الذي تفعله به.">
            <template #actions><Btn variant="secondary" class="print:hidden" @click="print"><Printer class="size-4" /> طباعة</Btn></template>
        </PageHeader>

        <div class="mb-6 flex flex-wrap gap-1.5 print:hidden">
            <button v-for="s in guide" :key="s.key" class="rounded-full px-3.5 py-1.5 text-sm" :class="open === s.key ? 'bg-navy text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'" @click="open = s.key">{{ s.title }}</button>
        </div>

        <section v-for="s in guide" :key="s.key" class="card mb-6 p-6 sm:p-8 print:block print:break-inside-avoid print:shadow-none" :class="open === s.key ? '' : 'hidden'">
            <h2 class="flex items-center gap-2 text-xl font-bold text-navy"><LifeBuoy class="size-5 text-brand" /> {{ s.title }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ s.intro }}</p>
            <ol class="mt-5 space-y-4">
                <li v-for="(step, i) in s.steps" :key="i" class="flex gap-3">
                    <span class="num flex size-7 shrink-0 items-center justify-center rounded-full bg-brand/10 text-sm font-bold text-brand">{{ i + 1 }}</span>
                    <div><p class="font-semibold text-slate-800">{{ step[0] }}</p><p class="mt-0.5 text-sm leading-relaxed text-slate-600">{{ step[1] }}</p></div>
                </li>
            </ol>
            <div class="mt-6 flex flex-wrap gap-2 border-t border-slate-100 pt-4 print:hidden">
                <Link v-for="l in s.links" :key="l[1]" :href="l[1]" class="rounded-lg bg-slate-100 px-3 py-1.5 text-sm text-navy hover:bg-slate-200">{{ l[0] }}</Link>
            </div>
        </section>
    </AppLayout>
</template>
