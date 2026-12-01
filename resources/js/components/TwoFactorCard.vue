<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { ShieldCheck, ShieldAlert, Copy } from '@lucide/vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Badge from '@/components/Badge.vue';

const props = defineProps({ state: Object });
const page = usePage();
const codes = computed(() => page.props.flash?.recovery_codes ?? null);

const start = useForm({ current_password: '' });
const confirm = useForm({ code: '' });
const regen = useForm({ current_password: '' });
const off = useForm({ current_password: '' });
const mode = ref(null); // 'regen' | 'off'
const copied = ref(false);

const opts = { preserveScroll: true };
const copy = async () => {
    try {
        await navigator.clipboard.writeText(codes.value.join('\n'));
        copied.value = true;
    } catch {
        copied.value = false;
    }
};
</script>

<template>
    <section id="two-factor" class="card mt-6 space-y-5 p-6">
        <div class="flex flex-wrap items-start gap-3">
            <component :is="state.enabled ? ShieldCheck : ShieldAlert" class="size-6 shrink-0" :class="state.enabled ? 'text-emerald-600' : 'text-amber-500'" />
            <div class="me-auto">
                <h2 class="font-semibold text-slate-800">التحقق بخطوتين</h2>
                <p class="text-sm text-slate-500">بعد كلمة المرور يطلب النظام رمزاً من تطبيق مصادقة على هاتفك (Google Authenticator أو Microsoft Authenticator أو غيرهما)، فلا تكفي كلمة المرور وحدها لفتح حسابك.</p>
            </div>
            <Badge v-if="state.enabled" tone="green">مفعّل منذ {{ state.since }}</Badge>
            <Badge v-else-if="state.required" tone="amber">إلزامي لحسابك</Badge>
            <Badge v-else tone="slate">غير مفعّل</Badge>
        </div>

        <!-- Recovery codes, once -->
        <div v-if="codes" class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <p class="font-medium text-amber-900">رموز الاسترداد: احفظها الآن في مكان آمن، فلن تظهر مرة أخرى.</p>
            <p class="mt-1 text-sm text-amber-800">إن فقدت هاتفك تدخل بأحدها بدل رمز التطبيق، وكل رمز يعمل مرة واحدة.</p>
            <div class="num mt-3 grid grid-cols-2 gap-2 text-center font-mono text-sm sm:grid-cols-4" dir="ltr">
                <span v-for="c in codes" :key="c" class="rounded-lg bg-white px-2 py-1.5">{{ c }}</span>
            </div>
            <Btn variant="secondary" size="sm" class="mt-3" @click="copy"><Copy class="size-4" /> {{ copied ? 'نُسخت' : 'نسخ الرموز' }}</Btn>
        </div>

        <!-- Not set up, nothing pending: ask for the password, then show the QR code -->
        <form v-if="!state.enabled && !state.pending" class="flex flex-wrap items-end gap-3" @submit.prevent="start.post('/profile/two-factor', opts)">
            <Field label="كلمة المرور الحالية للبدء" id="tf-pw" :error="start.errors.current_password" class="w-full max-w-xs">
                <input id="tf-pw" v-model="start.current_password" type="password" dir="ltr" autocomplete="current-password" class="field-input text-start" required />
            </Field>
            <Btn type="submit" :loading="start.processing">بدء التفعيل</Btn>
        </form>

        <!-- Pending: scan, then confirm with a code -->
        <div v-if="state.pending" class="grid gap-6 md:grid-cols-[auto_1fr]">
            <div class="mx-auto rounded-xl border border-slate-200 bg-white p-3" v-html="state.pending.qr" />
            <div class="space-y-4">
                <ol class="list-decimal space-y-1 ps-5 text-sm text-slate-600">
                    <li>ثبّت تطبيق مصادقة على هاتفك إن لم يكن لديك.</li>
                    <li>في التطبيق اختر «إضافة حساب» وامسح الرمز، أو أدخل المفتاح يدوياً:</li>
                </ol>
                <p class="num select-all rounded-lg bg-slate-50 px-3 py-2 text-center font-mono text-sm tracking-wider" dir="ltr">{{ state.pending.secret }}</p>
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="confirm.post('/profile/two-factor/confirm', { ...opts, onSuccess: () => confirm.reset() })">
                    <Field label="3. الرمز الظاهر في التطبيق" id="tf-code" :error="confirm.errors.code" class="w-40">
                        <input id="tf-code" v-model="confirm.code" dir="ltr" inputmode="numeric" maxlength="6" autocomplete="one-time-code" class="field-input num text-center tracking-[0.3em]" required />
                    </Field>
                    <Btn type="submit" :loading="confirm.processing">تأكيد وتفعيل</Btn>
                </form>
            </div>
        </div>

        <!-- Enabled: new recovery codes, turn off -->
        <div v-if="state.enabled" class="space-y-4">
            <p class="text-sm text-slate-600">رموز الاسترداد المتبقية: <span class="num font-semibold">{{ state.recovery_left }}</span> من 8.</p>
            <div class="flex flex-wrap gap-2">
                <Btn variant="secondary" size="sm" @click="mode = mode === 'regen' ? null : 'regen'">رموز استرداد جديدة</Btn>
                <Btn v-if="!state.required" variant="secondary" size="sm" @click="mode = mode === 'off' ? null : 'off'">إيقاف التحقق بخطوتين</Btn>
            </div>
            <form v-if="mode === 'regen'" class="flex flex-wrap items-end gap-3" @submit.prevent="regen.post('/profile/two-factor/recovery-codes', { ...opts, onSuccess: () => { regen.reset(); mode = null; } })">
                <Field label="كلمة المرور الحالية" id="tf-rg" :error="regen.errors.current_password" class="w-full max-w-xs">
                    <input id="tf-rg" v-model="regen.current_password" type="password" dir="ltr" class="field-input text-start" required />
                </Field>
                <Btn type="submit" :loading="regen.processing">إنشاء رموز جديدة</Btn>
            </form>
            <form v-if="mode === 'off'" class="flex flex-wrap items-end gap-3" @submit.prevent="off.delete('/profile/two-factor', { ...opts, onSuccess: () => { off.reset(); mode = null; } })">
                <Field label="كلمة المرور الحالية" id="tf-off" :error="off.errors.current_password" class="w-full max-w-xs">
                    <input id="tf-off" v-model="off.current_password" type="password" dir="ltr" class="field-input text-start" required />
                </Field>
                <Btn type="submit" variant="danger" :loading="off.processing">إيقاف</Btn>
            </form>
        </div>
    </section>
</template>
