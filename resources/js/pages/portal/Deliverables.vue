<script setup>
import { computed } from 'vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import DeliverableCards from '@/components/portal/DeliverableCards.vue';

const props = defineProps({ client: Object, section: String, nav: Object, projectStatuses: Object, deliverableStatuses: Object, deliverables: Array });
const waiting = computed(() => props.deliverables.filter((d) => d.status === 'sent'));
const rest = computed(() => props.deliverables.filter((d) => d.status !== 'sent'));
</script>

<template>
    <PortalLayout title="التسليمات" :client="client" :section="section" :nav="nav">
        <h1 class="mb-1 text-2xl font-bold text-navy">التسليمات</h1>
        <p class="mb-6 text-sm text-slate-500">افتح التسليم لمراجعته: ضع ملاحظاتك على أي نقطة في التصميم أو لحظة في الفيديو، ثم اعتمده أو اطلب تعديلاً.</p>
        <template v-if="waiting.length">
            <h2 class="mb-3 font-semibold text-amber-700">بانتظار اعتمادك</h2>
            <DeliverableCards :deliverables="waiting" :statuses="deliverableStatuses" show-project />
        </template>
        <h2 class="mb-3 mt-8 font-semibold text-navy">كل التسليمات</h2>
        <DeliverableCards :deliverables="rest" :statuses="deliverableStatuses" show-project />
    </PortalLayout>
</template>
