<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';

const form = useForm({ code: '' });
const recovery = ref(false);
const submit = () => form.post('/two-factor-challenge', { onError: () => form.reset('code') });
</script>

<template>
    <AuthLayout title="التحقق بخطوتين" :subtitle="recovery ? 'أدخل أحد رموز الاسترداد التي حفظتها عند التفعيل. كل رمز يعمل مرة واحدة.' : 'افتح تطبيق المصادقة على هاتفك وأدخل الرمز المكوّن من 6 أرقام.'">
        <form class="space-y-5" @submit.prevent="submit">
            <Field :label="recovery ? 'رمز الاسترداد' : 'رمز التحقق'" id="code" :error="form.errors.code">
                <input
                    id="code"
                    v-model="form.code"
                    dir="ltr"
                    :inputmode="recovery ? 'text' : 'numeric'"
                    :maxlength="recovery ? 16 : 6"
                    autocomplete="one-time-code"
                    required
                    autofocus
                    class="field-input num text-center text-xl tracking-[0.4em]"
                    :placeholder="recovery ? 'XXXXX-XXXXX' : '000000'"
                />
            </Field>
            <Btn type="submit" class="w-full" :loading="form.processing">تأكيد</Btn>
            <div class="flex items-center justify-between text-sm">
                <button type="button" class="font-medium text-brand hover:underline" @click="recovery = !recovery; form.reset('code'); form.clearErrors()">
                    {{ recovery ? 'استخدام رمز التطبيق' : 'لا أملك هاتفي: رمز استرداد' }}
                </button>
                <Link href="/login" class="text-slate-500 hover:underline">رجوع</Link>
            </div>
            <p class="text-xs leading-relaxed text-slate-400">فقدت الهاتف ورموز الاسترداد؟ اطلب من مدير النظام إعادة ضبط التحقق بخطوتين لحسابك.</p>
        </form>
    </AuthLayout>
</template>
