<script setup>
// «التحقق من وثيقة»: opened from the QR code on a signed PDF, or by typing the code printed under it.
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ShieldCheck, ShieldAlert, ShieldX, ShieldQuestion, History, Search, ExternalLink } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Badge from '@/components/Badge.vue';
import Btn from '@/components/Btn.vue';
import { formatDate, formatDateTime } from '@/lib/format';

const props = defineProps({ code: String, result: Object, portal: Object });
const input = ref(props.code || '');
const submit = () => input.value.trim() && router.get('/verify', { code: input.value.trim() });

const states = {
    valid: { icon: ShieldCheck, box: 'border-emerald-200 bg-emerald-50', text: 'text-emerald-800', title: 'وثيقة صحيحة', body: 'صادرة من النظام، وبياناتها أدناه مطابقة لما فيه الآن. قارنها بالورقة: الرقم والتاريخ والطرف والمبلغ.' },
    old_key: { icon: ShieldCheck, box: 'border-emerald-200 bg-emerald-50', text: 'text-emerald-800', title: 'وثيقة صادرة من النظام', body: 'وُقّعت بمفتاح سابق للنظام، وبياناتها مطابقة لما فيه الآن. قارنها بالورقة.' },
    superseded: { icon: History, box: 'border-amber-200 bg-amber-50', text: 'text-amber-900', title: 'نسخة أقدم من الوثيقة', body: 'صادرة من النظام، لكن طُبعت بعدها نسخة أحدث ببيانات مختلفة. اعتمد النسخة الأحدث.' },
    changed: { icon: ShieldAlert, box: 'border-amber-200 bg-amber-50', text: 'text-amber-900', title: 'تغيّرت بيانات الوثيقة بعد طباعتها', body: 'صادرة من النظام، لكن ما فيه الآن يختلف عن هذه النسخة. راجع الفروق أدناه قبل الاعتماد عليها.' },
    missing: { icon: ShieldAlert, box: 'border-amber-200 bg-amber-50', text: 'text-amber-900', title: 'الوثيقة الأصلية لم تعد موجودة', body: 'صدرت هذه النسخة من النظام، لكن السجل الأصلي حُذف منه.' },
    tampered: { icon: ShieldX, box: 'border-red-200 bg-red-50', text: 'text-red-800', title: 'توقيع غير صالح', body: 'سجل التوقيع لا يطابق بياناته. لا تعتمد على هذه الوثيقة وأبلغ مدير النظام.' },
};
const state = computed(() => (props.result?.found ? states[props.result.state] : null));
const money = (v) => Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <component :is="portal ? PortalLayout : AppLayout" title="التحقق من وثيقة" v-bind="portal ? { client: portal.client, nav: portal.nav, section: 'verify' } : {}">
        <PageHeader title="التحقق من وثيقة" subtitle="الفواتير والسندات والقسائم الصادرة من Insight BOS تحمل «وثيقة موقّعة رقمياً» ورمز تحقق. أدخل الرمز المطبوع عليها لترى بياناتها كما صدرت." />

        <form class="card mb-6 flex flex-wrap items-end gap-3 p-5" @submit.prevent="submit">
            <label class="min-w-64 flex-1">
                <span class="field-label">رمز التحقق</span>
                <input v-model="input" class="field-input num text-left tracking-widest" dir="ltr" placeholder="XXXX-XXXX-XXXX" autocomplete="off" maxlength="40" />
            </label>
            <Btn type="submit"><Search class="size-4" /> تحقق</Btn>
        </form>

        <div v-if="result && !result.found" class="card flex items-start gap-3 border border-slate-200 p-6">
            <ShieldQuestion class="mt-0.5 size-7 shrink-0 text-slate-400" />
            <div>
                <p class="font-bold text-slate-800">لم نجد وثيقة بهذا الرمز</p>
                <p class="mt-1 text-sm leading-relaxed text-slate-600">
                    تأكد من الرمز المطبوع تحت رمز QR. إن كان صحيحاً فالوثيقة لا تخصّ حسابك، أو أنها ليست صادرة من نظامنا.
                    للاستفسار تواصل مع قسم المالية في {{ $page.props.company?.name ?? 'Insight Media' }}.
                </p>
            </div>
        </div>

        <template v-else-if="result?.found">
            <div class="mb-6 flex items-start gap-3 rounded-2xl border p-5" :class="state.box">
                <component :is="state.icon" class="mt-0.5 size-8 shrink-0" :class="state.text" />
                <div :class="state.text">
                    <p class="text-lg font-bold">{{ state.title }}</p>
                    <p class="mt-1 text-sm leading-relaxed opacity-90">{{ state.body }}</p>
                    <p v-if="result.state === 'superseded' && result.newer" class="mt-1 text-sm">النسخة الأحدث: رقم {{ result.newer.version }}، طُبعت {{ formatDateTime(result.newer.signed_at) }}.</p>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <section class="card p-6 lg:col-span-2">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-sm text-slate-500">{{ result.kind }}</p>
                            <p class="num mt-0.5 text-xl font-bold text-navy">{{ result.number || '—' }}</p>
                        </div>
                        <Badge v-if="result.status" :tone="result.status.tone">الحالة الآن: {{ result.status.label }}</Badge>
                    </div>
                    <dl class="mt-5 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-slate-500">التاريخ</dt><dd class="num mt-0.5 font-medium">{{ result.date || '—' }}</dd></div>
                        <div><dt class="text-slate-500">الطرف</dt><dd class="mt-0.5 font-medium">{{ result.party || '—' }}</dd></div>
                        <div class="sm:col-span-2 rounded-xl bg-slate-50 p-4">
                            <dt class="text-slate-500">المبلغ</dt>
                            <dd class="num mt-0.5 text-2xl font-bold text-navy" dir="ltr" style="text-align: right">{{ money(result.amount) }} {{ result.currency }}</dd>
                        </div>
                        <div v-for="f in result.fields" :key="f[0]" :class="f[1].includes('\n') ? 'sm:col-span-2' : ''">
                            <dt class="text-slate-500">{{ f[0] }}</dt>
                            <dd class="mt-0.5 whitespace-pre-line font-medium text-slate-800">{{ f[1] || '—' }}</dd>
                        </div>
                    </dl>

                    <div v-if="result.changes?.length" class="mt-6">
                        <p class="mb-2 text-sm font-semibold text-amber-900">الفروق بين هذه النسخة وما في النظام الآن</p>
                        <table class="tbl">
                            <thead><tr><th>البند</th><th>في هذه النسخة</th><th>في النظام الآن</th></tr></thead>
                            <tbody>
                                <tr v-for="c in result.changes" :key="c.label">
                                    <td class="font-medium">{{ c.label }}</td>
                                    <td class="whitespace-pre-line">{{ c.signed }}</td>
                                    <td class="whitespace-pre-line text-amber-900">{{ c.now }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <aside class="card h-fit p-6 text-sm">
                    <p class="font-semibold text-navy">التوقيع الرقمي</p>
                    <dl class="mt-3 space-y-2.5">
                        <div><dt class="text-slate-500">رمز التحقق</dt><dd class="num mt-0.5 font-bold tracking-wider text-brand" dir="ltr" style="text-align: right">{{ result.code }}</dd></div>
                        <div><dt class="text-slate-500">البصمة</dt><dd class="num mt-0.5" dir="ltr" style="text-align: right">{{ result.fingerprint }}</dd></div>
                        <div><dt class="text-slate-500">وُقّعت في</dt><dd class="num mt-0.5">{{ formatDateTime(result.signed_at) }}<span v-if="result.signed_by"> — {{ result.signed_by }}</span></dd></div>
                        <div v-if="result.version > 1"><dt class="text-slate-500">النسخة</dt><dd class="num mt-0.5">{{ result.version }}</dd></div>
                        <div v-if="result.verify_count"><dt class="text-slate-500">مرات التحقق</dt><dd class="num mt-0.5">{{ result.verify_count }}</dd></div>
                    </dl>
                    <Link v-if="result.link" :href="result.link" class="mt-5 inline-flex items-center gap-1.5 text-brand hover:underline"><ExternalLink class="size-4" /> فتح الوثيقة في النظام</Link>
                </aside>
            </div>
        </template>
    </component>
</template>
