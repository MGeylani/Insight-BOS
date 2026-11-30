<script setup>
// «إرسال بالبريد» for an issued invoice, quote, contract, or a client statement: recipient (from the client's contacts), CC, subject, message.
// The PDF is attached on the server; the mail goes through the outbox. Earlier sends are listed under the form.
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Mail, X } from '@lucide/vue';
import Modal from '@/components/Modal.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Badge from '@/components/Badge.vue';
import { formatDateTime } from '@/lib/format';

const props = defineProps({ mail: Object, url: String, label: { type: String, default: 'إرسال بالبريد' } });
const open = ref(false);
const form = useForm({ to: props.mail.to, cc: [], subject: props.mail.subject, message: props.mail.message });
const ccInput = ref('');
const addCc = (email) => {
    const v = (email ?? ccInput.value).trim().toLowerCase();
    if (v && v !== form.to && !form.cc.includes(v) && form.cc.length < 5) form.cc.push(v);
    ccInput.value = '';
};
const others = () => props.mail.recipients.filter((r) => r.email !== form.to && !form.cc.includes(r.email));
const send = () => form.post(props.url, { preserveScroll: true, onSuccess: () => { open.value = false; form.cc = []; } });
const tone = { sent: ['green', 'أُرسلت'], pending: ['amber', 'بالانتظار'], failed: ['red', 'فشلت'] };
</script>

<template>
    <Btn variant="secondary" @click="open = true"><Mail class="size-4" /> {{ label }}</Btn>
    <Modal v-model="open" :title="label" wide>
        <div class="space-y-4">
            <p v-if="mail.opted_out" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">هذا العميل لا يستخدم البريد (أُوقف البريد التلقائي له). الإرسال اليدوي ممكن، لكن تأكد أنه سيقرأ الرسالة.</p>
            <Field label="إلى" id="m-to" :error="form.errors.to" required>
                <input id="m-to" v-model="form.to" type="email" list="m-recipients" dir="ltr" class="field-input text-start" />
                <datalist id="m-recipients"><option v-for="r in mail.recipients" :key="r.email" :value="r.email">{{ r.name }}</option></datalist>
                <p v-if="!mail.recipients.length" class="mt-1 text-xs text-amber-600">لا بريد لجهات اتصال هذا العميل. أضفه في صفحة العميل أو اكتبه هنا.</p>
            </Field>
            <Field label="نسخة إلى (CC)" id="m-cc" :error="form.errors.cc || form.errors['cc.0']">
                <div class="flex flex-wrap gap-1.5">
                    <span v-for="(c, i) in form.cc" :key="c" class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs" dir="ltr">{{ c }}
                        <button type="button" class="text-slate-400 hover:text-red-600" @click="form.cc.splice(i, 1)"><X class="size-3" /></button></span>
                    <input id="m-cc" v-model="ccInput" type="email" dir="ltr" class="field-input min-w-48 flex-1 py-1.5 text-start text-sm" placeholder="بريد ثم Enter" @keydown.enter.prevent="addCc()" @blur="addCc()" />
                </div>
                <div v-if="others().length" class="mt-1.5 flex flex-wrap gap-1 text-xs">
                    <button v-for="r in others()" :key="r.email" type="button" class="rounded-lg border border-slate-200 px-2 py-0.5 hover:bg-slate-50" @click="addCc(r.email)">+ {{ r.name }}</button>
                </div>
            </Field>
            <Field label="الموضوع" id="m-subject" :error="form.errors.subject" required><input id="m-subject" v-model="form.subject" class="field-input" /></Field>
            <Field label="الرسالة" id="m-msg" :error="form.errors.message" required hint="تُرسل بقالب الشركة مع توقيعك، والمستند PDF مرفق.">
                <textarea id="m-msg" v-model="form.message" rows="6" class="field-input" />
            </Field>
            <p class="text-xs text-slate-500">من <span dir="ltr">{{ mail.from }}</span>؛ الرد يصل إلى <span dir="ltr">{{ mail.reply_to }}</span>.</p>
            <div v-if="mail.sent.length" class="rounded-xl bg-slate-50 p-3">
                <p class="mb-1.5 text-xs font-semibold text-slate-600">أُرسل سابقاً</p>
                <ul class="space-y-1 text-xs">
                    <li v-for="s in mail.sent" :key="s.id" class="flex flex-wrap items-center gap-2">
                        <span class="num text-slate-500">{{ formatDateTime(s.sent_at ?? s.created_at) }}</span>
                        <span dir="ltr">{{ s.to_email }}</span><span v-if="s.cc.length" class="text-slate-400" dir="ltr">+{{ s.cc.length }} cc</span>
                        <Badge :tone="tone[s.status][0]">{{ tone[s.status][1] }}</Badge>
                    </li>
                </ul>
            </div>
        </div>
        <template #footer>
            <Btn variant="secondary" @click="open = false">إلغاء</Btn>
            <Btn :loading="form.processing" :disabled="!form.to || !form.subject" @click="send"><Mail class="size-4" /> إرسال</Btn>
        </template>
    </Modal>
</template>
