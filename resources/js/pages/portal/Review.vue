<script setup>
// Public review page (temporary link, no account): the reviewer gives their name once.
import { computed, ref, watch } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import ReviewBoard from '@/components/portal/ReviewBoard.vue';
import DecisionPanel from '@/components/portal/DecisionPanel.vue';
import { formatDate } from '@/lib/format';

const props = defineProps({ deliverable: Object, board: Object, canDecide: Boolean, base: String, client: Object, expires_at: String, deliverableStatuses: Object });
const page = usePage();
const company = computed(() => page.props.company?.name ?? 'Insight Media');
const read = () => { try { return localStorage.getItem('bos.reviewer') ?? ''; } catch { return ''; } };
const name = ref(read());
watch(name, (v) => { try { localStorage.setItem('bos.reviewer', v); } catch { /* private mode */ } });
const nameInput = ref(null);
const askName = () => nameInput.value?.focus();
const src = (id) => `${props.base}/files/${id}`;
const flash = computed(() => page.props.flash?.success);
</script>

<template>
    <Head :title="`${deliverable.title} · ${company}`" />
    <div class="min-h-screen bg-slate-50" dir="rtl">
        <header class="brand-gradient px-4 py-6 text-white sm:px-6">
            <div class="mx-auto flex max-w-6xl items-center gap-4">
                <img src="/images/logo-white.svg" :alt="company" class="h-9" />
                <div class="min-w-0 border-s border-white/25 ps-4">
                    <p class="text-[11px] text-white/70">مراجعة تسليم · {{ client?.name }}</p>
                    <h1 class="truncate text-lg font-bold">{{ deliverable.title }}</h1>
                </div>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
            <p v-if="flash" class="mb-4 rounded-2xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ flash }}</p>
            <div class="card mb-5 flex flex-wrap items-end gap-3 p-4">
                <label class="min-w-56 flex-1">
                    <span class="field-label">اسمك (يظهر مع ملاحظاتك وقرارك)</span>
                    <input ref="nameInput" v-model="name" class="field-input" maxlength="120" placeholder="الاسم الكامل" />
                </label>
                <p class="text-xs text-slate-500">الرابط صالح حتى {{ formatDate(expires_at) }}</p>
            </div>
            <p v-if="deliverable.description" class="mb-4 whitespace-pre-line text-sm text-slate-600">{{ deliverable.description }}</p>
            <DecisionPanel :deliverable="deliverable" :can-decide="canDecide" :base="base" :statuses="deliverableStatuses" :name="name" class="mb-6" @need-name="askName" />
            <ReviewBoard :board="board" :base="base" :src="src" :name="name" @need-name="askName" />
        </main>
        <footer class="pb-8 text-center text-xs text-slate-400">{{ company }}</footer>
    </div>
</template>
