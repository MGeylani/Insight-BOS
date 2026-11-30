<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowRight, Pin, CircleCheck, Pencil, Trash2, BellRing, Clock } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import RichView from '@/components/RichView.vue';
import AttachmentsPanel from '@/components/AttachmentsPanel.vue';
import AnnouncementForm from '@/components/comms/AnnouncementForm.vue';
import { formatDate, formatDateTime } from '@/lib/format';

const props = defineProps({ announcement: Object, tracking: Array, canManage: Boolean, options: Object, files: Object });
const a = computed(() => props.announcement);
const editing = ref(false);
const view = ref('pending');
const people = computed(() => {
    const t = props.tracking ?? [];
    const done = (p) => (a.value.requires_ack ? p.acknowledged_at : p.read_at);
    return view.value === 'pending' ? t.filter((p) => !done(p)) : t.filter(done);
});
const ack = () => router.post(`/announcements/${a.value.id}/acknowledge`, {}, { preserveScroll: true });
const remind = () => router.post(`/announcements/${a.value.id}/remind`, {}, { preserveScroll: true });
const publishNow = () => { if (confirm('نشر الإعلان الآن وإبلاغ المعنيين؟')) router.post(`/announcements/${a.value.id}/publish`, {}, { preserveScroll: true }); };
const remove = () => { if (confirm('حذف الإعلان؟')) router.delete(`/announcements/${a.value.id}`); };
const tones = { news: 'navy', circular: 'plum', policy: 'amber', event: 'sky' };
</script>

<template>
    <AppLayout :title="a.title">
        <Link href="/announcements" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-navy"><ArrowRight class="size-4" /> الإعلانات</Link>
        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <article class="card p-6 sm:p-8">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge :tone="tones[a.kind]">{{ a.kind_label }}</Badge>
                    <Badge v-if="a.pinned" tone="plum"><Pin class="size-3.5" /> مثبّت</Badge>
                    <span class="ms-auto flex gap-1" v-if="canManage">
                        <Btn size="sm" variant="secondary" @click="editing = true"><Pencil class="size-3.5" /> تعديل</Btn>
                        <Btn size="sm" variant="ghost" @click="remove"><Trash2 class="size-3.5 text-red-600" /></Btn>
                    </span>
                </div>
                <div v-if="a.state !== 'published'" class="mt-3 flex flex-wrap items-center gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <span>{{ a.state === 'scheduled' ? `مجدول للنشر ${formatDateTime(a.publish_at)}` : 'مسودة' }} — لا يراه أحد غيرك وغير من يدير الإعلانات، ولا إشعارات قبل النشر.</span>
                    <Btn v-if="canManage" size="sm" class="ms-auto" @click="publishNow">نشر الآن</Btn>
                </div>
                <h1 class="mt-3 text-2xl font-bold text-navy">{{ a.title }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ a.author }} · {{ formatDateTime(a.created_at) }} · إلى: {{ a.audience }}<template v-if="a.edited_at"> · عُدّل {{ formatDateTime(a.edited_at) }}</template></p>
                <div class="mt-6"><RichView v-if="a.body" :doc="a.body" /></div>

                <div v-if="a.requires_ack && a.for_me" class="mt-8 rounded-xl p-4" :class="a.acknowledged ? 'bg-emerald-50' : 'bg-brand/5 ring-1 ring-brand/20'">
                    <p v-if="a.acknowledged" class="flex items-center gap-2 text-sm font-medium text-emerald-700"><CircleCheck class="size-5" /> أكّدت اطلاعك على هذا {{ a.kind_label }}.</p>
                    <div v-else class="flex flex-wrap items-center gap-3">
                        <p class="flex-1 text-sm text-navy">يطلب هذا {{ a.kind_label }} تأكيد اطلاعك<template v-if="a.ack_due"> قبل {{ formatDate(a.ack_due) }}</template>.</p>
                        <Btn @click="ack"><CircleCheck class="size-4" /> اطّلعت وفهمت</Btn>
                    </div>
                </div>
            </article>

            <aside class="space-y-4">
                <AttachmentsPanel v-if="files && (files.items.length || files.can_upload)" :files="files" title="المرفقات" />
                <div v-if="tracking" class="card p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <p class="font-semibold text-navy">من اطّلع</p>
                        <span class="num text-xs text-slate-500">{{ a.stats.read }}/{{ a.stats.total }} قرأ<template v-if="a.requires_ack"> · {{ a.stats.acknowledged }} أكّد</template></span>
                    </div>
                    <div class="mb-2 flex gap-1 text-xs">
                        <button class="rounded-full px-2.5 py-1" :class="view === 'pending' ? 'bg-navy text-white' : 'bg-slate-100 text-slate-600'" @click="view = 'pending'">{{ a.requires_ack ? 'لم يؤكد' : 'لم يقرأ' }}</button>
                        <button class="rounded-full px-2.5 py-1" :class="view === 'done' ? 'bg-navy text-white' : 'bg-slate-100 text-slate-600'" @click="view = 'done'">{{ a.requires_ack ? 'أكّد' : 'قرأ' }}</button>
                    </div>
                    <ul class="max-h-80 space-y-1 overflow-y-auto text-sm">
                        <li v-for="p in people" :key="p.id" class="flex items-center justify-between rounded-lg px-2 py-1.5 hover:bg-slate-50">
                            <span>{{ p.name }}</span>
                            <span class="text-[11px] text-slate-400">
                                <template v-if="p.acknowledged_at"><CircleCheck class="inline size-3 text-emerald-600" /> {{ formatDate(p.acknowledged_at) }}</template>
                                <template v-else-if="p.read_at">قرأ {{ formatDate(p.read_at) }}</template>
                                <template v-else><Clock class="inline size-3" /> لم يفتحه</template>
                            </span>
                        </li>
                        <li v-if="!people.length" class="py-3 text-center text-xs text-slate-400">لا أحد.</li>
                    </ul>
                    <Btn v-if="view === 'pending' && people.length" size="sm" variant="secondary" class="mt-3 w-full" @click="remind"><BellRing class="size-3.5" /> تذكير من لم {{ a.requires_ack ? 'يؤكد' : 'يقرأ' }}</Btn>
                </div>
            </aside>
        </div>
        <AnnouncementForm v-if="canManage" v-model="editing" :options="options" :announcement="a" />
    </AppLayout>
</template>
