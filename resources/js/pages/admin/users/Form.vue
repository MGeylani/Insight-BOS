<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import LinkBox from '@/components/LinkBox.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import Toggle from '@/components/Toggle.vue';
import PermissionMatrix from '@/components/PermissionMatrix.vue';

const props = defineProps({ user: Object, catalog: Array, scopes: Object, templates: Array, grantable: Object, ownAccount: Boolean });
const editing = computed(() => !!props.user);

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    phone: props.user?.phone ?? '',
    password: '',
    password_confirmation: '',
    send_invite: !props.user,
    is_active: props.user?.is_active ?? true,
    role_template_id: props.user?.role_template_id ?? null,
    permissions: { ...(props.user?.permissions ?? {}) },
});

const chosen = ref(form.role_template_id ?? '');
// A template is applied as far as the person applying it may give: what they do not hold is left out, a wider scope is narrowed to theirs.
function clip(permissions) {
    const order = Object.keys(props.scopes);
    const out = {};
    for (const [key, scope] of Object.entries(permissions)) {
        const mine = props.grantable[key];
        if (mine) out[key] = order.indexOf(scope) <= order.indexOf(mine) ? scope : mine;
    }
    return out;
}
function applyTemplate() {
    const t = props.templates.find((x) => x.id === Number(chosen.value));
    if (!t) return;
    const hasGrants = Object.keys(form.permissions).length > 0;
    if (hasGrants && !confirm(`استبدال الصلاحيات الحالية بقالب «${t.name}»؟ يمكنك تعديلها بعد ذلك.`)) return;
    form.permissions = props.grantable ? clip(t.permissions) : { ...t.permissions };
    form.role_template_id = t.id;
}

const resetTwoFactor = () => confirm(`إعادة ضبط التحقق بخطوتين لـ ${props.user.name}؟ يُطلب منه إعداده من جديد (لهاتف مفقود مثلاً).`) && router.post(`/admin/users/${props.user.id}/two-factor/reset`, {}, { preserveScroll: true });
const sendLink = () => confirm(`إرسال رابط تعيين كلمة المرور إلى ${props.user.email}؟`) && router.post(`/admin/users/${props.user.id}/invite`, {}, { preserveScroll: true });
const submit = () => {
    if (editing.value) form.put(`/admin/users/${props.user.id}`);
    else form.post('/admin/users');
};
</script>

<template>
    <AppLayout :title="editing ? 'تعديل مستخدم' : 'مستخدم جديد'">
        <PageHeader :title="editing ? `تعديل: ${user.name}` : 'مستخدم جديد'" subtitle="البيانات الأساسية ثم الصلاحيات لكل موديول.">
            <template #actions>
                <Btn v-if="editing && user.is_active && !user.is_super_admin" variant="secondary" @click="sendLink"><Send class="size-4" /> إرسال رابط كلمة المرور</Btn>
                <Btn v-if="editing && user.two_factor" variant="secondary" @click="resetTwoFactor">إعادة ضبط التحقق بخطوتين</Btn>
                <Btn variant="secondary" href="/admin/users">إلغاء</Btn>
                <Btn :loading="form.processing" @click="submit">حفظ</Btn>
            </template>
        </PageHeader>

        <LinkBox class="mb-4" hint="أُرسل الرابط بالبريد. إن لم يصله فانسخه وأرسله له. صالح 3 أيام ولمرة واحدة." />
        <form class="space-y-6" @submit.prevent="submit">
            <div class="card grid gap-5 p-6 md:grid-cols-2">
                <Field label="الاسم الكامل" id="name" :error="form.errors.name" required><input id="name" v-model="form.name" class="field-input" required /></Field>
                <Field label="البريد الإلكتروني (اسم الدخول)" id="email" :error="form.errors.email" required><input id="email" v-model="form.email" type="email" dir="ltr" class="field-input text-start" required /></Field>
                <Field label="الهاتف" id="phone" :error="form.errors.phone"><input id="phone" v-model="form.phone" dir="ltr" class="field-input text-start" /></Field>
                <div class="flex items-end pb-2">
                    <Toggle v-model="form.is_active" label="الحساب نشط" :disabled="user?.is_super_admin" />
                </div>
                <div v-if="!editing" class="md:col-span-2">
                    <Toggle v-model="form.send_invite" label="أرسل له بالبريد رابطاً ليعيّن كلمة مروره بنفسه (لا حاجة لكلمة مرور هنا)" />
                </div>
                <template v-if="editing || !form.send_invite">
                <Field :label="editing ? 'كلمة مرور جديدة (اتركها فارغة للإبقاء)' : 'كلمة المرور'" id="password" :error="form.errors.password" :required="!editing" hint="10 أحرف على الأقل، فيها حروف وأرقام.">
                    <input id="password" v-model="form.password" type="password" dir="ltr" autocomplete="new-password" class="field-input text-start" />
                </Field>
                <Field label="تأكيد كلمة المرور" id="password_confirmation">
                    <input id="password_confirmation" v-model="form.password_confirmation" type="password" dir="ltr" autocomplete="new-password" class="field-input text-start" />
                </Field>
                </template>
            </div>

            <div class="card p-6">
                <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-navy">الصلاحيات</h2>
                        <p class="text-sm text-slate-500">اختر قالباً جاهزاً لتعبئة سريعة، ثم عدّل ما تريد لهذا الشخص تحديداً.</p>
                    </div>
                    <div v-if="!user?.is_super_admin && !ownAccount" class="flex items-end gap-2">
                        <select v-model="chosen" class="field-input w-56">
                            <option value="">— اختر قالباً —</option>
                            <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </select>
                        <Btn variant="secondary" :disabled="!chosen" @click="applyTemplate">تطبيق</Btn>
                    </div>
                </div>
                <div v-if="user?.is_guest" class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">حساب ضيف: يرى المهام المشتركة معه فقط (من زر «مشاركة» في المهام)، مهما كانت الصلاحيات هنا.</div>
                <div v-if="user?.is_super_admin" class="rounded-xl bg-navy-50 px-4 py-3 text-sm text-navy">هذا الحساب مدير النظام ويملك كل الصلاحيات تلقائياً.</div>
                <template v-else>
                    <div v-if="ownAccount" class="mb-3 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">هذه صلاحياتك أنت: يعدّلها مدير النظام.</div>
                    <div v-else-if="grantable" class="mb-3 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">تمنح ما تحمله أنت فقط، وبنطاق لا يتجاوز نطاقك. ما عدا ذلك يمنحه مدير النظام.</div>
                    <p v-if="form.errors.permissions" class="field-error mb-3">{{ form.errors.permissions }}</p>
                    <PermissionMatrix v-model="form.permissions" :catalog="catalog" :scopes="scopes" :grantable="grantable" :readonly="ownAccount" />
                </template>
            </div>
        </form>
    </AppLayout>
</template>
