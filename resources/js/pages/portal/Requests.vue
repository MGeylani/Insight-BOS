<script setup>
import { useForm } from '@inertiajs/vue3';
import { Paperclip, X } from '@lucide/vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import Btn from '@/components/Btn.vue';
import Field from '@/components/Field.vue';
import { formatDate } from '@/lib/format';

const props = defineProps({ client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object, requests: Array, projects: Array, policy: Object });
const f = useForm({ title: '', details: '', project_id: props.projects.length === 1 ? props.projects[0].id : '', due_date: '', files: [] });
const pick = (e) => { f.files = [...f.files, ...Array.from(e.target.files ?? [])].slice(0, 10); e.target.value = ''; };
const submit = () => f.post('/portal/requests', { forceFormData: true, preserveScroll: true, onSuccess: () => f.reset() });
const today = new Date().toISOString().slice(0, 10);
</script>

<template>
    <PortalLayout title="طلب جديد" :client="client" :section="section" :nav="nav">
        <div class="grid gap-6 lg:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
            <section>
                <h1 class="mb-1 text-2xl font-bold text-navy">طلب جديد</h1>
                <p class="mb-5 text-sm text-slate-500">صف ما تحتاجه، ويصل مباشرة لفريق المشروع.</p>
                <form class="card space-y-4 p-5" @submit.prevent="submit">
                    <Field label="العنوان" id="r-title" required :error="f.errors.title"><input id="r-title" v-model="f.title" class="field-input" maxlength="250" placeholder="مثال: تصميم منشور لليوم الوطني" /></Field>
                    <Field label="التفاصيل" id="r-details" :error="f.errors.details"><textarea id="r-details" v-model="f.details" rows="5" class="field-input" placeholder="الفكرة، المقاسات، النصوص، المراجع…" /></Field>
                    <Field v-if="projects.length" label="المشروع" id="r-project" :error="f.errors.project_id">
                        <select id="r-project" v-model="f.project_id" class="field-input"><option value="">عام (خارج مشروع محدد)</option><option v-for="p in projects" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                    </Field>
                    <Field label="الموعد المطلوب" id="r-due" :error="f.errors.due_date"><input id="r-due" v-model="f.due_date" type="date" :min="today" dir="ltr" class="field-input" /></Field>
                    <div v-if="policy.connected">
                        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-brand hover:underline"><Paperclip class="size-4" /> إرفاق ملفات
                            <input type="file" multiple class="sr-only" @change="pick" /></label>
                        <span class="ms-2 text-xs text-slate-400">حتى <span class="num">{{ policy.max_mb }}</span> ميغابايت للملف</span>
                        <ul v-if="f.files.length" class="mt-2 space-y-1 text-xs">
                            <li v-for="(file, i) in f.files" :key="i" class="flex items-center gap-2 rounded-lg bg-slate-50 px-2 py-1">
                                <span class="min-w-0 flex-1 truncate">{{ file.name }}</span>
                                <button type="button" class="text-slate-400 hover:text-red-600" @click="f.files.splice(i, 1)"><X class="size-3.5" /></button>
                            </li>
                        </ul>
                        <p v-if="f.errors.file || f.errors.files" class="field-error">{{ f.errors.file || f.errors.files }}</p>
                    </div>
                    <Btn type="submit" :loading="f.processing" class="w-full">إرسال الطلب</Btn>
                </form>
            </section>
            <section>
                <h2 class="mb-3 mt-1 font-semibold text-navy">طلباتك</h2>
                <div v-if="requests.length" class="card divide-y divide-slate-100">
                    <div v-for="r in requests" :key="r.id" class="flex items-center gap-3 px-4 py-3 text-sm">
                        <span class="num w-24 shrink-0 text-xs text-slate-400" dir="ltr">{{ r.code }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium text-slate-800">{{ r.title }}</p>
                            <p class="text-xs text-slate-500">{{ formatDate(r.created_at) }}<template v-if="r.project"> · {{ r.project }}</template><template v-if="r.due"> · مطلوب {{ formatDate(r.due) }}</template></p>
                        </div>
                        <span class="shrink-0 rounded-full px-2 py-0.5 text-xs" :style="{ background: (r.status?.color ?? '#94a3b8') + '22', color: r.status?.color ?? '#475569' }">{{ r.done ? 'منجز' : r.status?.name }}</span>
                    </div>
                </div>
                <p v-else class="card p-8 text-center text-sm text-slate-500">لم ترسل طلبات بعد.</p>
            </section>
        </div>
    </PortalLayout>
</template>
