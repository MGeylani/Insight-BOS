<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Megaphone, Pin, Plus, CircleCheck, Clock } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import EmptyState from '@/components/EmptyState.vue';
import AnnouncementForm from '@/components/comms/AnnouncementForm.vue';
import { formatDate } from '@/lib/format';

const props = defineProps({ announcements: Array, filter: String, canAnnounce: Boolean, options: Object });
const creating = ref(false);
const filters = [
    { key: null, label: 'الكل' },
    { key: 'unread', label: 'غير المقروءة' },
    { key: 'ack', label: 'تنتظر تأكيدي' },
    ...(props.canAnnounce ? [{ key: 'mine', label: 'ما نشرته' }] : []),
];
const go = (key) => router.get('/announcements', key ? { filter: key } : {}, { preserveState: true, preserveScroll: true });
const tones = { news: 'navy', circular: 'plum', policy: 'amber', event: 'sky' };
</script>

<template>
    <AppLayout title="الإعلانات">
        <PageHeader title="الإعلانات والتعاميم" subtitle="أخبار الشركة وتعاميمها وسياساتها، ومن اطّلع عليها.">
            <template #actions><Btn v-if="canAnnounce" @click="creating = true"><Plus class="size-4" /> إعلان جديد</Btn></template>
        </PageHeader>

        <div class="mb-4 flex flex-wrap gap-1.5">
            <button v-for="f in filters" :key="f.key ?? 'all'" class="rounded-full px-3 py-1.5 text-sm" :class="(filter ?? null) === f.key ? 'bg-navy text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'" @click="go(f.key)">{{ f.label }}</button>
        </div>

        <div v-if="announcements.length" class="space-y-3">
            <Link v-for="a in announcements" :key="a.id" :href="`/announcements/${a.id}`" class="card block p-5 transition hover:shadow-md" :class="a.read ? '' : 'border-s-4 border-s-brand'">
                <div class="flex flex-wrap items-center gap-2">
                    <Pin v-if="a.pinned" class="size-4 text-orchid" />
                    <Badge :tone="tones[a.kind]">{{ a.kind_label }}</Badge>
                    <Badge v-if="a.state !== 'published'" tone="amber">{{ a.state === 'scheduled' ? 'مجدول' : 'مسودة' }}</Badge>
                    <h2 class="text-base font-semibold text-navy" :class="a.read ? '' : 'font-bold'">{{ a.title }}</h2>
                    <span v-if="a.requires_ack && a.for_me" class="ms-auto">
                        <Badge v-if="a.acknowledged" tone="green"><CircleCheck class="size-3.5" /> اطّلعت</Badge>
                        <Badge v-else tone="red"><Clock class="size-3.5" /> بانتظار تأكيدك<template v-if="a.ack_due"> قبل {{ formatDate(a.ack_due) }}</template></Badge>
                    </span>
                </div>
                <p v-if="a.excerpt" class="mt-2 line-clamp-2 text-sm text-slate-600">{{ a.excerpt }}</p>
                <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                    <span>{{ a.author }}</span><span>{{ formatDate(a.created_at) }}</span><span>إلى: {{ a.audience }}</span>
                    <span v-if="a.stats" class="num text-brand">قرأه {{ a.stats.read }}/{{ a.stats.total }}<template v-if="a.requires_ack"> · أكّده {{ a.stats.acknowledged }}</template></span>
                </p>
            </Link>
        </div>
        <div v-else class="card"><EmptyState title="لا إعلانات هنا" :text="filter ? 'جرّب عرض الكل.' : 'ستظهر هنا أخبار الشركة وتعاميمها.'"><Megaphone class="mx-auto size-6 text-slate-300" /></EmptyState></div>

        <AnnouncementForm v-if="canAnnounce" v-model="creating" :options="options" />
    </AppLayout>
</template>
