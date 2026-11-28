<script setup>
// QR image for an asset tag. Encodes the full URL, so any phone camera opens the asset page.
import { ref, watchEffect } from 'vue';
import QRCode from 'qrcode';

const props = defineProps({ tag: String, size: { type: Number, default: 160 } });
const src = ref('');
const url = (tag) => `${window.location.origin}/assets/tag/${encodeURIComponent(tag)}`;
watchEffect(async () => {
    src.value = props.tag ? await QRCode.toDataURL(url(props.tag), { width: props.size * 2, margin: 1, color: { dark: '#00027C', light: '#ffffff' } }) : '';
});
defineExpose({ src, url });
</script>

<template>
    <img v-if="src" :src="src" :width="size" :height="size" :alt="`QR ${tag}`" />
</template>
