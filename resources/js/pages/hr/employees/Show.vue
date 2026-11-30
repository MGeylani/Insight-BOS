<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, UserX, UserCheck, ShieldCheck, Plus, Trash2, CheckCircle2, Circle, Clock, ListChecks, Mail, Phone, Gift } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Avatar from '@/components/Avatar.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import AttachmentsPanel from '@/components/AttachmentsPanel.vue';
import HrTabs from '@/components/hr/HrTabs.vue';
import { statusTone, typeTone, hoursLabel, money } from '@/lib/hr';

const props = defineProps({ employee: Object, checklists: Array, files: Object, vocab: Object, can: Object, bonuses: Array });

// A bonus for this person (their manager or payroll), for the current month by default.
const giving = ref(false);
const bonus = useForm({ user_id: props.employee.user.id, month: new Date().toISOString().slice(0, 7), kind: 'bonus', amount: '', reason: '' });
const addBonus = () => bonus.post('/hr/payroll/adjustments', { preserveScroll: true, onSuccess: () => { giving.value = false; bonus.reset('amount', 'reason'); } });
const delBonus = (b) => confirm(`حذف «${b.reason}»؟`) && router.delete(`/hr/payroll/adjustments/${b.id}`, { preserveScroll: true });
const e = props.employee;
const keep = { preserveScroll: true, preserveState: true };
const days = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

const leaving = ref(false);
const leave = useForm({ end_date: new Date().toISOString().slice(0, 10), reason: '' });
const terminate = () => leave.post(`/hr/employees/${e.id}/terminate`, { ...keep, onSuccess: () => (leaving.value = false) });
const reinstate = () => confirm('إعادة الموظف إلى العمل وتفعيل حسابه؟') && router.post(`/hr/employees/${e.id}/reinstate`, {}, keep);

const startChecklist = (kind) => router.post(`/hr/employees/${e.id}/checklists`, { kind }, keep);
const toggle = (item) => router.post(`/hr/checklist-items/${item.id}/toggle`, { done: !item.done_at }, keep);
const removeItem = (item) => router.delete(`/hr/checklist-items/${item.id}`, keep);
const removeChecklist = (c) => confirm(`حذف قائمة «${c.title}»؟`) && router.delete(`/hr/checklists/${c.id}`, keep);
const adding = ref(null);
const item = useForm({ title: '', owner: 'hr', due_date: '' });
const addItem = (c) => item.post(`/hr/checklists/${c.id}/items`, { ...keep, onSuccess: () => { item.reset(); adding.value = null; } });
const overdue = (i) => !i.done_at && i.due_date && i.due_date < new Date().toISOString().slice(0, 10);
const openKinds = (kind) => props.checklists.some((c) => c.kind === kind && !c.completed_at);
</script>

<template>
    <AppLayout :title="e.user.name">
        <PageHeader :title="e.user.name" :subtitle="[e.job_title, e.department, e.employee_no].filter(Boolean).join(' · ')">
            <template #actions>
                <Btn v-if="can.users" variant="secondary" :href="`/admin/users/${e.user.id}/edit`"><ShieldCheck class="size-4" /> الحساب والصلاحيات</Btn>
                <Btn v-if="can.edit" variant="secondary" :href="`/hr/employees/${e.id}/edit`"><Pencil class="size-4" /> تعديل</Btn>
                <Btn v-if="can.terminate && e.status !== 'left'" variant="danger" @click="leaving = true"><UserX class="size-4" /> إنهاء الخدمة</Btn>
                <Btn v-if="can.terminate && e.status === 'left'" @click="reinstate"><UserCheck class="size-4" /> إعادة للعمل</Btn>
            </template>
        </PageHeader>
        <HrTabs />

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <div class="card p-6">
                    <div class="mb-5 flex flex-wrap items-center gap-4">
                        <Avatar :name="e.user.name" size="size-14 text-lg" />
                        <div class="flex-1">
                            <div class="flex flex-wrap gap-2">
                                <Badge :tone="statusTone[e.status]">{{ vocab.statuses[e.status] }}</Badge>
                                <Badge :tone="typeTone[e.employment_type]">{{ vocab.types[e.employment_type] }}</Badge>
                                <Badge v-if="!e.user.is_active" tone="red">لا يدخل النظام</Badge>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-4 text-sm text-slate-600">
                                <span class="flex items-center gap-1"><Mail class="size-4 text-slate-400" /><span dir="ltr">{{ e.user.email }}</span></span>
                                <span v-if="e.user.phone" class="flex items-center gap-1"><Phone class="size-4 text-slate-400" /><span dir="ltr">{{ e.user.phone }}</span></span>
                            </div>
                        </div>
                    </div>
                    <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div><dt class="text-xs text-slate-500">القسم</dt><dd class="mt-0.5 font-medium">{{ e.department || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">المدير المباشر</dt><dd class="mt-0.5 font-medium">{{ e.manager || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">تاريخ المباشرة</dt><dd class="num mt-0.5 font-medium">{{ e.hire_date || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">مكان العمل</dt><dd class="mt-0.5 font-medium">{{ e.work_location || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">ساعات اليوم</dt><dd class="num mt-0.5 font-medium">{{ e.user.capacity_hours }} ساعة</dd></div>
                        <div><dt class="text-xs text-slate-500">أيام الدوام</dt><dd class="mt-0.5 font-medium">{{ e.user.work_days.map((d) => days[d]).join('، ') }} <span class="text-xs font-normal text-slate-400">{{ e.user.own_days ? '(خاصة)' : '(جدول الشركة)' }}</span>
                            <ul v-if="e.user.day_schedules?.length > 1" class="mt-1 space-y-0.5 text-xs font-normal text-slate-500">
                                <li v-for="s in e.user.day_schedules" :key="s.from">من <span class="num">{{ s.from }}</span>: {{ s.days.length ? s.days.map((d) => days[d]).join('، ') : 'جدول الشركة' }}</li>
                            </ul></dd></div>
                        <div v-if="e.user.contractor"><dt class="text-xs text-slate-500">متعاقد · المورد في المالية</dt><dd class="mt-0.5 font-medium">
                            <a v-if="e.user.vendor" :href="`/finance/vendors/${e.user.vendor.id}`" class="text-brand hover:underline">{{ e.user.vendor.name }}</a><span v-else class="text-amber-700">غير مربوط بمورد</span></dd></div>
                        <div v-if="e.personal_email"><dt class="text-xs text-slate-500">البريد الشخصي</dt><dd class="mt-0.5 font-medium" dir="ltr">{{ e.personal_email }}</dd></div>
                        <div v-if="e.address"><dt class="text-xs text-slate-500">العنوان</dt><dd class="mt-0.5 font-medium">{{ e.address }}</dd></div>
                        <div v-if="e.emergency_name || e.emergency_phone"><dt class="text-xs text-slate-500">جهة الطوارئ</dt><dd class="mt-0.5 font-medium">{{ e.emergency_name }} <span dir="ltr">{{ e.emergency_phone }}</span></dd></div>
                        <div v-if="e.status === 'left'"><dt class="text-xs text-slate-500">انتهاء الخدمة</dt><dd class="mt-0.5 font-medium"><span class="num">{{ e.end_date }}</span> — {{ e.end_reason }}</dd></div>
                    </dl>
                    <div v-if="e.skills.length" class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
                        <Badge v-for="s in e.skills" :key="s" tone="sky">{{ s }}</Badge>
                    </div>
                    <p v-if="e.notes" class="mt-4 whitespace-pre-line rounded-xl bg-slate-50 p-3 text-sm text-slate-600">{{ e.notes }}</p>
                </div>

                <div class="card p-6">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-semibold text-navy">التهيئة والمغادرة</h2>
                        <div v-if="can.checklists" class="flex gap-2">
                            <Btn v-if="!openKinds('onboarding') && e.status !== 'left'" size="sm" variant="secondary" @click="startChecklist('onboarding')"><Plus class="size-3.5" /> قائمة تهيئة</Btn>
                            <Btn v-if="!openKinds('offboarding')" size="sm" variant="secondary" @click="startChecklist('offboarding')"><Plus class="size-3.5" /> قائمة مغادرة</Btn>
                        </div>
                    </div>
                    <p v-if="!checklists.length" class="text-sm text-slate-500">لا توجد قوائم. أنشئ قائمة التهيئة للموظف الجديد، أو قائمة المغادرة عند انتهاء خدمته.</p>
                    <div v-for="c in checklists" :key="c.id" class="mb-4 rounded-xl border border-slate-200 last:mb-0">
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                            <div class="flex items-center gap-2">
                                <ListChecks class="size-4 text-brand" />
                                <span class="font-medium">{{ c.title }}</span>
                                <span class="num text-xs text-slate-500">{{ c.items.filter((i) => i.done_at).length }}/{{ c.items.length }}</span>
                                <Badge v-if="c.completed_at" tone="green">مكتملة</Badge>
                            </div>
                            <button v-if="can.checklists" type="button" class="text-slate-400 hover:text-red-600" title="حذف القائمة" @click="removeChecklist(c)"><Trash2 class="size-4" /></button>
                        </div>
                        <ul class="divide-y divide-slate-100">
                            <li v-for="i in c.items" :key="i.id" class="group flex items-center gap-3 px-4 py-2.5 text-sm">
                                <button type="button" :disabled="!i.can_tick" class="disabled:cursor-not-allowed" @click="toggle(i)">
                                    <CheckCircle2 v-if="i.done_at" class="size-5 text-emerald-600" /><Circle v-else class="size-5 text-slate-300" />
                                </button>
                                <span class="flex-1" :class="i.done_at ? 'text-slate-400 line-through' : ''">{{ i.title }}</span>
                                <span class="text-xs text-slate-500">{{ vocab.owners[i.owner] }}</span>
                                <span v-if="i.due_date" class="num flex items-center gap-1 text-xs" :class="overdue(i) ? 'text-red-600' : 'text-slate-500'"><Clock class="size-3" />{{ i.due_date }}</span>
                                <span v-if="i.done_by" class="text-xs text-slate-400">{{ i.done_by }}</span>
                                <button v-if="can.checklists" type="button" class="text-slate-300 opacity-0 hover:text-red-600 group-hover:opacity-100" @click="removeItem(i)"><Trash2 class="size-3.5" /></button>
                            </li>
                        </ul>
                        <div v-if="can.checklists" class="border-t border-slate-100 px-4 py-2">
                            <form v-if="adding === c.id" class="flex flex-wrap items-center gap-2" @submit.prevent="addItem(c)">
                                <input v-model="item.title" class="field-input flex-1" placeholder="بند جديد" required />
                                <select v-model="item.owner" class="field-input w-auto"><option v-for="(l, k) in vocab.owners" :key="k" :value="k">{{ l }}</option></select>
                                <input v-model="item.due_date" type="date" class="field-input w-auto" />
                                <Btn size="sm" type="submit" :loading="item.processing">إضافة</Btn>
                            </form>
                            <button v-else type="button" class="text-xs text-brand hover:underline" @click="adding = c.id">+ بند</button>
                        </div>
                    </div>
                </div>

                <AttachmentsPanel v-if="files" :files="files" title="الوثائق" hint="العقد، صورة الهوية، الشهادات…" />
            </div>

            <div class="space-y-6">
                <div class="card grid grid-cols-2 gap-4 p-5">
                    <div><p class="text-xs text-slate-500">ساعات هذا الشهر</p><p class="num mt-1 text-xl font-bold text-navy">{{ hoursLabel(e.month_minutes) }}</p></div>
                    <div><p class="text-xs text-slate-500">مهام مفتوحة</p><p class="num mt-1 text-xl font-bold text-navy">{{ e.open_tasks }}</p></div>
                </div>

                <div v-if="e.pay" class="card p-5">
                    <h3 class="mb-3 text-sm font-semibold text-navy">الأجر والتكلفة</h3>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">{{ vocab.pay_types[e.pay.pay_type] }}</dt><dd class="num font-medium">{{ money(e.pay.base_salary, e.pay.pay_currency) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">البدلات</dt><dd class="num font-medium">{{ money(e.pay.allowances, e.pay.pay_currency) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">تكلفة الساعة</dt><dd class="num font-medium"><template v-if="e.pay.hourly_cost !== null">{{ money(e.pay.hourly_cost) }}</template><template v-else-if="e.pay.hourly_cost_auto !== null">{{ money(e.pay.hourly_cost_auto) }} <span class="text-xs font-normal text-slate-500">(تلقائي: الراتب ÷ 22 ÷ 8)</span></template><template v-else>—</template></dd></div>
                        <div v-if="e.pay.commission_rate" class="flex justify-between"><dt class="text-slate-500">عمولة المبيعات</dt><dd class="num font-medium">{{ e.pay.commission_rate }}%</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">الصرف</dt><dd class="text-end">{{ vocab.payment_methods[e.pay.pay_method] ?? '—' }}<p v-if="e.pay.payout" class="text-xs text-slate-500">{{ e.pay.payout }}</p></dd></div>
                    </dl>
                </div>

                <div v-if="can.bonus" class="card p-5">
                    <div class="mb-3 flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-navy">المكافآت</h3>
                        <Btn size="sm" variant="secondary" @click="giving = true"><Gift class="size-3.5" /> مكافأة</Btn>
                    </div>
                    <p v-if="!bonuses.length" class="text-sm text-slate-500">تُضاف إلى كشف رواتب الشهر الذي تختاره، بمبلغ وسبب.</p>
                    <ul class="space-y-1.5 text-sm">
                        <li v-for="b in bonuses" :key="b.id" class="flex items-center gap-2">
                            <span class="num text-xs text-slate-500">{{ b.month }}</span>
                            <span class="min-w-0 flex-1 truncate">{{ b.reason }}</span>
                            <span class="num" :class="b.kind === 'bonus' ? 'text-emerald-700' : 'text-red-700'">{{ money(b.amount) }}</span>
                            <button type="button" class="text-slate-400 hover:text-red-600" @click="delBonus(b)"><Trash2 class="size-3.5" /></button>
                        </li>
                    </ul>
                </div>

                <div class="card p-5">
                    <h3 class="mb-3 text-sm font-semibold text-navy">الفرق</h3>
                    <p v-if="!e.teams.length" class="text-sm text-slate-500">ليس في أي فريق.</p>
                    <div class="flex flex-wrap gap-2"><Badge v-for="t in e.teams" :key="t.id" :tone="t.leader ? 'navy' : 'slate'">{{ t.name }}<span v-if="t.leader"> · قائد</span></Badge></div>
                </div>

                <div v-if="e.locations?.length" class="card p-5">
                    <h3 class="mb-3 text-sm font-semibold text-navy">أماكن العمل الخاصة</h3>
                    <ul class="space-y-1.5 text-sm">
                        <li v-for="l in e.locations" :key="l.id"><a :href="`https://www.google.com/maps?q=${l.lat},${l.lng}`" target="_blank" rel="noopener" class="hover:text-brand">{{ l.name }}</a> <span class="num text-xs text-slate-400">{{ l.radius_m }} م</span></li>
                    </ul>
                </div>

                <div v-if="e.assets?.length" class="card p-5">
                    <h3 class="mb-3 text-sm font-semibold text-navy">العهد</h3>
                    <ul class="space-y-2">
                        <li v-for="x in e.assets" :key="x.id"><Link :href="`/assets/${x.id}`" class="flex items-center gap-2 text-sm hover:text-brand"><span class="num text-xs text-slate-500">{{ x.tag }}</span> {{ x.name }}</Link></li>
                    </ul>
                </div>

                <div v-if="e.reports.length" class="card p-5">
                    <h3 class="mb-3 text-sm font-semibold text-navy">يدير</h3>
                    <ul class="space-y-2">
                        <li v-for="r in e.reports" :key="r.id"><Link :href="`/hr/employees/${r.id}`" class="flex items-center gap-2 text-sm hover:text-brand"><Avatar :name="r.name" /> {{ r.name }} <span class="text-xs text-slate-400">{{ r.job_title }}</span></Link></li>
                    </ul>
                </div>
            </div>
        </div>

        <Modal v-model="leaving" title="إنهاء الخدمة">
            <p v-if="e.assets?.length" class="mb-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">في عهدته {{ e.assets.length }} أصل؛ استلمها قبل إنهاء الخدمة.</p>
            <p class="mb-4 text-sm text-slate-600">يُسجَّل آخر يوم عمل، ويبقى دخوله إلى النظام حتى نهاية ذلك اليوم ثم يتوقف تلقائياً صباح اليوم التالي. تبقى سجلاته ومهامه. أنشئ «قائمة مغادرة» لتتبع تسليم العهد والحسابات.</p>
            <div class="grid gap-4">
                <Field label="آخر يوم عمل" id="ed" :error="leave.errors.end_date" required><input id="ed" v-model="leave.end_date" type="date" class="field-input" /></Field>
                <Field label="السبب" id="rs" :error="leave.errors.reason" required><input id="rs" v-model="leave.reason" class="field-input" placeholder="استقالة، انتهاء عقد، …" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="leaving = false">تراجع</Btn><Btn variant="danger" :loading="leave.processing" @click="terminate">تأكيد</Btn></template>
        </Modal>
        <Modal v-model="giving" title="مكافأة">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="الشهر" id="bm" :error="bonus.errors.month"><input id="bm" v-model="bonus.month" type="month" dir="ltr" class="field-input" /></Field>
                <Field label="المبلغ (USD)" id="ba" :error="bonus.errors.amount" required><input id="ba" v-model="bonus.amount" type="number" step="0.01" min="0" dir="ltr" class="field-input" /></Field>
                <Field label="السبب" id="br" class="sm:col-span-2" :error="bonus.errors.reason" required><input id="br" v-model="bonus.reason" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="giving = false">تراجع</Btn><Btn :loading="bonus.processing" @click="addBonus">إضافة</Btn></template>
        </Modal>
    </AppLayout>
</template>
