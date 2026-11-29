<script setup>
defineProps({ value: { type: Number, default: null } });
</script>

<template>
    <div class="flex items-center gap-3">
        <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
            <div class="h-full rounded-full bg-gradient-to-l from-sky to-brand transition-all" :style="{ width: `${value ?? 0}%` }" />
        </div>
        <span class="num w-10 text-end text-xs font-semibold text-slate-600">{{ value === null ? '—' : `${value}%` }}</span>
    </div>
</template>
