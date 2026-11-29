<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';
import { leaveTone, shiftMonth, thisMonth } from '@/lib/hr';
import { ChevronRight, ChevronLeft } from '@lucide/vue';

const props = defineProps({ month: String, balances: Array, requests: Array, types: Array, statuses: Object, privacy_ack: Boolean });
const open = ref(false);
const today = new Date().toISOString().slice(0, 10);
const form = useForm({ leave_type_id: props.types[0]?.id ?? '', starts_on: today, ends_on: today, half_day: false, half_part: 'start', start_time: '09:00', end_time: '10:00', reason: '' });
const type = computed(() => props.types.find((t) => t.id === form.leave_type_id));
const hourly = computed(() => type.value?.unit === 'hour');
const unitLabel = (b) => (b.unit === 'hour' ? 'ساعة' : 'يوم');
const go = (m) => router.get('/self/leave', { month: m }, { preserveState: true });
const submit = () => form.transform((d) => (hourly.value ? { ...d, ends_on: d.starts_on, half_day: false } : { ...d, ...(d.half_day && d.half_part === 'time' ? {} : { start_time: null, end_time: null }), half_part: d.half_day ? d.half_part : null })).post('/self/leave', { preserveScroll: true, onSuccess: () => { open.value = false; form.reset(); } });
const cancel = (r) => confirm('إلغاء طلب الإجازة؟') && router.post(`/self/leave/${r.id}/cancel`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="إجازاتي">
        <PageHeader title="حضوري وإجازاتي" :subtitle="'الأرصدة الشهرية لا تُرحَّل إلى الشهر التالي.'">
            <template #actions><Btn @click="open = true"><Plus class="size-4" /> طلب إجازة</Btn></template>
        </PageHeader>
        <SelfTabs />

        <div class="mb-3 flex items-center gap-2 text-sm">
            <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100" @click="go(shiftMonth(month, -1))"><ChevronRight class="size-4" /></button>
            <span class="num font-semibold text-navy">{{ month }}</span>
            <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100 disabled:opacity-30" :disabled="month >= thisMonth()" @click="go(shiftMonth(month, 1))"><ChevronLeft class="size-4" /></button>
        </div>
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="b in balances" :key="b.type_id" class="card p-5">
                <div class="flex items-center gap-2"><span class="size-2.5 rounded-full" :style="{ background: b.color }" /><p class="text-sm font-medium">{{ b.name }}</p></div>
                <p class="num mt-2 text-2xl font-bold text-navy">{{ b.remaining === null ? '∞' : b.remaining }}</p>
                <p class="text-xs text-slate-500">
                    {{ unitLabel(b) }} · {{ b.period === 'monthly' ? `شهر ${b.window}` : `سنة ${b.window}` }}
                    <template v-if="b.allowance !== null"> · من {{ b.allowance }}</template><template v-else> · بلا حد</template>
                    · استُخدم {{ b.used }}<template v-if="b.late"> (منها تأخير {{ b.late }})</template><template v-if="b.pending"> · معلّق {{ b.pending }}</template>
                </p>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table v-if="requests.length" class="tbl">
                    <thead><tr><th>النوع</th><th>من</th><th>إلى</th><th>الأيام</th><th>الحالة</th><th>ملاحظة</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="r in requests" :key="r.id">
                            <td><span class="me-1 inline-block size-2 rounded-full" :style="{ background: r.color }" />{{ r.type }}</td>
                            <td class="num">{{ r.starts_on }}</td>
                            <td class="num">{{ r.minutes ? `${r.start_time}–${r.end_time}` : r.ends_on }}</td>
                            <td class="num"><template v-if="r.minutes">{{ +(r.minutes / 60).toFixed(2) }} س</template><template v-else>{{ r.days }}<span v-if="r.half_day" class="text-xs text-slate-500"> (نصف يوم: {{ { start: 'بداية الدوام', end: 'نهاية الدوام', time: `${r.start_time}–${r.end_time}` }[r.half_part ?? 'start'] }})</span></template></td>
                            <td><Badge :tone="leaveTone[r.status]">{{ statuses[r.status] }}</Badge><p v-if="r.decider" class="mt-0.5 text-xs text-slate-400">{{ r.decider }}</p></td>
                            <td class="max-w-64 text-xs text-slate-600">{{ r.decision_note || r.reason }}</td>
                            <td><button v-if="r.can_cancel" type="button" class="text-xs text-red-600 hover:underline" @click="cancel(r)">إلغاء</button></td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else title="لا طلبات بعد" text="اطلب إجازتك من هنا، وتصل لمديرك أو للموارد البشرية للاعتماد." />
            </div>
        </div>

        <Modal v-model="open" title="طلب إجازة">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="النوع" id="lt" :error="form.errors.leave_type_id" class="sm:col-span-2">
                    <select id="lt" v-model="form.leave_type_id" class="field-input"><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                </Field>
                <template v-if="hourly">
                    <Field label="اليوم" id="ld" :error="form.errors.starts_on" class="sm:col-span-2"><input id="ld" v-model="form.starts_on" type="date" class="field-input" /></Field>
                    <Field label="من الساعة" id="lf"><input id="lf" v-model="form.start_time" type="time" class="field-input" /></Field>
                    <Field label="إلى الساعة" id="lt2" :error="form.errors.end_time"><input id="lt2" v-model="form.end_time" type="time" class="field-input" /></Field>
                </template>
                <template v-else>
                    <Field label="من" id="ls" :error="form.errors.starts_on"><input id="ls" v-model="form.starts_on" type="date" class="field-input" @change="form.ends_on < form.starts_on && (form.ends_on = form.starts_on)" /></Field>
                    <Field label="إلى" id="le" :error="form.errors.ends_on"><input id="le" v-model="form.ends_on" type="date" :min="form.starts_on" class="field-input" /></Field>
                    <div class="sm:col-span-2"><Toggle v-if="form.starts_on === form.ends_on" v-model="form.half_day" label="نصف يوم" /><p v-if="form.errors.half_day" class="field-error">{{ form.errors.half_day }}</p></div>
                    <template v-if="form.half_day && form.starts_on === form.ends_on">
                        <Field label="موضع نصف اليوم" id="lhp" class="sm:col-span-2" hint="بداية الدوام تلغي التأخير، ونهايته تلغي الخروج المبكر، والوقت المحدد لا يلغي شيئاً.">
                            <select id="lhp" v-model="form.half_part" class="field-input"><option value="start">بداية الدوام</option><option value="end">نهاية الدوام</option><option value="time">وقت محدد</option></select>
                        </Field>
                        <template v-if="form.half_part === 'time'">
                            <Field label="من الساعة" id="lhf" :error="form.errors.start_time"><input id="lhf" v-model="form.start_time" type="time" class="field-input" /></Field>
                            <Field label="إلى الساعة" id="lht"><input id="lht" v-model="form.end_time" type="time" class="field-input" /></Field>
                        </template>
                    </template>
                </template>
                <Field label="السبب (اختياري)" id="lr" class="sm:col-span-2"><textarea id="lr" v-model="form.reason" rows="2" class="field-input" /></Field>
            </div>
            <p class="mt-3 text-xs text-slate-500">{{ hourly ? 'إذن بالساعات ضمن يوم عمل (تأخير صباحي، خروج مبكر، مشوار).' : 'تُحسب أيام العمل حسب أيام دوامك، دون العطل الرسمية.' }}</p>
            <template #footer><Btn variant="secondary" @click="open = false">تراجع</Btn><Btn :loading="form.processing" @click="submit">إرسال الطلب</Btn></template>
        </Modal>
    </AppLayout>
</template>
