<script setup>
// Shows a link the server just made (flash.link: password link, review link) with a copy button.
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Copy, Check, Link2 } from '@lucide/vue';

defineProps({ hint: String });
const page = usePage();
const link = computed(() => page.props.flash?.link);
const copied = ref(false);
async function copy() {
    try { await navigator.clipboard.writeText(link.value); copied.value = true; setTimeout(() => (copied.value = false), 2000); } catch { /* select it by hand */ }
}
</script>

<template>
    <div v-if="link" class="rounded-2xl border border-sky/40 bg-sky/5 p-4">
        <p class="mb-2 flex items-center gap-1.5 text-sm font-medium text-navy"><Link2 class="size-4" /> الرابط جاهز للإرسال</p>
        <div class="flex gap-2">
            <input :value="link" readonly dir="ltr" class="field-input flex-1 py-1.5 text-xs" @focus="$event.target.select()" />
            <button type="button" class="flex items-center gap-1 rounded-xl bg-navy px-3 text-xs text-white" @click="copy"><Check v-if="copied" class="size-4" /><Copy v-else class="size-4" />{{ copied ? 'نُسخ' : 'نسخ' }}</button>
        </div>
        <p v-if="hint" class="mt-2 text-xs text-slate-500">{{ hint }}</p>
    </div>
</template>
