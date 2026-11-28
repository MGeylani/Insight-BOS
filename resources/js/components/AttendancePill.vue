<script setup>
// Quick check-in / check-out in the header, with today's running total (server clock).
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { LogIn, LogOut } from '@lucide/vue';
import { currentPosition } from '@/lib/geo';

const page = usePage();
const a = computed(() => page.props.attendance);
const loadedAt = ref(Date.now());
const now = ref(Date.now());
watch(a, () => (loadedAt.value = Date.now()));
let h;
onMounted(() => (h = setInterval(() => (now.value = Date.now()), 30000)));
onBeforeUnmount(() => clearInterval(h));
const total = computed(() => {
    if (!a.value) return '';
    const min = a.value.today_minutes + (a.value.open ? Math.floor((now.value - loadedAt.value) / 60000) : 0);
    return `${Math.floor(min / 60)}:${String(min % 60).padStart(2, '0')}`;
});
const err = computed(() => page.props.errors?.attendance);
const busy = ref(false);
async function send(url) {
    busy.value = true;
    const geo = await currentPosition();
    router.post(url, geo, { preserveScroll: true, preserveState: true, onFinish: () => (busy.value = false) });
}
</script>

<template>
    <div v-if="a" class="flex items-center gap-2">
        <span v-if="err" class="hidden max-w-56 text-xs text-red-600 md:inline">{{ err }}</span>
        <div v-if="a.open" class="flex items-center gap-2 rounded-xl bg-sky/10 py-1 ps-3 pe-1 text-sm text-[#00729a] ring-1 ring-sky/30" title="حاضر — مجموع اليوم">
            <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-75" /><span class="relative inline-flex size-2 rounded-full bg-emerald-500" /></span>
            <span class="num font-semibold" dir="ltr">{{ total }}</span>
            <button type="button" :disabled="busy" class="flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-xs font-medium text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50" @click="send('/attendance/check-out')"><LogOut class="size-3.5" /> انصراف</button>
        </div>
        <button v-else type="button" :disabled="busy" class="flex items-center gap-1.5 rounded-xl border border-dashed border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:border-brand hover:text-brand" @click="send('/attendance/check-in')">
            <LogIn class="size-4" /> <span class="hidden sm:inline">تسجيل الحضور</span>
        </button>
    </div>
</template>
