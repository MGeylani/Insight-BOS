<script setup>
import { Link } from '@inertiajs/vue3';
import PortalLayout from '@/layouts/PortalLayout.vue';
import Badge from '@/components/Badge.vue';
import ProgressBar from '@/components/portal/ProgressBar.vue';
import { formatDate } from '@/lib/format';
import { projectTone } from '@/lib/portal';

defineProps({ client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object, projects: Array });
</script>

<template>
    <PortalLayout title="المشاريع" :client="client" :section="section" :nav="nav">
        <h1 class="mb-5 text-2xl font-bold text-navy">المشاريع</h1>
        <div v-if="projects.length" class="grid gap-4 md:grid-cols-2">
            <Link v-for="p in projects" :key="p.id" :href="`/portal/projects/${p.id}`" class="card block p-5 transition hover:shadow-md">
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-lg font-semibold text-slate-800">{{ p.name }}</p>
                        <p class="num text-xs text-slate-400" dir="ltr">{{ p.number }}</p>
                    </div>
                    <Badge :tone="projectTone[p.status]">{{ projectStatuses[p.status] }}</Badge>
                </div>
                <ProgressBar class="mt-4" :value="p.progress" />
                <p class="mt-3 text-xs text-slate-500">
                    <template v-if="p.start_date">البدء {{ formatDate(p.start_date) }}</template>
                    <template v-if="p.due_date"> · التسليم {{ formatDate(p.due_date) }}</template>
                    <template v-if="p.awaiting"> · <span class="text-amber-700"><span class="num">{{ p.awaiting }}</span> بانتظار اعتمادك</span></template>
                </p>
            </Link>
        </div>
        <p v-else class="card p-10 text-center text-slate-500">لا مشاريع بعد.</p>
    </PortalLayout>
</template>
