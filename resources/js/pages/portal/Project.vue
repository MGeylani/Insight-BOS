<script setup>
import { Link } from '@inertiajs/vue3';
import { CircleCheckBig, Circle, Flag } from '@lucide/vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import Badge from '@/components/Badge.vue';
import ProgressBar from '@/components/portal/ProgressBar.vue';
import DeliverableCards from '@/components/portal/DeliverableCards.vue';
import { formatDate } from '@/lib/format';
import { projectTone } from '@/lib/portal';

defineProps({ client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object, project: Object, milestones: Array, deliverables: Array });
</script>

<template>
    <PortalLayout :title="project.name" :client="client" :section="section" :nav="nav">
        <nav class="mb-3 text-xs text-slate-500"><Link href="/portal/projects" class="hover:underline">المشاريع</Link> ←</nav>
        <div class="card p-6">
            <div class="flex flex-wrap items-start gap-3">
                <div class="min-w-0 flex-1">
                    <h1 class="text-2xl font-bold text-navy">{{ project.name }}</h1>
                    <p class="num text-xs text-slate-400" dir="ltr">{{ project.number }}</p>
                </div>
                <Badge :tone="projectTone[project.status]">{{ projectStatuses[project.status] }}</Badge>
            </div>
            <ProgressBar class="mt-5" :value="project.progress" />
            <p class="mt-2 text-sm text-slate-500">
                <template v-if="project.start_date">البدء {{ formatDate(project.start_date) }}</template>
                <template v-if="project.due_date"> · التسليم المتوقع {{ formatDate(project.due_date) }}</template>
            </p>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
            <section>
                <h2 class="mb-3 flex items-center gap-2 font-semibold text-navy"><Flag class="size-4" /> المراحل</h2>
                <ol v-if="milestones.length" class="card divide-y divide-slate-100">
                    <li v-for="m in milestones" :key="m.id" class="flex items-start gap-3 px-4 py-3">
                        <CircleCheckBig v-if="m.status === 'done' || m.progress === 100" class="mt-0.5 size-5 shrink-0 text-emerald-600" />
                        <Circle v-else class="mt-0.5 size-5 shrink-0 text-slate-300" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-slate-800">{{ m.title }}</p>
                            <p class="text-xs text-slate-500"><template v-if="m.due_date">{{ formatDate(m.due_date) }} · </template><span class="num">{{ m.progress }}%</span></p>
                        </div>
                    </li>
                </ol>
                <p v-else class="card p-5 text-center text-sm text-slate-500">لا مراحل معلنة.</p>
            </section>
            <section>
                <h2 class="mb-3 font-semibold text-navy">التسليمات</h2>
                <DeliverableCards :deliverables="deliverables" :statuses="deliverableStatuses" />
            </section>
        </div>
    </PortalLayout>
</template>
