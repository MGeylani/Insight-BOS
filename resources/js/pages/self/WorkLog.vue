<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { Star, Clock } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';
import { hoursLabel, weekday } from '@/lib/hr';

const props = defineProps({ date: String, log: Object, entries: Array, draft: String, recent: Array });
const form = useForm({ date: props.date, summary: props.log?.summary ?? props.draft ?? '', blockers: props.log?.blockers ?? '' });
const save = () => form.post('/self/work-log', { preserveScroll: true });
const go = (d) => router.get('/self/work-log', { date: d });
const today = new Date().toISOString().slice(0, 10);
</script>

<template>
    <AppLayout title="سجل عملي">
        <PageHeader title="حضوري وإجازاتي" subtitle="سطور قليلة كل يوم: ماذا أنجزت، وما الذي يعيقك. يقيّمه مديرك." />
        <SelfTabs />

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="card p-6 lg:col-span-2">
                <div class="mb-4 flex flex-wrap items-center gap-3">
                    <input type="date" :value="date" :max="today" class="field-input w-auto" @change="go($event.target.value)" />
                    <span class="text-sm text-slate-500">{{ weekday(date) }}</span>
                    <span v-if="log?.rating" class="ms-auto flex items-center gap-0.5" :title="log.rating_note"><Star v-for="n in 5" :key="n" class="size-4" :class="n <= log.rating ? 'fill-amber-400 text-amber-400' : 'text-slate-300'" /></span>
                </div>
                <div v-if="entries.length" class="mb-4 rounded-xl bg-slate-50 p-3">
                    <p class="mb-2 text-xs font-medium text-slate-500">الوقت المسجل في ذلك اليوم</p>
                    <ul class="space-y-1 text-sm">
                        <li v-for="(e, i) in entries" :key="i" class="flex items-center gap-2"><Clock class="size-3.5 text-slate-400" /><span class="num text-xs text-slate-500">{{ e.code }}</span><span class="flex-1">{{ e.task || 'بلا مهمة' }}</span><span class="num text-xs">{{ hoursLabel(e.minutes) }}</span></li>
                    </ul>
                </div>
                <div class="grid gap-4">
                    <Field label="ماذا أنجزت" id="sm" :error="form.errors.summary" required><textarea id="sm" v-model="form.summary" rows="6" class="field-input" :disabled="!!log?.rated_at" /></Field>
                    <Field label="العوائق" id="bl" hint="ما ينتظر قراراً أو مواد من أحد"><textarea id="bl" v-model="form.blockers" rows="2" class="field-input" :disabled="!!log?.rated_at" /></Field>
                </div>
                <p v-if="log?.rating_note" class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">{{ log.rater }}: {{ log.rating_note }}</p>
                <div class="mt-4 flex justify-end"><Btn v-if="!log?.rated_at" :loading="form.processing" @click="save">حفظ</Btn></div>
            </div>
            <div class="card overflow-hidden">
                <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-navy">آخر السجلات</h3>
                <ul class="divide-y divide-slate-100">
                    <li v-for="l in recent" :key="l.id">
                        <button type="button" class="flex w-full items-center gap-2 px-5 py-2.5 text-start text-sm hover:bg-slate-50" :class="l.date === date ? 'bg-navy-50' : ''" @click="go(l.date)">
                            <span class="num flex-1">{{ l.date }}</span>
                            <span v-if="l.rating" class="num text-xs text-amber-600">★ {{ l.rating }}</span>
                            <span v-else class="text-xs text-slate-400">لم يُقيَّم</span>
                        </button>
                    </li>
                    <li v-if="!recent.length" class="px-5 py-4 text-sm text-slate-500">لا سجلات بعد.</li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
