<script setup>
import { computed, ref } from 'vue';
import { Deferred, router, usePage } from '@inertiajs/vue3';
import { Settings2, Eye, EyeOff, ChevronUp, ChevronDown, RotateCcw, Check, Loader2, TriangleAlert } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import Btn from '@/components/Btn.vue';
import WidgetBody from '@/components/dashboard/WidgetBody.vue';
import { useAuth } from '@/lib/auth';

const props = defineProps({ layout: Array });
const page = usePage();
const { user } = useAuth();
const hour = new Date().getHours();
const greeting = hour < 12 ? 'صباح الخير' : 'مساء الخير';
const today = new Date().toLocaleDateString('ar', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

// Customising: reorder and show / hide cards, saved per person.
const editing = ref(false);
const draft = ref([]);
const startEdit = () => { draft.value = props.layout.map((c) => ({ ...c })); editing.value = true; };
const move = (i, dir) => { const j = i + dir; if (j < 0 || j >= draft.value.length) return; const a = draft.value; [a[i], a[j]] = [a[j], a[i]]; };
const saving = ref(false);
function save(reset = false) {
    saving.value = true;
    router.put('/dashboard/layout', reset ? { order: [], hidden: [], reset: true } : { order: draft.value.map((c) => c.key), hidden: draft.value.filter((c) => c.hidden).map((c) => c.key) }, {
        preserveScroll: true,
        onFinish: () => { saving.value = false; editing.value = false; },
    });
}
const visible = computed(() => props.layout.filter((c) => !c.hidden));
const groups = { personal: 'لي', management: 'للإدارة' };
</script>

<template>
    <AppLayout title="لوحة القيادة">
        <section class="brand-gradient relative mb-6 overflow-hidden rounded-3xl px-8 py-7 text-white">
            <img src="/images/logo-mark.svg" alt="" class="absolute -start-10 -bottom-16 w-64 opacity-10 brightness-0 invert" />
            <div class="relative flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm text-sky">{{ greeting }}</p>
                    <h1 class="mt-1 text-2xl font-bold sm:text-3xl">{{ user?.name }}</h1>
                    <p class="mt-1 text-sm text-white/70">{{ today }}</p>
                </div>
                <button v-if="!editing" class="flex items-center gap-1.5 rounded-xl bg-white/10 px-3 py-2 text-sm hover:bg-white/20" @click="startEdit"><Settings2 class="size-4" /> تخصيص اللوحة</button>
            </div>
        </section>

        <!-- Customise -->
        <div v-if="editing" class="card mb-6 p-5">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div><p class="font-semibold text-navy">تخصيص لوحتي</p><p class="text-xs text-slate-500">رتّب البطاقات وأظهر ما يهمك وأخفِ الباقي. تظهر لك فقط البطاقات التي تسمح بها صلاحياتك.</p></div>
                <div class="flex gap-2">
                    <Btn size="sm" variant="ghost" @click="save(true)"><RotateCcw class="size-3.5" /> الافتراضي</Btn>
                    <Btn size="sm" variant="secondary" @click="editing = false">إلغاء</Btn>
                    <Btn size="sm" :loading="saving" @click="save()"><Check class="size-3.5" /> حفظ</Btn>
                </div>
            </div>
            <ul class="divide-y divide-slate-100">
                <li v-for="(c, i) in draft" :key="c.key" class="flex items-center gap-3 py-2 text-sm" :class="c.hidden ? 'opacity-50' : ''">
                    <span class="flex flex-col">
                        <button class="text-slate-400 hover:text-navy disabled:opacity-30" :disabled="i === 0" @click="move(i, -1)"><ChevronUp class="size-4" /></button>
                        <button class="text-slate-400 hover:text-navy disabled:opacity-30" :disabled="i === draft.length - 1" @click="move(i, 1)"><ChevronDown class="size-4" /></button>
                    </span>
                    <span class="flex-1">{{ c.label }} <span class="text-xs text-slate-400">· {{ groups[c.group] }}</span></span>
                    <button class="flex items-center gap-1 rounded-lg px-2 py-1 text-xs hover:bg-slate-100" @click="c.hidden = !c.hidden">
                        <component :is="c.hidden ? EyeOff : Eye" class="size-4" /> {{ c.hidden ? 'مخفية' : 'ظاهرة' }}
                    </button>
                </li>
            </ul>
        </div>

        <div class="grid grid-flow-row-dense gap-5 lg:grid-cols-3">
            <section v-for="c in visible" :key="c.key" class="card p-5" :class="c.size === 2 ? 'lg:col-span-2' : ''">
                <h2 class="mb-3 font-semibold text-navy">{{ c.label }}</h2>
                <Deferred :data="'w_' + c.key">
                    <template #fallback>
                        <div class="space-y-2"><div class="h-4 w-2/3 animate-pulse rounded bg-slate-100" /><div class="h-4 w-1/2 animate-pulse rounded bg-slate-100" /><div class="h-4 w-3/4 animate-pulse rounded bg-slate-100" /></div>
                    </template>
                    <WidgetBody v-if="page.props['w_' + c.key]" :k="c.key" :d="page.props['w_' + c.key]" />
                    <p v-else class="flex items-center gap-2 text-sm text-slate-500"><TriangleAlert class="size-4 text-amber-500" /> تعذّر تحميل هذه البطاقة.</p>
                </Deferred>
            </section>
        </div>
        <p v-if="!visible.length" class="card p-8 text-center text-sm text-slate-500">كل البطاقات مخفية. اضغط «تخصيص اللوحة» لإظهار ما تريد.</p>
    </AppLayout>
</template>
