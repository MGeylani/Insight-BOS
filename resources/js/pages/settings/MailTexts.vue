<script setup>
// «نصوص الرسائل»: subject, title and body of each email. Variables {…} are filled at send time; the branded template stays fixed.
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { RotateCcw, TriangleAlert, Braces, Eye } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Badge from '@/components/Badge.vue';
import { json } from '@/lib/http';

const props = defineProps({ groups: Object, messages: Array });

const initial = new URLSearchParams(window.location.search).get('m');
const selected = ref(props.messages.some((m) => m.key === initial) ? initial : props.messages[0]?.key);
const current = computed(() => props.messages.find((m) => m.key === selected.value));
const byGroup = computed(() => Object.entries(props.groups).map(([g, label]) => ({ g, label, items: props.messages.filter((m) => m.group === g) })));

const form = useForm({ subject: '', title: '', body: '' });
const load = () => {
    const t = current.value.texts;
    form.defaults({ subject: t.subject, title: t.title ?? '', body: t.body });
    form.reset();
    form.clearErrors();
};
watch(() => [selected.value, props.messages], load, { immediate: true });

const pick = (key) => {
    if (key === selected.value) return;
    if (form.isDirty && !confirm('لم تحفظ تعديلات هذه الرسالة. تركها؟')) return;
    selected.value = key;
    window.history.replaceState(window.history.state, '', `/settings/mail-texts?m=${encodeURIComponent(key)}`);
};

const save = () => form.put(`/settings/mail-texts/${current.value.key}`, { preserveScroll: true });
const restore = () => {
    if (!confirm(`استعادة النص الافتراضي لـ «${current.value.label}»؟ يُحذف النص المعدَّل.`)) return;
    router.delete(`/settings/mail-texts/${current.value.key}`, { preserveScroll: true });
};
// Put the default back in the fields without saving (to compare or start again).
const fillDefault = () => {
    const d = current.value.defaults;
    Object.assign(form, { subject: d.subject, title: d.title ?? '', body: d.body });
};

// Variables: click one to insert it where the cursor was (subject, title or body).
const fields = { subject: ref(null), title: ref(null), body: ref(null) };
const lastField = ref('body');
const insert = async (name) => {
    const key = lastField.value;
    const el = fields[key].value;
    const tag = `{${name}}`;
    const v = form[key] ?? '';
    const at = el?.selectionStart ?? v.length;
    const end = el?.selectionEnd ?? at;
    form[key] = v.slice(0, at) + tag + v.slice(end);
    await nextTick();
    el?.focus();
    el?.setSelectionRange(at + tag.length, at + tag.length);
};

const VAR = /\{([\p{L}\p{N}_]+)\}/gu;
const unknown = computed(() => {
    const known = new Set([...current.value.vars.map((v) => v.name), 'الزر']);
    const found = new Set();
    for (const t of [form.subject, form.title, form.body]) for (const m of (t ?? '').matchAll(VAR)) if (!known.has(m[1])) found.add(m[1]);
    return [...found];
});
const hasButton = computed(() => /^[ \t]*\{الزر\}[ \t]*$/mu.test(form.body ?? ''));

// Live preview with sample values, rendered by the server in the real template.
const preview = ref({ subject: '', html: '' });
const previewError = ref('');
let timer = null;
const refresh = () => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        try {
            const key = current.value.key;
            const r = await json('POST', `/settings/mail-texts/${key}/preview`, { subject: form.subject, title: form.title, body: form.body });
            if (key === current.value.key) {
                preview.value = r;
                previewError.value = '';
            }
        } catch (e) {
            previewError.value = e.message;
        }
    }, 350);
};
watch(() => [selected.value, form.subject, form.title, form.body], refresh);
onMounted(refresh);
</script>

<template>
    <AppLayout title="نصوص الرسائل">
        <PageHeader title="نصوص الرسائل" subtitle="موضوع وعنوان ونص كل رسالة يرسلها النظام. القالب (الشعار والألوان والزر والقوائم والتذييل) ثابت؛ النصوص فقط تتغير.">
            <template #actions><Btn variant="secondary" href="/settings/mail">البريد الصادر</Btn></template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-[250px_1fr]">
            <nav class="space-y-5">
                <div v-for="grp in byGroup" :key="grp.g">
                    <p class="mb-1.5 px-2 text-xs font-semibold text-slate-500">{{ grp.label }}</p>
                    <ul class="space-y-0.5">
                        <li v-for="m in grp.items" :key="m.key">
                            <button type="button" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-start text-sm transition" :class="m.key === selected ? 'bg-navy text-white' : 'text-slate-700 hover:bg-slate-100'" @click="pick(m.key)">
                                <span class="me-auto">{{ m.label }}</span>
                                <span v-if="m.changed" class="size-2 rounded-full" :class="m.key === selected ? 'bg-sky' : 'bg-brand'" title="معدَّل" />
                            </button>
                        </li>
                    </ul>
                </div>
                <p class="px-2 text-xs text-slate-400"><span class="inline-block size-2 rounded-full bg-brand" /> = نص معدَّل عن الافتراضي</p>
            </nav>

            <div v-if="current" class="grid gap-6 2xl:grid-cols-2">
                <form class="card space-y-4 p-6" @submit.prevent="save">
                    <div class="flex flex-wrap items-start gap-2">
                        <div class="me-auto">
                            <h2 class="text-lg font-semibold text-navy">{{ current.label }} <Badge v-if="current.changed" tone="sky">معدَّل</Badge></h2>
                            <p class="text-sm text-slate-500">{{ current.hint }}</p>
                        </div>
                    </div>

                    <p v-if="current.manual" class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                        هذا النص يظهر جاهزاً في نافذة «إرسال بالبريد»، ويمكن تعديله هناك قبل كل إرسال. العنوان يُستخدم في الرسالة نفسها.
                    </p>

                    <Field label="الموضوع" id="t-subject" :error="form.errors.subject" required>
                        <input id="t-subject" :ref="(el) => (fields.subject.value = el)" v-model="form.subject" class="field-input" maxlength="200" @focus="lastField = 'subject'" />
                    </Field>
                    <Field label="العنوان داخل الرسالة" id="t-title" :error="form.errors.title" hint="يظهر كبيراً تحت الشعار. اتركه فارغاً ليختفي.">
                        <input id="t-title" :ref="(el) => (fields.title.value = el)" v-model="form.title" class="field-input" maxlength="200" @focus="lastField = 'title'" />
                    </Field>
                    <Field label="النص" id="t-body" :error="form.errors.body" required>
                        <textarea id="t-body" :ref="(el) => (fields.body.value = el)" v-model="form.body" rows="12" class="field-input leading-7" maxlength="5000" @focus="lastField = 'body'" />
                    </Field>

                    <div class="rounded-xl border border-slate-200 p-3">
                        <p class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-slate-600"><Braces class="size-3.5" /> المتغيرات (اضغط لإدراجه مكان المؤشر)</p>
                        <div class="flex flex-wrap gap-1.5">
                            <button v-for="v in current.vars" :key="v.name" type="button" class="rounded-lg bg-brand/5 px-2 py-1 text-xs text-brand ring-1 ring-brand/20 hover:bg-brand/10" :title="`${v.label} — مثال: ${v.sample}`" @mousedown.prevent @click="insert(v.name)">{{ '{' + v.name + '}' }}</button>
                            <button v-if="!current.manual" type="button" class="rounded-lg bg-slate-100 px-2 py-1 text-xs text-slate-600 ring-1 ring-slate-200 hover:bg-slate-200" title="سطر وحده: مكان الزر. ما بعده يظهر تحت الزر." @mousedown.prevent @click="lastField = 'body'; insert('الزر')">{{ '{الزر}' }}</button>
                        </div>
                        <dl class="mt-3 grid gap-x-4 gap-y-1 text-xs text-slate-500 sm:grid-cols-2">
                            <div v-for="v in current.vars" :key="v.name" class="flex gap-1"><dt class="shrink-0 font-medium text-slate-600">{{ '{' + v.name + '}' }}</dt><dd>{{ v.label }}</dd></div>
                        </dl>
                        <ul class="mt-3 list-disc space-y-0.5 ps-5 text-xs text-slate-500">
                            <li>السطر الذي فيه متغير ليس له قيمة في رسالة معينة (مثل «المدفوع» حين لم يُدفع شيء) يُحذف من تلك الرسالة.</li>
                            <li>السطر الفارغ يبدأ فقرة جديدة.</li>
                            <li v-if="!current.manual"><span v-text="'{الزر}'" /> في سطر وحده يحدد مكان الزر، وما بعده يظهر تحته بخط أصغر. بدونه يأتي الزر بعد النص.</li>
                        </ul>
                    </div>

                    <p v-if="unknown.length" class="flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-800">
                        <TriangleAlert class="mt-0.5 size-4 shrink-0" />
                        <span>متغيرات غير معروفة لهذه الرسالة ستُرسل كما كُتبت: <b>{{ unknown.map((u) => '{' + u + '}').join('، ') }}</b></span>
                    </p>
                    <p v-if="!current.manual && current.defaults.body.includes('{الزر}') && !hasButton" class="text-xs text-slate-500">لا يوجد سطر <span v-text="'{الزر}'" />: الزر سيأتي بعد النص كله.</p>

                    <div class="flex flex-wrap items-center gap-2 pt-2">
                        <Btn type="submit" :loading="form.processing" :disabled="!form.isDirty">حفظ</Btn>
                        <Btn variant="ghost" @click="fillDefault">النص الافتراضي في الحقول</Btn>
                        <Btn v-if="current.changed" variant="secondary" class="ms-auto" @click="restore"><RotateCcw class="size-4" /> استعادة النص الافتراضي</Btn>
                    </div>
                </form>

                <div class="space-y-2">
                    <p class="flex items-center gap-1.5 text-sm font-semibold text-slate-700"><Eye class="size-4" /> معاينة ببيانات تجريبية</p>
                    <div class="card overflow-hidden">
                        <div class="border-b border-slate-100 bg-slate-50 px-4 py-2.5 text-sm">
                            <span class="text-slate-500">الموضوع:</span> <span class="font-medium">{{ preview.subject }}</span>
                        </div>
                        <p v-if="previewError" class="p-4 text-sm text-red-600">{{ previewError }}</p>
                        <iframe v-else :srcdoc="preview.html" title="معاينة الرسالة" sandbox="" class="h-[720px] w-full border-0 bg-[#EEF2F8]" />
                    </div>
                    <p class="text-xs text-slate-500">الأسماء والمبالغ والقوائم هنا أمثلة. الرسالة الحقيقية تأخذها من السجل نفسه.</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
