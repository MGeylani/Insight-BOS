<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import TwoFactorCard from '@/components/TwoFactorCard.vue';

const props = defineProps({ user: Object, notify: Object, twoFactor: Object });
const info = useForm({ name: props.user.name, phone: props.user.phone ?? '' });
const pwd = useForm({ current_password: '', password: '', password_confirmation: '' });
const savePwd = () => pwd.put('/profile/password', { preserveScroll: true, onSuccess: () => pwd.reset() });
const prefs = useForm({ prefs: { ...(props.notify?.prefs ?? {}) } });
const can = (key, c) => (props.notify?.allowed?.[key] ?? ['app']).includes(c);
const setAll = (c) => Object.keys(prefs.prefs).forEach((k) => (prefs.prefs[k] = can(k, c) ? c : prefs.prefs[k]));
const short = { app: 'داخل النظام', mail: 'بريد فوري', digest: 'ملخص يومي' };
</script>

<template>
    <AppLayout title="حسابي">
        <PageHeader title="حسابي" :subtitle="user.email" />
        <!-- Required and not set up yet: the reason this person was sent here comes first. -->
        <TwoFactorCard v-if="twoFactor?.required && !twoFactor.enabled" :state="twoFactor" class="!mt-0 mb-6" />
        <div class="grid gap-6 lg:grid-cols-2">
            <form class="card space-y-5 p-6" @submit.prevent="info.patch('/profile', { preserveScroll: true })">
                <h2 class="font-semibold text-slate-800">البيانات الشخصية</h2>
                <Field label="الاسم" id="name" :error="info.errors.name"><input id="name" v-model="info.name" class="field-input" required /></Field>
                <Field label="الهاتف" id="phone" :error="info.errors.phone"><input id="phone" v-model="info.phone" dir="ltr" class="field-input text-start" /></Field>
                <Btn type="submit" :loading="info.processing">حفظ</Btn>
            </form>
            <form class="card space-y-5 p-6" @submit.prevent="savePwd">
                <h2 class="font-semibold text-slate-800">تغيير كلمة المرور</h2>
                <Field label="كلمة المرور الحالية" id="cp" :error="pwd.errors.current_password"><input id="cp" v-model="pwd.current_password" type="password" dir="ltr" class="field-input text-start" autocomplete="current-password" /></Field>
                <Field label="كلمة المرور الجديدة" id="np" :error="pwd.errors.password" hint="10 أحرف على الأقل، فيها حروف وأرقام."><input id="np" v-model="pwd.password" type="password" dir="ltr" class="field-input text-start" autocomplete="new-password" /></Field>
                <Field label="تأكيد كلمة المرور" id="np2"><input id="np2" v-model="pwd.password_confirmation" type="password" dir="ltr" class="field-input text-start" autocomplete="new-password" /></Field>
                <Btn type="submit" :loading="pwd.processing">تغيير كلمة المرور</Btn>
            </form>
        </div>

        <TwoFactorCard v-if="twoFactor && !(twoFactor.required && !twoFactor.enabled)" :state="twoFactor" />

        <form v-if="notify" class="card mt-6 overflow-hidden" @submit.prevent="prefs.put('/profile/notifications', { preserveScroll: true })">
            <div class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-6 py-4">
                <div class="me-auto">
                    <h2 class="font-semibold text-slate-800">تفضيلات الإشعار</h2>
                    <p class="text-sm text-slate-500">كل إشعار يظهر داخل النظام دائماً. اختر ما يصلك بالبريد أيضاً: فوراً، أو في ملخص يومي الساعة <span class="num">{{ notify.digest_at }}</span> (بغير المقروء فقط).</p>
                    <p v-if="!notify.live" class="mt-1 text-sm text-amber-600">البريد الصادر غير مفعّل بعد؛ تُحفظ اختياراتك وتعمل حين يُفعَّل.</p>
                    <p v-if="!notify.enabled" class="mt-1 text-sm text-amber-600">أوقفت الإدارة البريد التلقائي؛ الإشعارات كلها داخل النظام حالياً.</p>
                    <p v-else class="mt-1 text-xs text-slate-400">الخيارات المعطّلة أوقفتها الإدارة لهذه المجموعة{{ notify.manager ? '' : '، والملخص اليومي متاح للمدراء' }}.</p>
                </div>
                <div class="flex gap-1 text-xs">
                    <span class="self-center text-slate-500">للكل:</span>
                    <button v-for="(l, c) in short" :key="c" type="button" class="rounded-lg border border-slate-200 px-2 py-1 hover:bg-slate-50" @click="setAll(c)">{{ l }}</button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>المجموعة</th><th v-for="(l, c) in notify.channels" :key="c" class="text-center">{{ short[c] }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(g, key) in notify.groups" :key="key">
                            <td><p class="font-medium text-slate-800">{{ g.label }}</p><p class="text-xs text-slate-500">{{ g.hint }}</p></td>
                            <td v-for="(l, c) in notify.channels" :key="c" class="text-center">
                                <input v-model="prefs.prefs[key]" type="radio" :name="`n-${key}`" :value="c" :title="can(key, c) ? l : 'غير متاح'" :disabled="!can(key, c)" class="size-4 accent-brand disabled:opacity-25" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-6 py-4"><Btn type="submit" :loading="prefs.processing">حفظ التفضيلات</Btn></div>
        </form>
    </AppLayout>
</template>
