<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Hash, Lock, Plus, Search, Users, X, BellOff, Bell, Archive, LogOut, Pencil, Building2, Briefcase, Megaphone, Compass, MessageCircle, Loader2, ShieldCheck, ArrowDown } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/Avatar.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Btn from '@/components/Btn.vue';
import Dropdown from '@/components/Dropdown.vue';
import PeoplePicker from '@/components/tasks/PeoplePicker.vue';
import ChatMessage from '@/components/comms/ChatMessage.vue';
import ChatComposer from '@/components/comms/ChatComposer.vue';
import { json } from '@/lib/http';
import { live } from '@/lib/live';
import { useAuth } from '@/lib/auth';
import { adaptivePoll } from '@/lib/adaptivePoll';

const props = defineProps({
    channel: Object, messages: Array, hasMore: Boolean, lastRead: Number, focus: Number, thread: Number,
    sidebar: Array, browse: Array, people: Array, reactions: Array, upload: Object, canTask: Boolean, now: String,
});
const { user } = useAuth();

// ------------------------------------------------------------ state
const list = ref([...props.messages]);
const more = ref(props.hasMore);
const unread = ref(Object.fromEntries(props.sidebar.map((c) => [c.id, c.unread])));
const scroller = ref(null);
const composer = ref(null);
const atBottom = ref(true);
const fresh = ref(0); // new messages that arrived while scrolled up
const newMarker = ref(props.lastRead); // "new messages" divider

const icons = { general: Megaphone, public: Hash, private: Lock, department: Building2, project: Briefcase };
const channels = computed(() => props.sidebar.filter((c) => c.type !== 'dm'));
const dms = computed(() => props.sidebar.filter((c) => c.type === 'dm'));
const mentionUsers = computed(() => (['general', 'public'].includes(props.channel.type) ? props.people : props.channel.members));
const canUpload = computed(() => props.upload?.connected && props.channel.can_post);

const maxId = () => Math.max(0, ...list.value.map((m) => m.id), ...replies.value.map((m) => m.id));

// Group consecutive messages of one person (within 5 minutes) and add day separators.
const rows = computed(() => {
    const out = [];
    let prev = null;
    let day = null;
    let marked = false;
    for (const m of list.value) {
        const d = new Date(m.created_at);
        const key = d.toDateString();
        if (key !== day) { out.push({ type: 'day', key: 'd' + key, label: d.toLocaleDateString('ar', { weekday: 'long', day: 'numeric', month: 'long' }) }); day = key; prev = null; }
        if (!marked && newMarker.value && m.id > newMarker.value && m.user?.id !== user.value.id) { out.push({ type: 'new', key: 'new' }); marked = true; prev = null; }
        const compact = prev && prev.user?.id === m.user?.id && !prev.deleted && d - new Date(prev.created_at) < 5 * 60000;
        out.push({ type: 'msg', key: m.id, m, compact });
        prev = m;
    }
    return out;
});

// ------------------------------------------------------------ scrolling
const onScroll = () => {
    const el = scroller.value;
    if (!el) return;
    atBottom.value = el.scrollHeight - el.scrollTop - el.clientHeight < 80;
    if (atBottom.value) fresh.value = 0;
};
const toBottom = (smooth = false) => nextTick(() => {
    const el = scroller.value;
    if (el) el.scrollTo({ top: el.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
    fresh.value = 0;
});
const highlightId = ref(props.focus);
function scrollToMessage(id) {
    nextTick(() => {
        const el = document.getElementById(`msg-${id}`);
        if (el) { el.scrollIntoView({ block: 'center' }); highlightId.value = id; setTimeout(() => (highlightId.value = null), 4000); }
    });
}

const loadingOlder = ref(false);
async function older() {
    if (loadingOlder.value || !list.value.length) return;
    loadingOlder.value = true;
    const el = scroller.value;
    const h = el.scrollHeight;
    try {
        const r = await json('GET', `/chat/${props.channel.id}/older?before=${list.value[0].id}`);
        list.value = [...r.messages, ...list.value];
        more.value = r.has_more;
        await nextTick();
        el.scrollTop = el.scrollHeight - h;
    } catch { /* offline */ }
    loadingOlder.value = false;
}

// ------------------------------------------------------------ merging (send, poll, edits)
function upsert(m) {
    if (m.parent_id) {
        if (threadRoot.value?.id === m.parent_id) {
            const i = replies.value.findIndex((x) => x.id === m.id);
            i >= 0 ? (replies.value[i] = m) : replies.value.push(m);
        }
        return;
    }
    const i = list.value.findIndex((x) => x.id === m.id);
    if (i >= 0) { list.value[i] = m; if (threadRoot.value?.id === m.id) threadRoot.value = m; return; }
    if (list.value.length && m.id < list.value[0].id) return; // older than what is loaded
    list.value.push(m);
    if (m.user?.id === user.value.id || atBottom.value) toBottom(true);
    else fresh.value++;
}
const sent = (m) => { newMarker.value = null; upsert(m); toBottom(true); poller?.activity(); };

let since = props.now;
// 4 s while the conversation is moving, slowing to 10 then 20 s when it is quiet (lib/adaptivePoll.js).
async function poll() {
    const r = await json('GET', `/chat/${props.channel.id}/poll?after=${maxId()}&since=${encodeURIComponent(since)}&read=${atBottom.value ? 1 : 0}`);
    since = r.now;
    r.messages.forEach(upsert);
    unread.value = { ...Object.fromEntries(Object.keys(unread.value).map((k) => [k, 0])), ...r.unread };
    live.chat_unread = r.total;
    return r.messages.length;
}
const poller = adaptivePoll(poll);
const wake = () => poller.activity();

// ------------------------------------------------------------ thread panel
const threadRoot = ref(null);
const replies = ref([]);
const threadLoading = ref(false);
const threadComposer = ref(null);
async function openThread(m, focusId = null) {
    threadRoot.value = m;
    replies.value = [];
    threadLoading.value = true;
    try {
        const r = await json('GET', `/chat/messages/${m.id}/thread`);
        threadRoot.value = r.root;
        replies.value = r.replies;
        await nextTick();
        if (focusId) scrollToMessage(focusId);
        else threadComposer.value?.focus();
    } catch { threadRoot.value = null; }
    threadLoading.value = false;
}
const threadSent = (m) => { upsert(m); if (threadRoot.value) threadRoot.value = { ...threadRoot.value, reply_count: threadRoot.value.reply_count + 1 }; const i = list.value.findIndex((x) => x.id === m.parent_id); if (i >= 0) list.value[i] = { ...list.value[i], reply_count: list.value[i].reply_count + 1 }; };

// ------------------------------------------------------------ search
const q = ref('');
const results = ref(null);
let searchT;
watch(q, (v) => {
    clearTimeout(searchT);
    if (v.trim().length < 2) { results.value = null; return; }
    searchT = setTimeout(async () => { try { results.value = (await json('GET', `/chat/search?q=${encodeURIComponent(v.trim())}`)).results; } catch { results.value = []; } }, 300);
});
const openResult = (r) => { q.value = ''; router.visit(`/chat/${r.channel_id}?m=${r.id}` + (r.parent_id ? `&thread=${r.parent_id}` : '')); };

// ------------------------------------------------------------ dialogs
const mobileNav = ref(false);
const newChannel = ref(false);
const channelForm = useForm({ name: '', type: 'public', topic: '', members: [] });
const createChannel = () => channelForm.post('/chat/channels', { onSuccess: () => { newChannel.value = false; channelForm.reset(); } });

const newDm = ref(false);
const dmQ = ref('');
const dmPeople = computed(() => props.people.filter((p) => !dmQ.value || p.name.includes(dmQ.value)));
const startDm = (p) => { newDm.value = false; router.post(`/chat/dm/${p.id}`); };

const browsing = ref(false);
const join = (c) => router.post(`/chat/${c.id}/join`);

const membersOpen = ref(false);
const addIds = ref([]);
const nonMembers = computed(() => props.people.filter((p) => !props.channel.members.some((m) => m.id === p.id)));
const addMembers = () => router.post(`/chat/${props.channel.id}/members`, { ids: addIds.value }, { preserveScroll: true, onSuccess: () => (addIds.value = []) });
const removeMember = (m) => { if (confirm(`إزالة ${m.name} من القناة؟`)) router.delete(`/chat/${props.channel.id}/members/${m.id}`, { preserveScroll: true }); };
const toggleAdmin = (m) => router.post(`/chat/${props.channel.id}/members/${m.id}/admin`, {}, { preserveScroll: true });

const editOpen = ref(false);
const editForm = useForm({ name: props.channel.name, topic: props.channel.topic ?? '' });
const saveChannel = () => editForm.put(`/chat/${props.channel.id}`, { preserveScroll: true, onSuccess: () => (editOpen.value = false) });
const toggleMute = () => router.post(`/chat/${props.channel.id}/mute`, { muted: !props.channel.muted }, { preserveScroll: true });
const archive = () => { if (props.channel.archived || confirm('أرشفة القناة؟ تبقى الرسائل للقراءة ولا يمكن الكتابة فيها.')) router.post(`/chat/${props.channel.id}/archive`, {}, { preserveScroll: true }); };
const leave = () => { if (confirm('مغادرة القناة؟')) router.post(`/chat/${props.channel.id}/leave`); };

const taskOpen = ref(false);
const taskLists = ref([]);
const taskForm = useForm({ title: '', task_list_id: null });
let taskMessage = null;
async function toTask(m) {
    taskMessage = m;
    taskForm.clearErrors();
    taskForm.title = (document.getElementById(`msg-${m.id}`)?.querySelector('.chat-body')?.innerText ?? '').trim().split('\n')[0].slice(0, 120);
    taskOpen.value = true;
    if (!taskLists.value.length) {
        try { taskLists.value = (await json('GET', '/chat/task-lists')).lists; } catch { taskLists.value = []; }
    }
    const pid = props.channel.project?.id;
    taskForm.task_list_id = (pid && taskLists.value.find((l) => l.project_id === pid)?.id) ?? taskLists.value[0]?.id ?? null;
}
const saveTask = () => taskForm.post(`/chat/messages/${taskMessage.id}/task`);

// ------------------------------------------------------------ lifecycle
// The chat fills the window below the header (and any banner above it).
const frame = ref(null);
const frameH = ref('calc(100dvh - 7rem)');
const fit = () => { const top = frame.value?.getBoundingClientRect().top + window.scrollY; if (top) frameH.value = `${Math.max(420, window.innerHeight - top - 12)}px`; };
onMounted(() => {
    fit();
    window.addEventListener('resize', fit);
    if (props.focus) scrollToMessage(props.focus);
    else toBottom();
    if (props.thread) openThread(list.value.find((m) => m.id === props.thread) ?? { id: props.thread }, props.focus);
    poller.start();
    // Typing or clicking in the chat brings polling back to full speed.
    frame.value?.addEventListener('keydown', wake);
    frame.value?.addEventListener('pointerdown', wake);
    live.chat_unread = null;
});
onBeforeUnmount(() => {
    window.removeEventListener('resize', fit);
    poller.stop();
    frame.value?.removeEventListener('keydown', wake);
    frame.value?.removeEventListener('pointerdown', wake);
});
</script>

<template>
    <AppLayout :title="channel.name" wide>
        <div ref="frame" class="card -mx-2 -my-4 flex overflow-hidden sm:-mx-4" :style="{ height: frameH }">
            <!-- Channels -->
            <aside class="hidden w-64 shrink-0 flex-col border-e border-slate-100 bg-slate-50/60 md:flex">
                <div class="relative p-3">
                    <Search class="absolute start-5 top-5 size-4 text-slate-400" />
                    <input v-model="q" class="field-input py-1.5 ps-8 text-sm" placeholder="بحث في الرسائل…" />
                    <div v-if="results" class="card absolute inset-x-3 top-12 z-20 max-h-96 overflow-y-auto p-1 shadow-xl">
                        <p v-if="!results.length" class="p-3 text-center text-xs text-slate-500">لا نتائج.</p>
                        <button v-for="r in results" :key="r.id" type="button" class="block w-full rounded-lg px-2.5 py-2 text-start hover:bg-slate-50" @click="openResult(r)">
                            <span class="flex items-center justify-between text-[11px] text-slate-400"><span>{{ r.channel_type === 'dm' ? r.channel : '#' + r.channel }} · {{ r.user }}</span><span>{{ new Date(r.created_at).toLocaleDateString('ar') }}</span></span>
                            <span class="line-clamp-2 text-sm text-slate-700">{{ r.text }}</span>
                        </button>
                    </div>
                </div>
                <nav class="flex-1 overflow-y-auto px-2 pb-3 text-sm">
                    <div class="mb-1 flex items-center justify-between px-2 pt-1 text-[11px] font-semibold text-slate-400">
                        <span>القنوات</span>
                        <span class="flex gap-0.5">
                            <button class="rounded p-0.5 hover:bg-slate-200 hover:text-navy" title="تصفح القنوات العامة" @click="browsing = true"><Compass class="size-3.5" /></button>
                            <button class="rounded p-0.5 hover:bg-slate-200 hover:text-navy" title="قناة جديدة" @click="newChannel = true"><Plus class="size-3.5" /></button>
                        </span>
                    </div>
                    <Link v-for="c in channels" :key="c.id" :href="`/chat/${c.id}`" class="flex items-center gap-2 rounded-lg px-2 py-1.5"
                        :class="[c.id === channel.id ? 'bg-navy text-white' : unread[c.id] && !c.muted ? 'font-semibold text-slate-900 hover:bg-slate-100' : 'text-slate-600 hover:bg-slate-100', c.archived ? 'opacity-50' : '']">
                        <component :is="icons[c.type]" class="size-4 shrink-0 opacity-70" />
                        <span class="flex-1 truncate">{{ c.name }}</span>
                        <BellOff v-if="c.muted" class="size-3 opacity-60" />
                        <span v-if="c.mention && c.id !== channel.id" class="rounded-full bg-red-500 px-1.5 text-[10px] font-bold text-white">@</span>
                        <span v-else-if="unread[c.id] && c.id !== channel.id" class="num rounded-full px-1.5 text-[10px] font-bold" :class="c.muted ? 'bg-slate-200 text-slate-600' : 'bg-red-500 text-white'">{{ unread[c.id] }}</span>
                    </Link>

                    <div class="mb-1 mt-4 flex items-center justify-between px-2 text-[11px] font-semibold text-slate-400">
                        <span>الرسائل الخاصة</span>
                        <button class="rounded p-0.5 hover:bg-slate-200 hover:text-navy" title="رسالة خاصة جديدة" @click="newDm = true"><Plus class="size-3.5" /></button>
                    </div>
                    <Link v-for="c in dms" :key="c.id" :href="`/chat/${c.id}`" class="flex items-center gap-2 rounded-lg px-2 py-1.5"
                        :class="c.id === channel.id ? 'bg-navy text-white' : unread[c.id] ? 'font-semibold text-slate-900 hover:bg-slate-100' : 'text-slate-600 hover:bg-slate-100'">
                        <span class="relative"><Avatar :name="c.name" /><span v-if="c.online" class="absolute -bottom-0.5 -end-0.5 size-2 rounded-full bg-emerald-500 ring-2 ring-white" /></span>
                        <span class="flex-1 truncate">{{ c.name }}</span>
                        <span v-if="unread[c.id] && c.id !== channel.id" class="num rounded-full bg-red-500 px-1.5 text-[10px] font-bold text-white">{{ unread[c.id] }}</span>
                    </Link>
                    <p v-if="!dms.length" class="px-2 py-1 text-xs text-slate-400">لا رسائل خاصة بعد.</p>
                </nav>
            </aside>

            <!-- Conversation -->
            <section class="flex min-w-0 flex-1 flex-col">
                <header class="flex items-center gap-3 border-b border-slate-100 px-4 py-2.5">
                    <button class="relative rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 md:hidden" title="القنوات" @click="mobileNav = true">
                        <MessageCircle class="size-5" /><span v-if="Object.entries(unread).some(([id, n]) => n && +id !== channel.id)" class="absolute end-1 top-1 size-2 rounded-full bg-red-500" />
                    </button>
                    <component :is="channel.type === 'dm' ? MessageCircle : icons[channel.type]" class="size-5 text-brand" />
                    <div class="min-w-0 flex-1">
                        <h1 class="truncate font-semibold text-navy">{{ channel.name }} <span v-if="channel.archived" class="ms-1 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-normal text-slate-500">مؤرشفة</span></h1>
                        <p class="truncate text-xs text-slate-500">
                            {{ channel.type_label }}<template v-if="channel.topic"> · {{ channel.topic }}</template>
                            <template v-if="channel.project"> · <Link :href="`/projects/${channel.project.id}`" class="text-brand hover:underline">فتح المشروع</Link></template>
                        </p>
                    </div>
                    <button v-if="channel.type !== 'dm'" class="flex items-center gap-1 rounded-lg px-2 py-1 text-xs text-slate-600 hover:bg-slate-100" @click="membersOpen = true">
                        <Users class="size-4" /> <span class="num">{{ channel.members.length }}</span>
                    </button>
                    <Dropdown v-if="channel.is_member" align="end">
                        <template #trigger><button class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" title="خيارات القناة"><Pencil class="size-4" /></button></template>
                        <template #default="{ close }">
                            <button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-50" @click="toggleMute(); close()"><component :is="channel.muted ? Bell : BellOff" class="size-4" /> {{ channel.muted ? 'إلغاء الكتم' : 'كتم القناة' }}</button>
                            <button v-if="channel.can_manage" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-50" @click="editOpen = true; close()"><Pencil class="size-4" /> الاسم والوصف</button>
                            <button v-if="channel.can_manage" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-50" @click="archive(); close()"><Archive class="size-4" /> {{ channel.archived ? 'استعادة القناة' : 'أرشفة القناة' }}</button>
                            <button v-if="channel.can_leave" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-600 hover:bg-red-50" @click="leave(); close()"><LogOut class="size-4" /> مغادرة القناة</button>
                        </template>
                    </Dropdown>
                </header>

                <div ref="scroller" class="relative flex-1 overflow-y-auto py-3" @scroll="onScroll">
                    <div v-if="more" class="mb-2 text-center">
                        <button class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-xs text-slate-600 hover:bg-slate-200" :disabled="loadingOlder" @click="older">
                            <Loader2 v-if="loadingOlder" class="size-3.5 animate-spin" /> عرض الرسائل الأقدم
                        </button>
                    </div>
                    <div v-else class="px-6 pb-4 pt-6">
                        <p class="text-lg font-semibold text-navy">{{ channel.type === 'dm' ? channel.name : '#' + channel.name }}</p>
                        <p class="text-sm text-slate-500">بداية {{ channel.type === 'dm' ? 'المحادثة' : 'القناة' }}. {{ channel.topic }}</p>
                    </div>
                    <template v-for="r in rows" :key="r.key">
                        <div v-if="r.type === 'day'" class="my-3 flex items-center gap-3 px-4 text-[11px] font-medium text-slate-400"><span class="h-px flex-1 bg-slate-100" />{{ r.label }}<span class="h-px flex-1 bg-slate-100" /></div>
                        <div v-else-if="r.type === 'new'" class="my-2 flex items-center gap-3 px-4 text-[11px] font-semibold text-red-500"><span class="h-px flex-1 bg-red-200" />رسائل جديدة<span class="h-px flex-1 bg-red-200" /></div>
                        <ChatMessage v-else :message="r.m" :compact="r.compact" :reactions="reactions" :users="mentionUsers" :can-post="channel.can_post" :can-task="canTask"
                            :highlight="highlightId === r.m.id" @update="upsert" @thread="openThread" @task="toTask" />
                    </template>
                    <button v-if="fresh" class="sticky bottom-2 mx-auto flex items-center gap-1 rounded-full bg-navy px-3 py-1.5 text-xs text-white shadow-lg" @click="toBottom(true)">
                        <ArrowDown class="size-3.5" /> <span class="num">{{ fresh }}</span> رسائل جديدة
                    </button>
                </div>

                <div class="border-t border-slate-100 p-3">
                    <ChatComposer v-if="channel.can_post" ref="composer" :channel-id="channel.id" :users="mentionUsers" :can-upload="canUpload"
                        :placeholder="`رسالة إلى ${channel.type === 'dm' ? channel.name : '#' + channel.name}… (Enter للإرسال)`" @sent="sent" />
                    <p v-else class="rounded-xl bg-slate-50 p-3 text-center text-sm text-slate-500">{{ channel.archived ? 'القناة مؤرشفة؛ الرسائل للقراءة فقط.' : 'لا يمكنك الكتابة هنا.' }}</p>
                </div>
            </section>

            <!-- Thread -->
            <aside v-if="threadRoot" class="flex w-full max-w-sm shrink-0 flex-col border-s border-slate-100 max-lg:absolute max-lg:inset-y-0 max-lg:end-0 max-lg:z-20 max-lg:bg-white">
                <header class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                    <p class="font-semibold text-navy">النقاش</p>
                    <button class="rounded-lg p-1 text-slate-500 hover:bg-slate-100" @click="threadRoot = null"><X class="size-4" /></button>
                </header>
                <div class="flex-1 overflow-y-auto py-2">
                    <ChatMessage v-if="threadRoot.created_at" :message="threadRoot" :reactions="reactions" :users="mentionUsers" :can-post="channel.can_post" :can-task="canTask" in-thread @update="upsert" @task="toTask" />
                    <div class="my-2 flex items-center gap-3 px-4 text-[11px] text-slate-400"><span class="h-px flex-1 bg-slate-100" /><span class="num">{{ replies.length }}</span> ردود<span class="h-px flex-1 bg-slate-100" /></div>
                    <Loader2 v-if="threadLoading" class="mx-auto size-5 animate-spin text-slate-400" />
                    <ChatMessage v-for="m in replies" :key="m.id" :message="m" :reactions="reactions" :users="mentionUsers" :can-post="channel.can_post" :can-task="canTask"
                        :highlight="highlightId === m.id" in-thread @update="upsert" @task="toTask" />
                </div>
                <div v-if="channel.can_post && threadRoot.created_at" class="border-t border-slate-100 p-3">
                    <ChatComposer ref="threadComposer" :channel-id="channel.id" :parent-id="threadRoot.id" :users="mentionUsers" :can-upload="canUpload" placeholder="رد في النقاش…" @sent="threadSent" />
                </div>
            </aside>
        </div>

        <!-- Mobile: channel switcher -->
        <Modal v-model="mobileNav" title="المحادثات">
            <div class="space-y-0.5">
                <Link v-for="c in sidebar" :key="c.id" :href="`/chat/${c.id}`" class="flex items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-slate-50" :class="c.id === channel.id ? 'bg-navy-50 font-semibold' : ''">
                    <component :is="c.type === 'dm' ? MessageCircle : icons[c.type]" class="size-4 text-slate-400" />
                    <span class="flex-1 truncate">{{ c.name }}</span>
                    <span v-if="unread[c.id] && c.id !== channel.id" class="num rounded-full bg-red-500 px-1.5 text-[10px] font-bold text-white">{{ unread[c.id] }}</span>
                </Link>
            </div>
            <div class="mt-3 flex gap-2">
                <Btn size="sm" variant="secondary" @click="mobileNav = false; newDm = true">رسالة خاصة</Btn>
                <Btn size="sm" variant="secondary" @click="mobileNav = false; newChannel = true">قناة جديدة</Btn>
                <Btn size="sm" variant="secondary" @click="mobileNav = false; browsing = true">تصفح القنوات</Btn>
            </div>
        </Modal>

        <!-- New channel -->
        <Modal v-model="newChannel" title="قناة جديدة">
            <div class="space-y-4">
                <Field label="الاسم" id="ch-n" :error="channelForm.errors.name" required><input id="ch-n" v-model="channelForm.name" class="field-input" maxlength="80" /></Field>
                <Field label="النوع" id="ch-t">
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border p-3 text-sm" :class="channelForm.type === 'public' ? 'border-brand bg-brand/5' : 'border-slate-200'">
                            <input v-model="channelForm.type" type="radio" value="public" class="mt-1" /><span><Hash class="inline size-4" /> عامة<br /><span class="text-xs text-slate-500">يراها وينضم إليها كل الفريق</span></span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border p-3 text-sm" :class="channelForm.type === 'private' ? 'border-brand bg-brand/5' : 'border-slate-200'">
                            <input v-model="channelForm.type" type="radio" value="private" class="mt-1" /><span><Lock class="inline size-4" /> خاصة<br /><span class="text-xs text-slate-500">لمن تضيفهم فقط</span></span>
                        </label>
                    </div>
                </Field>
                <Field label="الوصف" id="ch-d" :error="channelForm.errors.topic"><input id="ch-d" v-model="channelForm.topic" class="field-input" maxlength="500" /></Field>
                <Field label="الأعضاء" id="ch-m"><PeoplePicker v-model="channelForm.members" :users="people.filter((p) => p.id !== user.id)" editable :max="8" placeholder="إضافة أعضاء" /></Field>
            </div>
            <template #footer>
                <Btn variant="secondary" @click="newChannel = false">إلغاء</Btn>
                <Btn :loading="channelForm.processing" @click="createChannel">إنشاء</Btn>
            </template>
        </Modal>

        <!-- New direct message -->
        <Modal v-model="newDm" title="رسالة خاصة">
            <input v-model="dmQ" class="field-input mb-3" placeholder="ابحث عن زميل…" />
            <div class="max-h-96 space-y-0.5 overflow-y-auto">
                <button v-for="p in dmPeople" :key="p.id" type="button" class="flex w-full items-center gap-2 rounded-lg px-2 py-2 text-sm hover:bg-slate-50" @click="startDm(p)">
                    <span class="relative"><Avatar :name="p.name" /><span v-if="p.online" class="absolute -bottom-0.5 -end-0.5 size-2 rounded-full bg-emerald-500 ring-2 ring-white" /></span>
                    {{ p.name }}<span v-if="p.id === user.id" class="text-xs text-slate-400">(ملاحظاتي)</span>
                </button>
            </div>
        </Modal>

        <!-- Browse public channels -->
        <Modal v-model="browsing" title="القنوات العامة">
            <p v-if="!browse.length" class="py-6 text-center text-sm text-slate-500">انضممت إلى كل القنوات العامة.</p>
            <div v-for="c in browse" :key="c.id" class="flex items-center gap-3 border-b border-slate-100 py-2.5 last:border-0">
                <Hash class="size-4 text-slate-400" />
                <div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ c.name }}</p><p class="truncate text-xs text-slate-500">{{ c.topic || '—' }} · <span class="num">{{ c.members }}</span> عضو</p></div>
                <Link :href="`/chat/${c.id}`" class="text-xs text-brand hover:underline">معاينة</Link>
                <Btn size="sm" @click="join(c)">انضمام</Btn>
            </div>
        </Modal>

        <!-- Members -->
        <Modal v-model="membersOpen" :title="`أعضاء ${channel.name}`">
            <p v-if="!['public', 'private'].includes(channel.type)" class="mb-3 rounded-lg bg-slate-50 p-2.5 text-xs text-slate-600">
                {{ channel.type === 'general' ? 'كل من يستخدم التواصل الداخلي عضو هنا تلقائياً.' : channel.type === 'department' ? 'الأعضاء هم موظفو القسم ورئيسه، ويتحدثون تلقائياً.' : 'الأعضاء هم مدير المشروع وفريقه، ويتحدثون تلقائياً.' }}
            </p>
            <div v-if="channel.can_manage" class="mb-3 flex items-center gap-2">
                <PeoplePicker v-model="addIds" :users="nonMembers" editable :max="6" placeholder="اختر أعضاء" />
                <Btn size="sm" :disabled="!addIds.length" @click="addMembers">إضافة</Btn>
            </div>
            <div class="max-h-96 overflow-y-auto">
                <div v-for="m in channel.members" :key="m.id" class="flex items-center gap-2 border-b border-slate-100 py-2 text-sm last:border-0">
                    <span class="relative"><Avatar :name="m.name" /><span v-if="m.online" class="absolute -bottom-0.5 -end-0.5 size-2 rounded-full bg-emerald-500 ring-2 ring-white" /></span>
                    <span class="flex-1">{{ m.name }} <ShieldCheck v-if="m.admin" class="inline size-3.5 text-brand" title="مشرف القناة" /></span>
                    <button v-if="m.id !== user.id" class="text-xs text-brand hover:underline" @click="startDm(m)">رسالة</button>
                    <template v-if="channel.can_manage && m.id !== user.id">
                        <button class="text-xs text-slate-500 hover:underline" @click="toggleAdmin(m)">{{ m.admin ? 'إلغاء الإشراف' : 'مشرف' }}</button>
                        <button class="text-xs text-red-600 hover:underline" @click="removeMember(m)">إزالة</button>
                    </template>
                </div>
            </div>
        </Modal>

        <!-- Rename -->
        <Modal v-model="editOpen" title="القناة">
            <div class="space-y-4">
                <Field label="الاسم" id="ce-n" :error="editForm.errors.name" required><input id="ce-n" v-model="editForm.name" class="field-input" /></Field>
                <Field label="الوصف" id="ce-d" :error="editForm.errors.topic"><input id="ce-d" v-model="editForm.topic" class="field-input" /></Field>
            </div>
            <template #footer>
                <Btn variant="secondary" @click="editOpen = false">إلغاء</Btn>
                <Btn :loading="editForm.processing" @click="saveChannel">حفظ</Btn>
            </template>
        </Modal>

        <!-- Message to task -->
        <Modal v-model="taskOpen" title="تحويل الرسالة إلى مهمة">
            <div class="space-y-4">
                <Field label="عنوان المهمة" id="mt-t" :error="taskForm.errors.title" required><input id="mt-t" v-model="taskForm.title" class="field-input" /></Field>
                <Field label="القائمة" id="mt-l" :error="taskForm.errors.task_list_id" required>
                    <select id="mt-l" v-model="taskForm.task_list_id" class="field-input"><option v-for="l in taskLists" :key="l.id" :value="l.id">{{ l.label }}</option></select>
                </Field>
                <p class="text-xs text-slate-500">نص الرسالة يصبح وصف المهمة مع رابط يعود إلى المحادثة، وتُسند المهمة إليك ويمكن تعديلها بعد الفتح.</p>
            </div>
            <template #footer>
                <Btn variant="secondary" @click="taskOpen = false">إلغاء</Btn>
                <Btn :loading="taskForm.processing" :disabled="!taskForm.task_list_id" @click="saveTask">إنشاء وفتح المهمة</Btn>
            </template>
        </Modal>
    </AppLayout>
</template>
