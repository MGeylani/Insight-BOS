<script setup>
import { computed } from 'vue';
import { FileImage, FileVideo, FileText, FileArchive, File as FileIcon, Download } from '@lucide/vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import { formatDate } from '@/lib/format';

const props = defineProps({ client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object, files: Array });
const groups = computed(() => [
    { key: 'shared', label: 'ملفات من الفريق' },
    { key: 'deliverables', label: 'التسليمات' },
    { key: 'mine', label: 'ملفات أرسلتها' },
].map((g) => ({ ...g, items: props.files.filter((f) => f.group === g.key) })).filter((g) => g.items.length));
const icon = (mime = '') => (mime.startsWith('image/') ? FileImage : mime.startsWith('video/') ? FileVideo
    : /pdf|word|text|sheet|presentation/.test(mime) ? FileText : /zip|rar|7z|compressed/.test(mime) ? FileArchive : FileIcon);
const size = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
</script>

<template>
    <PortalLayout title="الملفات" :client="client" :section="section" :nav="nav">
        <h1 class="mb-5 text-2xl font-bold text-navy">الملفات</h1>
        <section v-for="g in groups" :key="g.key" class="mb-6">
            <h2 class="mb-2 font-semibold text-navy">{{ g.label }}</h2>
            <ul class="card divide-y divide-slate-100">
                <li v-for="f in g.items" :key="f.id" class="flex items-center gap-3 px-4 py-3">
                    <component :is="icon(f.mime)" class="size-5 shrink-0 text-slate-400" />
                    <div class="min-w-0 flex-1">
                        <a :href="`/portal/files/${f.id}`" target="_blank" rel="noopener" class="block truncate text-sm font-medium text-slate-800 hover:text-brand hover:underline">{{ f.name }}</a>
                        <p class="text-xs text-slate-500"><template v-if="f.source">{{ f.source }} · </template><span class="num">{{ size(f.size) }}</span> · {{ formatDate(f.created_at) }}<template v-if="f.version > 1"> · ن{{ f.version }}</template></p>
                    </div>
                    <a :href="`/portal/files/${f.id}?download=1`" class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-brand" title="تنزيل"><Download class="size-4" /></a>
                </li>
            </ul>
        </section>
        <p v-if="!groups.length" class="card p-10 text-center text-slate-500">لا ملفات مشتركة بعد.</p>
    </PortalLayout>
</template>
