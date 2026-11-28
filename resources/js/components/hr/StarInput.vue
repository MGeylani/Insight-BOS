<script setup>
import { Star } from '@lucide/vue';
const model = defineModel({ type: Number, default: null });
defineProps({ readonly: Boolean, size: { type: String, default: 'size-5' } });
</script>

<template>
    <span class="inline-flex items-center gap-0.5" dir="ltr">
        <button v-for="n in 5" :key="n" type="button" :disabled="readonly" class="disabled:cursor-default" @click="model = model === n ? null : n">
            <Star :class="[size, n <= (model ?? 0) ? 'fill-amber-400 text-amber-400' : 'text-slate-300']" />
        </button>
    </span>
</template>
