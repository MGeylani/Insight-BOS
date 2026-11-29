<script setup>
import { Link } from '@inertiajs/vue3';
import PortalLayout from '@/layouts/PortalLayout.vue';
import ReviewBoard from '@/components/portal/ReviewBoard.vue';
import DecisionPanel from '@/components/portal/DecisionPanel.vue';

const props = defineProps({
    client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object,
    deliverable: Object, board: Object, canDecide: Boolean, base: String,
});
const src = (id) => `/portal/files/${id}`;
</script>

<template>
    <PortalLayout :title="deliverable.title" :client="client" :section="section" :nav="nav">
        <nav class="mb-3 text-xs text-slate-500">
            <Link href="/portal/deliverables" class="hover:underline">التسليمات</Link> ←
            <Link v-if="deliverable.project" :href="`/portal/projects/${deliverable.project.id}`" class="hover:underline">{{ deliverable.project.name }}</Link>
        </nav>
        <h1 class="text-2xl font-bold text-navy">{{ deliverable.title }}</h1>
        <p v-if="deliverable.description" class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ deliverable.description }}</p>
        <DecisionPanel :deliverable="deliverable" :can-decide="canDecide" :base="base" :statuses="deliverableStatuses" class="mb-6 mt-5" />
        <ReviewBoard :board="board" :base="base" :src="src" />
    </PortalLayout>
</template>
