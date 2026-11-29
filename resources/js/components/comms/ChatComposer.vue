<script setup>
// Message box: rich text (Enter sends, Shift+Enter new line, @mentions, pasted images) and attached files.
import { ref } from 'vue';
import { Paperclip, SendHorizontal, Loader2, X, FileText } from '@lucide/vue';
import RichEditor from '@/components/RichEditor.vue';
import { uploadAttachment } from '@/lib/upload';
import { json } from '@/lib/http';

const props = defineProps({
    channelId: Number,
    parentId: { type: Number, default: null },
    users: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'اكتب رسالة… (Enter للإرسال، Shift+Enter لسطر جديد)' },
    canUpload: Boolean,
});
const emit = defineEmits(['sent']);
const body = ref(null);
const files = ref([]);
const uploading = ref(0);
const sending = ref(false);
const error = ref('');
const editor = ref(null);
const fileInput = ref(null);

const uploader = (file) => uploadAttachment('channel', props.channelId, file);
async function pick(e) {
    for (const f of Array.from(e.target.files ?? [])) {
        uploading.value++;
        try { files.value.push(await uploader(f)); } catch (err) { error.value = err.message; }
        uploading.value--;
    }
    e.target.value = '';
}
async function send() {
    if (sending.value || uploading.value) return;
    if (!body.value && !files.value.length) return;
    sending.value = true;
    error.value = '';
    try {
        const r = await json('POST', `/chat/${props.channelId}/messages`, { body: body.value, parent_id: props.parentId, attachment_ids: files.value.map((f) => f.id) });
        body.value = null;
        files.value = [];
        editor.value?.clear();
        emit('sent', r.message);
    } catch (err) {
        error.value = err.message;
    }
    sending.value = false;
    editor.value?.focus();
}
defineExpose({ focus: () => editor.value?.focus() });
</script>

<template>
    <div>
        <RichEditor ref="editor" v-model="body" :users="users" :uploader="canUpload ? uploader : null" :placeholder="placeholder" compact enter-sends :toolbar="false" @submit="send" @error="(m) => (error = m)">
            <div v-if="files.length" class="flex flex-wrap gap-1.5 px-3 pb-2">
                <span v-for="(f, i) in files" :key="f.id" class="flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-1 text-xs text-slate-700">
                    <FileText class="size-3.5" /> <span class="max-w-40 truncate">{{ f.name }}</span>
                    <button type="button" class="text-slate-400 hover:text-red-600" @click="files.splice(i, 1)"><X class="size-3" /></button>
                </span>
            </div>
            <div class="flex items-center gap-1 border-t border-slate-100 px-2 py-1">
                <template v-if="canUpload">
                    <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100" title="إرفاق ملف" @click="fileInput?.click()"><Paperclip class="size-4" /></button>
                    <input ref="fileInput" type="file" multiple class="hidden" @change="pick" />
                </template>
                <span v-if="uploading" class="flex items-center gap-1 text-xs text-slate-500"><Loader2 class="size-3.5 animate-spin" /> رفع…</span>
                <span v-if="error" class="truncate text-xs text-red-600">{{ error }}</span>
                <button type="button" class="ms-auto flex items-center gap-1 rounded-lg bg-navy px-3 py-1.5 text-xs font-medium text-white hover:bg-navy-700 disabled:opacity-50"
                    :disabled="sending || uploading > 0" @click="send">
                    <Loader2 v-if="sending" class="size-3.5 animate-spin" /><SendHorizontal v-else class="size-3.5 -scale-x-100" /> إرسال
                </button>
            </div>
        </RichEditor>
    </div>
</template>
