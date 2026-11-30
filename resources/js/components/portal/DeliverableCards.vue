<script setup>
import { Link } from '@inertiajs/vue3';
import { FileImage, FileVideo, FileText, File as FileIcon, AlertTriangle } from '@lucide/vue';
import Badge from '@/components/Badge.vue';
import { formatDate } from '@/lib/format';
import { deliverableTone, roundsLabel } from '@/lib/portal';

defineProps({ deliverables: Array, statuses: Object, showProject: Boolean });
const icon = { image: FileImage, video: FileVideo, pdf: FileText, other: FileIcon };
</script>

<template>
    <div v-if="deliverables.length" class="grid gap-3 md:grid-cols-2">
        <Link v-for="d in deliverables" :key="d.id" :href="`/portal/deliverables/${d.id}`" class="card flex gap-3 p-4 transition hover:shadow-md"
            :class="d.status === 'sent' ? 'ring-2 ring-amber-300' : ''">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500"><component :is="icon[d.file?.kind ?? 'other']" class="size-5" /></span>
            <div class="min-w-0 flex-1">
                <div class="flex items-start gap-2">
                    <p class="min-w-0 flex-1 truncate font-semibold text-slate-800">{{ d.title }}</p>
                    <Badge :tone="deliverableTone[d.status]">{{ d.status === 'sent' ? 'بانتظار قرارك' : statuses[d.status] }}</Badge>
                </div>
                <p class="mt-0.5 text-xs text-slate-500">
                    <template v-if="showProject && d.project">{{ d.project.name }} · </template>
                    النسخة ن{{ d.file?.version }}<template v-if="d.files_count > 1"> ({{ d.files_count }} ملفات)</template> · {{ d.status === 'approved' ? `اعتُمد ${formatDate(d.approved_at)}` : `أُرسل ${formatDate(d.sent_at)}` }}
                </p>
                <p v-if="roundsLabel(d)" class="mt-1 flex items-center gap-1 text-xs" :class="d.over ? 'text-red-600' : 'text-slate-500'">
                    <AlertTriangle v-if="d.over" class="size-3" />{{ roundsLabel(d) }}</p>
            </div>
        </Link>
    </div>
    <p v-else class="card p-8 text-center text-sm text-slate-500">لا تسليمات بعد.</p>
</template>
