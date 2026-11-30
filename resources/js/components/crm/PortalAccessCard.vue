<script setup>
// Client portal access for the client's contacts: open it (a guest account + a set-password link, emailed),
// email a new link, or turn it off.
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Building2, KeyRound, Power, DoorOpen } from '@lucide/vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import LinkBox from '@/components/LinkBox.vue';
import { formatDateTime } from '@/lib/format';

const props = defineProps({ client: Object, contacts: Array, portalUsers: Array });
const page = usePage();
const keep = { preserveScroll: true, preserveState: true };
const byContact = computed(() => Object.fromEntries(props.portalUsers.filter((u) => u.contact_id).map((u) => [u.contact_id, u])));
const emails = ref({});
const error = computed(() => page.props.errors?.email);
const open = (c) => router.post(`/crm/clients/${props.client.id}/portal`, { contact_id: c.id, email: emails.value[c.id] || null }, keep);
const link = (u) => router.post(`/crm/clients/${props.client.id}/portal/${u.id}/link`, {}, keep);
const toggle = (u) => confirm(u.is_active ? `إيقاف دخول ${u.name} إلى البوابة؟` : `إعادة تفعيل دخول ${u.name}؟`)
    && router.post(`/crm/clients/${props.client.id}/portal/${u.id}/active`, { active: !u.is_active }, keep);
</script>

<template>
    <div class="card mt-6 overflow-hidden">
        <div class="flex items-center gap-2 border-b border-slate-100 px-5 py-3.5">
            <Building2 class="size-4 text-slate-400" /><h3 class="me-auto font-semibold text-navy">بوابة العميل</h3>
            <span class="text-xs text-slate-500">يتابع فيها العميل مشاريعه ويعتمد التسليمات ويرى فواتيره ويرسل طلباته</span>
        </div>
        <div class="space-y-3 p-4">
            <LinkBox hint="أُرسل الرابط إلى بريد جهة الاتصال. إن لم يصله فانسخه وأرسله (واتساب مثلاً) ليعيّن كلمة المرور ثم يدخل. صالح 3 أيام؛ يمكنك إرسال رابط جديد في أي وقت." />
            <p v-if="error" class="field-error">{{ error }}</p>
            <table v-if="contacts.length" class="tbl">
                <thead><tr><th>جهة الاتصال</th><th>الدخول</th><th>آخر دخول</th><th class="w-px"></th></tr></thead>
                <tbody>
                    <tr v-for="c in contacts" :key="c.id">
                        <td class="font-medium">{{ c.name }}<p class="text-xs font-normal text-slate-500" dir="ltr">{{ byContact[c.id]?.email ?? c.email }}</p></td>
                        <td>
                            <Badge v-if="byContact[c.id]?.is_active" tone="green">مفعّل</Badge>
                            <Badge v-else-if="byContact[c.id]" tone="slate">موقوف</Badge>
                            <span v-else class="text-xs text-slate-400">—</span>
                        </td>
                        <td class="text-xs text-slate-500">{{ byContact[c.id]?.last_login_at ? formatDateTime(byContact[c.id].last_login_at) : '—' }}</td>
                        <td>
                            <div v-if="client.can_edit" class="flex items-center justify-end gap-1">
                                <template v-if="byContact[c.id]">
                                    <Btn v-if="byContact[c.id].is_active" size="sm" variant="ghost" title="إرسال رابط جديد لتعيين كلمة المرور بالبريد" @click="link(byContact[c.id])"><KeyRound class="size-4" /> رابط</Btn>
                                    <Btn size="sm" variant="ghost" :title="byContact[c.id].is_active ? 'إيقاف الدخول' : 'إعادة التفعيل'" @click="toggle(byContact[c.id])"><Power class="size-4" /></Btn>
                                </template>
                                <template v-else>
                                    <input v-if="!c.email" v-model="emails[c.id]" type="email" dir="ltr" class="field-input w-48 py-1 text-xs" placeholder="البريد للدخول" />
                                    <Btn size="sm" variant="secondary" @click="open(c)"><DoorOpen class="size-4" /> فتح البوابة</Btn>
                                </template>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="py-4 text-center text-sm text-slate-500">أضف جهة اتصال أولاً لفتح البوابة لها.</p>
        </div>
    </div>
</template>
