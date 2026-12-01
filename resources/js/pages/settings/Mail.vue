<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Send, CircleCheck, TriangleAlert, Inbox, MailPen } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';

const props = defineProps({ smtp: Object, reminders: Object, reminderRules: Object, automation: Object, groups: Object, optedOut: Array, env: Object, outbox: Object, me: String, weekly: Object, staff: Array });
const form = useForm({
    enabled: props.smtp.enabled, host: props.smtp.host, port: props.smtp.port, encryption: props.smtp.encryption,
    username: props.smtp.username, password: '', from_address: props.smtp.from_address, from_name: props.smtp.from_name,
});
const save = () => form.put('/settings/mail', { preserveScroll: true, onSuccess: () => (form.password = '') });
// Plesk: SSL on 465, or STARTTLS on 587.
const setEnc = (e) => { form.encryption = e; form.port = e === 'ssl' ? 465 : 587; };
const aForm = useForm({ ...props.reminders, enabled: props.automation.enabled, digest: props.automation.digest, groups: { ...props.automation.groups }, weekly_enabled: props.weekly.enabled, weekly_recipients: [...props.weekly.recipients] });
const audiences = { all: 'الجميع', managers: 'المدراء فقط', off: 'متوقف' };
const setAll = (v) => Object.keys(aForm.groups).forEach((k) => { if (!props.groups[k].locked) aForm.groups[k] = v; });
const saveAuto = () => aForm.put('/settings/mail/automation', { preserveScroll: true });
const fmt = (iso) => (iso ? iso.slice(0, 10) : '');
const testTo = ref(props.me);
const testing = ref(false);
const test = () => router.post('/settings/mail/test', { to: testTo.value }, { preserveScroll: true, onStart: () => (testing.value = true), onFinish: () => (testing.value = false) });
</script>

<template>
    <AppLayout title="البريد الصادر">
        <PageHeader title="البريد الصادر" subtitle="الإرسال عبر بريد Plesk (SMTP). كل رسالة تمر بصندوق صادر يفرغه الـ Scheduler كل دقيقة.">
            <template #actions><Btn variant="secondary" href="/settings/mail-texts"><MailPen class="size-4" /> نصوص الرسائل</Btn></template>
        </PageHeader>

        <div class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border p-4 text-sm" :class="env.live ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50'">
            <component :is="env.live ? CircleCheck : TriangleAlert" class="size-5" :class="env.live ? 'text-emerald-600' : 'text-amber-500'" />
            <p class="me-auto">
                <template v-if="env.live">البريد الصادر يعمل{{ smtp.enabled ? ` عبر ${smtp.host}` : ` (MAIL_MAILER=${env.mailer})` }}.</template>
                <template v-else>البريد غير مفعّل: الرسائل تُسجَّل في ملف السجل ولا تخرج (MAIL_MAILER={{ env.mailer }}). أدخل إعداد SMTP وفعّله.</template>
            </p>
            <Link href="/settings/system" class="inline-flex items-center gap-1 text-brand hover:underline"><Inbox class="size-4" /> الصادر: <span class="num">{{ outbox.pending }}</span> بالانتظار · <span class="num">{{ outbox.failed }}</span> فشل</Link>
        </div>

        <form class="card grid gap-5 p-6 md:grid-cols-4" @submit.prevent="save">
            <div class="md:col-span-4"><Toggle v-model="form.enabled" label="الإرسال عبر SMTP بالإعداد أدناه" /></div>
            <Field label="الخادم (Host)" id="host" :error="form.errors.host" hint="من Plesk ← البريد: عادة mail.insightpromedia.com" class="md:col-span-2">
                <input id="host" v-model="form.host" dir="ltr" class="field-input text-start" placeholder="mail.insightpromedia.com" />
            </Field>
            <Field label="التشفير" id="enc" :error="form.errors.encryption">
                <div class="flex gap-2">
                    <button v-for="e in ['ssl', 'tls']" :key="e" type="button" class="flex-1 rounded-xl border px-3 py-2 text-sm" :class="form.encryption === e ? 'border-brand bg-brand/5 text-brand' : 'border-slate-200'" @click="setEnc(e)">{{ e === 'ssl' ? 'SSL (465)' : 'STARTTLS (587)' }}</button>
                </div>
            </Field>
            <Field label="المنفذ (Port)" id="port" :error="form.errors.port">
                <input id="port" v-model="form.port" type="number" min="1" max="65535" dir="ltr" class="field-input text-start" />
            </Field>
            <Field label="اسم المستخدم" id="user" :error="form.errors.username" hint="عنوان صندوق البريد كاملاً" class="md:col-span-2">
                <input id="user" v-model="form.username" dir="ltr" autocomplete="off" class="field-input text-start" placeholder="no-reply@insightpromedia.com" />
            </Field>
            <Field label="كلمة المرور" id="pass" :error="form.errors.password" :hint="smtp.has_password ? 'محفوظة (مشفّرة). اتركها فارغة للإبقاء عليها.' : 'كلمة مرور صندوق البريد في Plesk'" class="md:col-span-2">
                <input id="pass" v-model="form.password" type="password" dir="ltr" autocomplete="new-password" class="field-input text-start" :placeholder="smtp.has_password ? '••••••••' : ''" />
            </Field>
            <Field label="عنوان المرسِل" id="from" :error="form.errors.from_address" required class="md:col-span-2">
                <input id="from" v-model="form.from_address" type="email" dir="ltr" class="field-input text-start" />
            </Field>
            <Field label="اسم المرسِل" id="fname" :error="form.errors.from_name" required class="md:col-span-2">
                <input id="fname" v-model="form.from_name" class="field-input" />
            </Field>
            <div class="md:col-span-4"><Btn type="submit" :loading="form.processing">حفظ</Btn></div>
        </form>

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">رسالة تجربة</h2>
        <div class="card flex flex-wrap items-end gap-3 p-6">
            <Field label="أرسل إلى" id="test" class="min-w-64 flex-1"><input id="test" v-model="testTo" type="email" dir="ltr" class="field-input text-start" /></Field>
            <Btn :loading="testing" :disabled="!testTo" @click="test"><Send class="size-4" /> إرسال الآن</Btn>
            <p class="w-full text-xs text-slate-500">تُرسل مباشرة (لا عبر الصندوق الصادر) بالإعداد المحفوظ، فيظهر خطأ الاتصال هنا إن وُجد. احفظ الإعداد قبل التجربة.</p>
        </div>

        <h2 class="mb-1 mt-8 text-lg font-semibold text-navy">الرسائل التلقائية</h2>
        <p class="mb-3 text-sm text-slate-500">ما يرسله النظام وحده. لا يتأثر بها ما يرسله الفريق يدوياً (فاتورة، عرض، عقد، كشف حساب) ولا روابط كلمات المرور.</p>
        <form class="card divide-y divide-slate-100" @submit.prevent="saveAuto">
            <div class="p-6">
                <Toggle v-model="aForm.enabled" label="تشغيل البريد التلقائي" />
                <p class="ms-12 text-xs text-slate-500">عند الإيقاف لا تُرسل إشعارات ولا ملخصات ولا تذكيرات عملاء بالبريد؛ كل شيء يبقى داخل النظام.</p>
            </div>

            <div class="p-6" :class="{ 'pointer-events-none opacity-50': !aForm.enabled }">
                <div class="mb-3 flex flex-wrap items-end gap-2">
                    <div class="me-auto">
                        <h3 class="font-semibold text-slate-800">إشعارات الفريق بالبريد</h3>
                        <p class="text-xs text-slate-500">من يمكنه أن يستقبل كل مجموعة بالبريد. «المدراء» = المدير العام ومن له موظفون (مدير مباشر، رئيس قسم، قائد فريق). كل شخص يختار بعدها من «حسابي» ضمن ما تسمح به.</p>
                    </div>
                    <div class="flex gap-1 text-xs">
                        <span class="self-center text-slate-500">للكل:</span>
                        <button v-for="(l, v) in audiences" :key="v" type="button" class="rounded-lg border border-slate-200 px-2 py-1 hover:bg-slate-50" @click="setAll(v)">{{ l }}</button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>المجموعة</th><th v-for="(l, v) in audiences" :key="v" class="text-center">{{ l }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(g, key) in groups" :key="key">
                                <td><p class="font-medium text-slate-800">{{ g.label }}</p><p class="text-xs text-slate-500">{{ g.hint }}</p></td>
                                <td v-if="g.locked" colspan="3" class="text-center text-xs text-slate-500">داخل النظام فقط</td>
                                <template v-else>
                                    <td v-for="(l, v) in audiences" :key="v" class="text-center"><input v-model="aForm.groups[key]" type="radio" :name="`a-${key}`" :value="v" class="size-4 accent-brand" /></td>
                                </template>
                            </tr>
                            <tr class="bg-slate-50/60">
                                <td><p class="font-medium text-slate-800">الملخص اليومي (<span class="num">08:45</span>)</p><p class="text-xs text-slate-500">رسالة صباحية بغير المقروء. متوقف افتراضياً لكل شخص؛ من يُسمح له يفعّله من «حسابي».</p></td>
                                <td v-for="(l, v) in audiences" :key="v" class="text-center"><input v-model="aForm.digest" type="radio" name="a-digest" :value="v" class="size-4 accent-brand" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="space-y-4 p-6" :class="{ 'pointer-events-none opacity-50': !aForm.enabled }">
                <h3 class="font-semibold text-slate-800">تذكير العملاء</h3>
                <div>
                    <Toggle v-model="aForm.deliverables" label="التسليمات بانتظار اعتماد العميل" />
                    <p class="ms-12 text-xs text-slate-500">لحسابات بوابة العميل: أول تذكير بعد <span class="num">{{ reminderRules.deliverables_after_days }}</span> يوم من الإرسال، ثم كل <span class="num">{{ reminderRules.deliverables_every_days }}</span> أيام ما دام هناك تسليم بانتظاره. رسالة واحدة بكل ما ينتظر.</p>
                </div>
                <div>
                    <Toggle v-model="aForm.invoices" label="الفواتير المتأخرة" />
                    <p class="ms-12 text-xs text-slate-500">إلى جهة اتصال الفاتورة (أو بريد العميل) مع الفاتورة PDF، بعد <span class="num">{{ reminderRules.invoice_days.join('، ') }}</span> يوماً من الاستحقاق. الردّ يصل لمسؤول الفاتورة.</p>
                </div>
                <div>
                    <Toggle v-model="aForm.monthly_report" label="التقرير الشهري للعميل" />
                    <p class="ms-12 text-xs text-slate-500">في أول كل شهر: تقرير الشهر الماضي PDF بهوية الشركة لحسابات بوابة العميل (أو أول جهة اتصال)، لكل عميل كان له مشروع جارٍ. التقرير متاح دائماً في البوابة («التقارير الشهرية») وفي صفحة العميل.</p>
                </div>
                <div class="rounded-xl bg-slate-50 p-3 text-sm">
                    <p class="font-medium text-slate-700">عملاء أوقفوا البريد التلقائي <span class="num text-slate-400">({{ optedOut.length }})</span></p>
                    <p class="text-xs text-slate-500">من صفحة العميل («لا يستخدم البريد»)، أو العميل نفسه من رابط الإيقاف في التذكير.</p>
                    <ul v-if="optedOut.length" class="mt-2 flex flex-wrap gap-1.5">
                        <li v-for="c in optedOut" :key="c.id"><Link :href="`/crm/clients/${c.id}`" class="inline-block rounded-full bg-white px-2.5 py-0.5 text-xs ring-1 ring-slate-200 hover:text-brand">{{ c.name }}
                            <span class="text-slate-400">· {{ c.mail_opt_out_source === 'link' ? 'العميل' : 'الفريق' }} <span class="num">{{ fmt(c.at) }}</span></span></Link></li>
                    </ul>
                </div>
            </div>
            <div class="space-y-3 p-6" :class="{ 'pointer-events-none opacity-50': !aForm.enabled }">
                <h3 class="font-semibold text-slate-800">التقارير المجدولة</h3>
                <div>
                    <Toggle v-model="aForm.weekly_enabled" label="التقرير الأسبوعي للإدارة" />
                    <p class="ms-12 text-xs text-slate-500">أول يوم عمل في الأسبوع (<span class="num">08:15</span>): أرقام الأسبوع الماضي، سطر لكل تقرير يملك المستلم صلاحيته (صحة المشاريع، المهام، الاستغلال، المبيعات، الحضور، المالية)، وكل سطر يفتح تقريره.</p>
                </div>
                <div v-if="aForm.weekly_enabled" class="ms-12">
                    <p class="mb-2 text-sm text-slate-700">يصل إلى: <span v-if="!aForm.weekly_recipients.length" class="text-xs text-slate-500">(لم تختر أحداً: يصل لمدراء النظام{{ weekly.default_names?.length ? ` — ${weekly.default_names.join('، ')}` : '' }})</span></p>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="u in staff" :key="u.id" class="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-sm ring-1" :class="aForm.weekly_recipients.includes(u.id) ? 'bg-brand/10 text-brand ring-brand/30' : 'bg-white text-slate-600 ring-slate-200'">
                            <input v-model="aForm.weekly_recipients" type="checkbox" :value="u.id" class="size-3.5 accent-brand" /> {{ u.name }}
                        </label>
                    </div>
                    <p v-if="!staff.length" class="text-xs text-slate-500">لا أحد يملك صلاحية «التقارير ← عرض» بعد.</p>
                </div>
            </div>
            <div class="p-6"><Btn type="submit" :loading="aForm.processing">حفظ</Btn></div>
        </form>
    </AppLayout>
</template>
