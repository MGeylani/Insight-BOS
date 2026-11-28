<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Pencil, Printer, Download, Copy, UserPlus, Undo2, Wrench, Archive, RotateCcw, ShieldCheck, ShieldAlert, CalendarRange } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import AttachmentsPanel from '@/components/AttachmentsPanel.vue';
import QrCode from '@/components/assets/QrCode.vue';
import { usd } from '@/lib/crm';
import { money, assetTone, conditionTone } from '@/lib/hr';

const props = defineProps({ asset: Object, bookings: Array, maintenance: Array, files: Object, people: Array, vocab: Object, can: Object });
const a = props.asset;
const keep = { preserveScroll: true, preserveState: true };
const qr = ref(null);
const dt = (v) => (v ? new Date(v).toLocaleString('ar', { dateStyle: 'medium', timeStyle: 'short' }) : '');

const printLabel = () => window.open(`/assets/labels?ids[]=${a.id}`, '_blank');
const download = () => { const l = document.createElement('a'); l.href = qr.value.src; l.download = `${a.tag}.png`; l.click(); };
const copied = ref(false);
const copy = async () => { await navigator.clipboard.writeText(a.tag); copied.value = true; setTimeout(() => (copied.value = false), 1500); };

const giving = ref(false);
const give = useForm({ user_id: '', condition: a.condition, note: '' });
const assign = () => give.post(`/assets/${a.id}/assign`, { ...keep, onSuccess: () => (giving.value = false) });
const taking = ref(false);
const take = useForm({ condition: a.condition, note: '', maintenance: false });
const receive = () => take.post(`/assets/${a.id}/receive`, { ...keep, onSuccess: () => (taking.value = false) });
const maintenance = (on) => router.post(`/assets/${a.id}/maintenance`, { on }, keep);
const disposing = ref(false);
const disp = useForm({ date: new Date().toISOString().slice(0, 10), method: 'sold', value: '', note: '' });
const dispose = () => disp.post(`/assets/${a.id}/dispose`, { ...keep, onSuccess: () => (disposing.value = false) });
const undispose = () => confirm('إعادة الأصل إلى السجل؟') && router.post(`/assets/${a.id}/undispose`, {}, keep);
</script>

<template>
    <AppLayout :title="a.tag">
        <PageHeader :title="a.name" :subtitle="[a.tag, a.category, a.brand, a.model].filter(Boolean).join(' · ')">
            <template #actions>
                <template v-if="can.assign">
                    <Btn v-if="a.status === 'assigned'" variant="secondary" @click="taking = true"><Undo2 class="size-4" /> استلام</Btn>
                    <Btn v-if="['available', 'assigned'].includes(a.status)" @click="giving = true"><UserPlus class="size-4" /> {{ a.status === 'assigned' ? 'نقل العهدة' : 'تسليم عهدة' }}</Btn>
                </template>
                <Btn v-if="can.edit && a.status === 'available'" variant="secondary" @click="maintenance(true)"><Wrench class="size-4" /> صيانة</Btn>
                <Btn v-if="can.edit && a.status === 'maintenance'" variant="secondary" @click="maintenance(false)"><Wrench class="size-4" /> عاد من الصيانة</Btn>
                <Btn v-if="can.edit" variant="secondary" :href="`/assets/${a.id}/edit`"><Pencil class="size-4" /> تعديل</Btn>
                <Btn v-if="can.dispose && a.status !== 'disposed'" variant="ghost" @click="disposing = true"><Archive class="size-4" /> استبعاد</Btn>
                <Btn v-if="can.dispose && a.status === 'disposed'" variant="ghost" @click="undispose"><RotateCcw class="size-4" /> إلغاء الاستبعاد</Btn>
            </template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <div class="card p-6">
                    <div class="mb-5 flex flex-wrap gap-2">
                        <Badge :tone="assetTone[a.status]">{{ vocab.statuses[a.status] }}</Badge>
                        <Badge :tone="conditionTone[a.condition]">{{ vocab.conditions[a.condition] }}</Badge>
                        <Badge v-if="a.warranty === 'active'" tone="green"><ShieldCheck class="size-3" /> ضمان ساري</Badge>
                        <Badge v-if="a.warranty === 'soon'" tone="amber"><ShieldAlert class="size-3" /> الضمان ينتهي قريباً</Badge>
                        <Badge v-if="a.warranty === 'expired'" tone="slate">انتهى الضمان</Badge>
                    </div>
                    <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div><dt class="text-xs text-slate-500">في عهدة</dt><dd class="mt-0.5 font-medium">{{ a.holder || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">مكان الحفظ</dt><dd class="mt-0.5 font-medium">{{ a.location || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">الرقم التسلسلي</dt><dd class="mt-0.5 font-medium" dir="ltr">{{ a.serial || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">تاريخ الشراء</dt><dd class="num mt-0.5 font-medium">{{ a.purchase_date || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">المورد</dt><dd class="mt-0.5 font-medium">{{ a.vendor || '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">الضمان</dt><dd class="mt-0.5 font-medium">{{ a.warranty_provider || '' }} <span class="num">{{ a.warranty_expires_at || '—' }}</span></dd></div>
                        <div v-if="a.status === 'disposed'" class="sm:col-span-3"><dt class="text-xs text-slate-500">الاستبعاد</dt><dd class="mt-0.5 font-medium">{{ vocab.disposal[a.disposal_method] }} · <span class="num">{{ a.disposed_at }}</span><template v-if="a.disposal_value !== null"> · {{ money(a.disposal_value, a.currency) }}</template><span v-if="a.disposal_note" class="text-slate-500"> — {{ a.disposal_note }}</span></dd></div>
                    </dl>
                    <p v-if="a.notes" class="mt-4 whitespace-pre-line rounded-xl bg-slate-50 p-3 text-sm text-slate-600">{{ a.notes }}</p>
                </div>

                <div class="card overflow-hidden">
                    <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-navy">سجل العهدة</h2>
                    <ul v-if="a.history.length" class="divide-y divide-slate-100">
                        <li v-for="h in a.history" :key="h.id" class="px-5 py-3 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{ h.user }}</span>
                                <Badge v-if="!h.returned_at" tone="navy">حالياً</Badge>
                                <span class="ms-auto text-xs text-slate-500">{{ dt(h.assigned_at) }} → {{ h.returned_at ? dt(h.returned_at) : '…' }}</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                سُلّم {{ vocab.conditions[h.condition_out] }}<template v-if="h.assigned_by"> بواسطة {{ h.assigned_by }}</template><template v-if="h.note_out"> — {{ h.note_out }}</template>
                                <template v-if="h.returned_at"> · استُلم {{ vocab.conditions[h.condition_in] }}<template v-if="h.received_by"> بواسطة {{ h.received_by }}</template><template v-if="h.note_in"> — {{ h.note_in }}</template></template>
                            </p>
                        </li>
                    </ul>
                    <p v-else class="px-5 py-4 text-sm text-slate-500">لم يُسلَّم لأحد بعد.</p>
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    <div class="card overflow-hidden">
                        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                            <h2 class="font-semibold text-navy">الحجوزات القادمة</h2>
                            <Btn v-if="files && a.status !== 'disposed'" size="sm" variant="secondary" :href="`/assets/bookings?asset=${a.id}`"><CalendarRange class="size-3.5" /> حجز</Btn>
                        </div>
                        <ul v-if="bookings.length" class="divide-y divide-slate-100">
                            <li v-for="b in bookings" :key="b.id" class="px-5 py-2.5 text-sm"><p class="num">{{ b.start.replace('T', ' ') }} → {{ b.end.replace('T', ' ') }}</p><p class="text-xs text-slate-500">{{ b.user }}<template v-if="b.project"> · {{ b.project }}</template><template v-if="b.purpose"> · {{ b.purpose }}</template></p></li>
                        </ul>
                        <p v-else class="px-5 py-4 text-sm text-slate-500">لا حجوزات قادمة.</p>
                    </div>
                    <div class="card overflow-hidden">
                        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                            <h2 class="font-semibold text-navy">الصيانة</h2>
                            <Btn v-if="can.edit && a.status !== 'disposed'" size="sm" variant="secondary" :href="`/assets/maintenance?asset=${a.id}`"><Wrench class="size-3.5" /> جدولة</Btn>
                        </div>
                        <ul v-if="maintenance.length" class="divide-y divide-slate-100">
                            <li v-for="m in maintenance" :key="m.id" class="flex items-center gap-2 px-5 py-2.5 text-sm">
                                <span class="flex-1">{{ m.title }}<span v-if="m.vendor" class="text-xs text-slate-500"> · {{ m.vendor }}</span></span>
                                <span class="num text-xs" :class="m.overdue ? 'text-red-600' : 'text-slate-500'">{{ m.done_on || m.scheduled_on }}</span>
                                <Badge :tone="m.status === 'done' ? 'green' : m.status === 'cancelled' ? 'slate' : 'amber'">{{ m.status === 'done' ? 'تمّت' : m.status === 'cancelled' ? 'ملغاة' : 'مجدولة' }}</Badge>
                            </li>
                        </ul>
                        <p v-else class="px-5 py-4 text-sm text-slate-500">لا صيانة مسجلة.</p>
                    </div>
                </div>

                <AttachmentsPanel v-if="files" :files="files" title="الفاتورة والصور والضمان" />
            </div>

            <div class="space-y-6">
                <div class="card flex flex-col items-center gap-3 p-5 text-center">
                    <QrCode ref="qr" :tag="a.tag" :size="168" />
                    <p class="num text-lg font-bold text-navy">{{ a.tag }}</p>
                    <div class="flex flex-wrap justify-center gap-2">
                        <Btn size="sm" variant="secondary" @click="download"><Download class="size-3.5" /> تنزيل</Btn>
                        <Btn size="sm" variant="secondary" @click="printLabel"><Printer class="size-3.5" /> طباعة</Btn>
                        <Btn size="sm" variant="secondary" @click="copy"><Copy class="size-3.5" /> {{ copied ? 'نُسخ' : 'نسخ الرمز' }}</Btn>
                    </div>
                    <p class="text-xs text-slate-500">امسحه بكاميرا أي جوال لفتح هذه الصفحة.</p>
                </div>
                <div class="card p-5">
                    <h3 class="mb-3 text-sm font-semibold text-navy">القيمة</h3>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">التكلفة</dt><dd class="num font-medium">{{ money(a.cost, a.currency) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">القيمة الدفترية</dt><dd class="num font-semibold text-brand">{{ money(a.book, a.currency) }}</dd></div>
                        <div v-if="a.currency !== 'USD'" class="flex justify-between"><dt class="text-slate-500">بالدولار</dt><dd class="num">{{ usd(a.book_usd) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">العمر الإنتاجي</dt><dd class="num">{{ a.life_months ? `${a.life_months} شهراً` : 'بلا إهلاك' }}</dd></div>
                        <div v-if="a.monthly" class="flex justify-between"><dt class="text-slate-500">الإهلاك الشهري</dt><dd class="num">{{ money(a.monthly, a.currency) }}</dd></div>
                    </dl>
                    <div v-if="a.life_months && a.cost" class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full bg-brand" :style="{ width: Math.max(0, Math.min(100, (a.book / a.cost) * 100)) + '%' }" /></div>
                </div>
            </div>
        </div>

        <Modal v-model="giving" :title="a.status === 'assigned' ? 'نقل العهدة' : 'تسليم عهدة'">
            <div class="grid gap-4">
                <Field label="إلى" id="gu" :error="give.errors.user_id" required>
                    <select id="gu" v-model="give.user_id" class="field-input"><option value="">—</option><option v-for="p in people.filter((p) => p.id !== a.holder_id)" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                </Field>
                <Field label="الحالة عند التسليم" id="gc"><select id="gc" v-model="give.condition" class="field-input"><option v-for="(l, k) in vocab.conditions" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field label="ملاحظة" id="gn" hint="الملحقات المسلّمة، الغرض (تصوير مشروع…)"><textarea id="gn" v-model="give.note" rows="2" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="giving = false">تراجع</Btn><Btn :loading="give.processing" @click="assign">تسليم</Btn></template>
        </Modal>

        <Modal v-model="taking" title="استلام العهدة">
            <div class="grid gap-4">
                <Field label="الحالة عند الاستلام" id="tc"><select id="tc" v-model="take.condition" class="field-input"><option v-for="(l, k) in vocab.conditions" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field label="ملاحظة" id="tn"><textarea id="tn" v-model="take.note" rows="2" class="field-input" /></Field>
                <Toggle v-model="take.maintenance" label="إرساله للصيانة مباشرة" />
            </div>
            <template #footer><Btn variant="secondary" @click="taking = false">تراجع</Btn><Btn :loading="take.processing" @click="receive">استلام</Btn></template>
        </Modal>

        <Modal v-model="disposing" title="استبعاد الأصل">
            <p class="mb-4 text-sm text-slate-600">يبقى الأصل في السجل بحالة «مُستبعد» وتتوقف قيمته الدفترية عند تاريخ الاستبعاد.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <Field label="التاريخ" id="dd" :error="disp.errors.date"><input id="dd" v-model="disp.date" type="date" class="field-input" /></Field>
                <Field label="الطريقة" id="dm"><select id="dm" v-model="disp.method" class="field-input"><option v-for="(l, k) in vocab.disposal" :key="k" :value="k">{{ l }}</option></select></Field>
                <Field v-if="disp.method === 'sold'" :label="`مبلغ البيع (${a.currency})`" id="dv"><input id="dv" v-model="disp.value" type="number" step="0.01" min="0" class="field-input" /></Field>
                <Field label="ملاحظة" id="dn" class="sm:col-span-2"><input id="dn" v-model="disp.note" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="disposing = false">تراجع</Btn><Btn variant="danger" :loading="disp.processing" @click="dispose">استبعاد</Btn></template>
        </Modal>
    </AppLayout>
</template>
