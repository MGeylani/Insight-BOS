<script setup>
import { router } from '@inertiajs/vue3';
import { CheckCheck, Pencil } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import SelfTabs from '@/components/hr/SelfTabs.vue';

defineProps({ text: String, acked_at: String, can_edit: Boolean });
const ack = () => router.post('/privacy/ack', {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="سياسة الخصوصية">
        <PageHeader title="حضوري وإجازاتي" subtitle="ما الذي يسجّله النظام عنك، ولماذا، ومن يطّلع عليه.">
            <template #actions><Btn v-if="can_edit" variant="secondary" href="/hr/settings"><Pencil class="size-4" /> تعديل النص</Btn></template>
        </PageHeader>
        <SelfTabs />
        <div class="card mx-auto max-w-3xl p-8">
            <div class="whitespace-pre-line text-[15px] leading-8 text-slate-700">{{ text }}</div>
            <div class="mt-8 flex items-center justify-between border-t border-slate-100 pt-5">
                <p v-if="acked_at" class="text-sm text-emerald-700">اطّلعت عليها في {{ new Date(acked_at).toLocaleDateString('ar') }}.</p>
                <p v-else class="text-sm text-slate-500">يرجى قراءة السياسة ثم تأكيد الاطلاع.</p>
                <Btn v-if="!acked_at" @click="ack"><CheckCheck class="size-4" /> اطّلعت على السياسة</Btn>
            </div>
        </div>
    </AppLayout>
</template>
