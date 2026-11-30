<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Send, CircleCheck, TriangleAlert, Inbox } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';

const props = defineProps({ smtp: Object, reminders: Object, reminderRules: Object, env: Object, outbox: Object, me: String });
const form = useForm({
    enabled: props.smtp.enabled, host: props.smtp.host, port: props.smtp.port, encryption: props.smtp.encryption,
    username: props.smtp.username, password: '', from_address: props.smtp.from_address, from_name: props.smtp.from_name,
});
const save = () => form.put('/settings/mail', { preserveScroll: true, onSuccess: () => (form.password = '') });
// Plesk: SSL on 465, or STARTTLS on 587.
const setEnc = (e) => { form.encryption = e; form.port = e === 'ssl' ? 465 : 587; };
const rForm = useForm({ ...props.reminders });
const testTo = ref(props.me);
const testing = ref(false);
const test = () => router.post('/settings/mail/test', { to: testTo.value }, { preserveScroll: true, onStart: () => (testing.value = true), onFinish: () => (testing.value = false) });
</script>

<template>
    <AppLayout title="البريد الصادر">
        <PageHeader title="البريد الصادر" subtitle="الإرسال عبر بريد Plesk (SMTP). كل رسالة تمر بصندوق صادر يفرغه الـ Scheduler كل دقيقة." />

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

        <h2 class="mb-3 mt-8 text-lg font-semibold text-navy">تذكير العملاء بالبريد</h2>
        <form class="card space-y-4 p-6" @submit.prevent="rForm.put('/settings/mail/reminders', { preserveScroll: true })">
            <div>
                <Toggle v-model="rForm.deliverables" label="التسليمات بانتظار اعتماد العميل" />
                <p class="ms-12 text-xs text-slate-500">لحسابات بوابة العميل: أول تذكير بعد <span class="num">{{ reminderRules.deliverables_after_days }}</span> يوم من الإرسال، ثم كل <span class="num">{{ reminderRules.deliverables_every_days }}</span> أيام ما دام هناك تسليم بانتظاره. رسالة واحدة بكل ما ينتظر.</p>
            </div>
            <div>
                <Toggle v-model="rForm.invoices" label="الفواتير المتأخرة" />
                <p class="ms-12 text-xs text-slate-500">إلى جهة اتصال الفاتورة (أو بريد العميل) مع الفاتورة PDF، بعد <span class="num">{{ reminderRules.invoice_days.join('، ') }}</span> يوماً من الاستحقاق. الردّ يصل لمسؤول الفاتورة.</p>
            </div>
            <Btn type="submit" :loading="rForm.processing">حفظ</Btn>
        </form>
    </AppLayout>
</template>
