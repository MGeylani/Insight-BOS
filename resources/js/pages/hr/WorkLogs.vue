<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Star, Clock, AlertCircle } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Avatar from '@/components/Avatar.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { hoursLabel, weekday } from '@/lib/hr';

const props = defineProps({ date: String, rows: Array });
const today = new Date().toISOString().slice(0, 10);
const go = (d) => router.get('/hr/work-logs', { date: d });
const rating = ref(null);
const form = useForm({ rating: 0, note: '' });
const startRate = (r) => { rating.value = r.log.id; form.rating = r.log.rating ?? 0; form.note = r.log.rating_note ?? ''; };
const save = () => form.post(`/hr/work-logs/${rating.value}/rate`, { preserveScroll: true, onSuccess: () => (rating.value = null) });
const written = () => props.rows.filter((r) => r.log).length;
</script>

<template>
    <AppLayout title="سجل العمل">
        <PageHeader title="الموارد البشرية" subtitle="ما كتبه فريقك عن يومه، مع الوقت المسجل، وتقييمك له." />
        <HrTabs />

        <div class="mb-4 flex flex-wrap items-center gap-3">
            <input type="date" :value="date" :max="today" class="field-input w-auto" @change="go($event.target.value)" />
            <span class="text-sm text-slate-500">{{ weekday(date) }} · كتب {{ written() }} من {{ rows.length }}</span>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div v-for="r in rows" :key="r.user_id" class="card p-5">
                <div class="mb-3 flex items-center gap-3">
                    <Avatar :name="r.name" size="size-8 text-xs" />
                    <p class="flex-1 font-medium">{{ r.name }}</p>
                    <span v-if="r.log?.rating" class="flex items-center gap-0.5"><Star v-for="n in 5" :key="n" class="size-3.5" :class="n <= r.log.rating ? 'fill-amber-400 text-amber-400' : 'text-slate-300'" /></span>
                </div>
                <template v-if="r.log">
                    <p class="whitespace-pre-line text-sm text-slate-700">{{ r.log.summary }}</p>
                    <p v-if="r.log.blockers" class="mt-2 flex gap-1.5 rounded-lg bg-red-50 p-2 text-sm text-red-800"><AlertCircle class="mt-0.5 size-4 shrink-0" />{{ r.log.blockers }}</p>
                </template>
                <p v-else class="text-sm text-slate-400">لم يكتب سجل هذا اليوم.</p>
                <ul v-if="r.entries.length" class="mt-3 space-y-0.5 border-t border-slate-100 pt-2 text-xs text-slate-500">
                    <li v-for="(e, i) in r.entries" :key="i" class="flex items-center gap-1.5"><Clock class="size-3" /><span class="flex-1 truncate">{{ e.task || 'بلا مهمة' }}</span><span class="num">{{ hoursLabel(e.minutes) }}</span></li>
                </ul>
                <div v-if="r.log?.can_rate" class="mt-3 border-t border-slate-100 pt-3">
                    <div v-if="rating === r.log.id" class="space-y-2">
                        <div class="flex gap-1"><button v-for="n in 5" :key="n" type="button" @click="form.rating = n"><Star class="size-6" :class="n <= form.rating ? 'fill-amber-400 text-amber-400' : 'text-slate-300'" /></button></div>
                        <textarea v-model="form.note" rows="2" class="field-input" placeholder="ملاحظة للموظف (اختياري)" />
                        <p v-if="form.errors.rating" class="field-error">اختر التقييم.</p>
                        <div class="flex justify-end gap-2"><Btn size="sm" variant="secondary" @click="rating = null">تراجع</Btn><Btn size="sm" :loading="form.processing" @click="save">حفظ</Btn></div>
                    </div>
                    <button v-else type="button" class="text-xs text-brand hover:underline" @click="startRate(r)">{{ r.log.rating ? 'تعديل التقييم' : 'تقييم' }}</button>
                    <p v-if="r.log.rating_note && rating !== r.log.id" class="mt-1 text-xs text-slate-500">{{ r.log.rating_note }}</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
