<script setup>
// One chat message: author, text, files, reactions, thread link and hover actions.
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { MessageSquareReply, SmilePlus, Pencil, Trash2, ListPlus, Link2, FileText, ExternalLink, Check, X } from '@lucide/vue';
import Avatar from '@/components/Avatar.vue';
import RichView from '@/components/RichView.vue';
import RichEditor from '@/components/RichEditor.vue';
import Dropdown from '@/components/Dropdown.vue';
import { json } from '@/lib/http';

const props = defineProps({
    message: Object,
    compact: Boolean, // same author, a few minutes after the previous message
    reactions: Array,
    users: Array,
    canPost: Boolean,
    canTask: Boolean,
    inThread: Boolean,
    highlight: Boolean,
});
const emit = defineEmits(['update', 'thread', 'task']);
const editing = ref(false);
const draft = ref(null);
const busy = ref(false);
const error = ref('');

const time = computed(() => new Date(props.message.created_at).toLocaleTimeString('ar', { hour: 'numeric', minute: '2-digit' }));
const fullTime = computed(() => new Date(props.message.created_at).toLocaleString('ar'));
const size = (b) => (b > 1048576 ? (b / 1048576).toFixed(1) + ' م.ب' : Math.max(1, Math.round(b / 1024)) + ' ك.ب');

async function call(method, url, body) {
    busy.value = true;
    error.value = '';
    try {
        const r = await json(method, url, body);
        emit('update', r.message);
        return true;
    } catch (e) {
        error.value = e.message;
        return false;
    } finally {
        busy.value = false;
    }
}
const react = (emoji) => call('POST', `/chat/messages/${props.message.id}/react`, { emoji });
const startEdit = () => { draft.value = props.message.body; editing.value = true; };
async function saveEdit() { if (await call('PATCH', `/chat/messages/${props.message.id}`, { body: draft.value })) editing.value = false; }
const remove = () => { if (confirm('حذف هذه الرسالة؟')) call('DELETE', `/chat/messages/${props.message.id}`); };
function copyLink() {
    const m = props.message;
    const url = `${location.origin}/chat/${location.pathname.split('/')[2]}?m=${m.id}` + (m.parent_id ? `&thread=${m.parent_id}` : '');
    navigator.clipboard?.writeText(url);
}
</script>

<template>
    <div :id="`msg-${message.id}`" class="group relative flex gap-3 rounded-lg px-3 transition-colors hover:bg-slate-50"
        :class="[compact ? 'py-0.5' : 'pt-2.5 pb-1', highlight ? 'bg-sand/40 hover:bg-sand/40' : '']">
        <div class="w-9 shrink-0">
            <Avatar v-if="!compact" :name="message.user?.name ?? '؟'" size="size-9 text-xs" />
            <span v-else class="num invisible block pt-1 text-center text-[10px] text-slate-400 group-hover:visible" :title="fullTime">{{ time }}</span>
        </div>
        <div class="min-w-0 flex-1">
            <div v-if="!compact" class="flex items-baseline gap-2">
                <span class="text-sm font-semibold text-slate-800">{{ message.user?.name ?? 'مستخدم محذوف' }}</span>
                <span class="num text-[11px] text-slate-400" :title="fullTime">{{ time }}</span>
            </div>

            <p v-if="message.deleted" class="text-sm italic text-slate-400">حُذفت هذه الرسالة.</p>
            <template v-else-if="editing">
                <RichEditor v-model="draft" :users="users" compact enter-sends :toolbar="false" @submit="saveEdit" />
                <div class="mt-1 flex items-center gap-2 text-xs">
                    <button class="flex items-center gap-1 text-brand hover:underline" :disabled="busy" @click="saveEdit"><Check class="size-3.5" /> حفظ</button>
                    <button class="flex items-center gap-1 text-slate-500 hover:underline" @click="editing = false"><X class="size-3.5" /> إلغاء</button>
                </div>
            </template>
            <template v-else>
                <div v-if="message.body" class="chat-body text-sm text-slate-700">
                    <RichView :doc="message.body" />
                </div>
                <span v-if="message.edited" class="text-[11px] text-slate-400">(معدّلة)</span>
            </template>

            <div v-if="message.files.length" class="mt-1.5 flex flex-wrap gap-2">
                <template v-for="f in message.files" :key="f.id">
                    <a v-if="f.image" :href="f.open" target="_blank" class="block overflow-hidden rounded-lg border border-slate-200">
                        <img :src="f.src" :alt="f.name" class="max-h-48 max-w-xs object-cover" loading="lazy" />
                    </a>
                    <a v-else :href="f.open" target="_blank" class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm hover:border-brand">
                        <FileText class="size-5 text-brand" />
                        <span class="min-w-0"><span class="block max-w-56 truncate font-medium text-slate-700">{{ f.name }}</span><span class="num block text-[11px] text-slate-400">{{ f.status === 'uploaded' ? size(f.size) : 'قيد الرفع…' }}</span></span>
                        <ExternalLink class="size-3.5 text-slate-400" />
                    </a>
                </template>
            </div>

            <Link v-if="message.task" :href="`/tasks/${message.task.id}`" class="mt-1.5 inline-flex items-center gap-1.5 rounded-lg bg-brand/10 px-2 py-1 text-xs text-navy hover:bg-brand/15">
                <ListPlus class="size-3.5" /> <span class="num font-semibold">{{ message.task.code }}</span> {{ message.task.title }}
            </Link>

            <div v-if="message.reactions.length" class="mt-1 flex flex-wrap gap-1">
                <button v-for="r in message.reactions" :key="r.emoji" type="button" class="flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs"
                    :class="r.mine ? 'border-brand/40 bg-brand/10 text-navy' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'"
                    :title="r.names.join('، ')" :disabled="!canPost || busy" @click="react(r.emoji)">
                    <span>{{ r.emoji }}</span><span class="num">{{ r.count }}</span>
                </button>
            </div>

            <button v-if="!inThread && message.reply_count" type="button" class="mt-1 flex items-center gap-1.5 text-xs font-medium text-brand hover:underline" @click="emit('thread', message)">
                <MessageSquareReply class="size-3.5" /> <span class="num">{{ message.reply_count }}</span> {{ message.reply_count === 1 ? 'رد' : 'ردود' }}
            </button>
            <p v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>
        </div>

        <!-- Hover actions -->
        <div v-if="!message.deleted && !editing" class="absolute -top-3 end-3 hidden items-center gap-0.5 rounded-lg border border-slate-200 bg-white p-0.5 shadow-sm group-hover:flex">
            <Dropdown v-if="canPost" width="w-auto" panel-class="flex gap-0.5 p-1">
                <template #trigger><button type="button" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" title="تفاعل"><SmilePlus class="size-4" /></button></template>
                <template #default="{ close }">
                    <button v-for="e in reactions" :key="e" type="button" class="rounded-md p-1 text-lg leading-none hover:bg-slate-100" @click="react(e); close()">{{ e }}</button>
                </template>
            </Dropdown>
            <button v-if="!inThread && canPost" type="button" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" title="رد في نقاش" @click="emit('thread', message)"><MessageSquareReply class="size-4" /></button>
            <button v-if="canTask && !message.task" type="button" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" title="تحويل إلى مهمة" @click="emit('task', message)"><ListPlus class="size-4" /></button>
            <button type="button" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" title="نسخ رابط الرسالة" @click="copyLink"><Link2 class="size-4" /></button>
            <button v-if="message.can_edit && message.body" type="button" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" title="تعديل" @click="startEdit"><Pencil class="size-4" /></button>
            <button v-if="message.can_delete" type="button" class="rounded-md p-1 text-slate-500 hover:bg-red-50 hover:text-red-600" title="حذف" @click="remove"><Trash2 class="size-4" /></button>
        </div>
    </div>
</template>
