<script setup>
// Review board for a deliverable version: the file (image with pinned comments, video with comments at a moment,
// PDF or any other file with general comments), its versions and the comment thread.
// Used by the team (projects/Deliverable), the client portal and the public review link.
import { computed, nextTick, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { CircleCheckBig, Circle, Trash2, Clock, MapPin, MessageSquare, Download, FileText } from '@lucide/vue';
import Btn from '@/components/Btn.vue';
import { formatDateTime } from '@/lib/format';

const props = defineProps({
    board: Object, // { file, versions (one per version), files (of the version on screen), comments, can: { comment, resolve } }
    removeBase: { type: String, default: null }, // team page: `${removeBase}/{id}` deletes a file not sent yet
    base: String, // actions go to `${base}/files/{id}/comments`, `${base}/comments/{id}`; versions open `${base}?file={id}`
    src: Function, // file id → URL of the file bytes
    name: { type: String, default: null }, // review link: the reviewer's name (required to comment)
    dark: { type: Boolean, default: true },
});
const emit = defineEmits(['need-name']);
const page = usePage();
const file = computed(() => props.board.file);
// A version can hold several files (a carousel): the strip moves between them.
const files = computed(() => props.board.files ?? []);
const index = computed(() => files.value.findIndex((f) => f.id === file.value.id));
const removeFile = (f) => confirm(`حذف «${f.name}» من هذه النسخة؟`) && router.delete(`${props.removeBase}/${f.id}`);
const showResolved = ref(false);
const shown = computed(() => props.board.comments.filter((c) => showResolved.value || !c.resolved));
const number = (c) => props.board.comments.findIndex((x) => x.id === c.id) + 1;
const active = ref(null);
const errors = computed(() => Object.entries(page.props.errors ?? {}).filter(([k]) => ['body', 'name', 'parent_id'].includes(k)).map(([, v]) => v));

const draft = ref({ body: '', x: null, y: null, at_seconds: null });
const box = ref(null);
const video = ref(null);
const duration = ref(0);
const input = ref(null);
const clock = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
const canComment = computed(() => props.board.can.comment);

function pin(e) {
    if (!canComment.value) return;
    const r = box.value.getBoundingClientRect();
    draft.value = { ...draft.value, x: +(((e.clientX - r.left) / r.width) * 100).toFixed(3), y: +(((e.clientY - r.top) / r.height) * 100).toFixed(3), at_seconds: null };
    nextTick(() => input.value?.focus());
}
function atNow() {
    video.value?.pause();
    draft.value = { ...draft.value, x: null, y: null, at_seconds: +(video.value?.currentTime ?? 0).toFixed(2) };
    nextTick(() => input.value?.focus());
}
const clearPlace = () => (draft.value = { ...draft.value, x: null, y: null, at_seconds: null });
const busy = ref(false);
const withName = (data) => (props.name !== null ? { ...data, name: props.name } : data);
function send() {
    if (!draft.value.body.trim()) return;
    if (props.name !== null && !props.name.trim()) return emit('need-name');
    busy.value = true;
    router.post(`${props.base}/files/${file.value.id}/comments`, withName(draft.value), {
        preserveScroll: true,
        onSuccess: () => (draft.value = { body: '', x: null, y: null, at_seconds: null }),
        onFinish: () => (busy.value = false),
    });
}
const replies = ref({});
function reply(c) {
    if (!replies.value[c.id]?.trim()) return;
    if (props.name !== null && !props.name.trim()) return emit('need-name');
    router.post(`${props.base}/files/${file.value.id}/comments`, withName({ body: replies.value[c.id], parent_id: c.id }), { preserveScroll: true, onSuccess: () => (replies.value[c.id] = '') });
}
const resolve = (c) => router.patch(`${props.base}/comments/${c.id}`, { resolved: !c.resolved }, { preserveScroll: true });
const remove = (c) => confirm('حذف التعليق؟') && router.delete(`${props.base}/comments/${c.id}`, { preserveScroll: true });
function focus(c) {
    active.value = c.id;
    if (c.at_seconds !== null && video.value) { video.value.currentTime = c.at_seconds; video.value.pause(); }
}
</script>

<template>
    <div>
        <div v-if="board.versions.length > 1" class="mb-3 flex flex-wrap items-center gap-1 text-sm">
            <span class="me-1 text-xs text-slate-500">النسخ:</span>
            <Link v-for="v in board.versions" :key="v.id" :href="`${base}?file=${v.id}`" preserve-scroll class="num rounded-lg px-2.5 py-1"
                :class="v.id === file.id ? 'bg-navy font-semibold text-white' : 'bg-slate-100 text-slate-600 hover:text-navy'" :title="formatDateTime(v.created_at)">
                ن{{ v.version }}<span v-if="v.count > 1" class="ms-1 text-[10px] opacity-70">({{ v.count }})</span><span v-if="v.open" class="ms-1 rounded-full bg-amber-100 px-1.5 text-[10px] text-amber-800">{{ v.open }}</span>
            </Link>
        </div>
        <div v-if="files.length > 1" class="mb-3 flex items-center gap-2 overflow-x-auto pb-1">
            <span class="num shrink-0 text-xs text-slate-500">ملف {{ index + 1 }} من {{ files.length }}</span>
            <div v-for="(f, i) in files" :key="f.id" class="group relative shrink-0">
                <Link :href="`${base}?file=${f.id}`" preserve-scroll :title="f.name"
                    class="flex h-16 w-16 items-center justify-center overflow-hidden rounded-xl border-2 bg-slate-100 text-xs text-slate-500"
                    :class="f.id === file.id ? 'border-brand' : 'border-transparent hover:border-slate-300'">
                    <img v-if="f.kind === 'image'" :src="src(f.id)" :alt="f.name" class="h-full w-full object-cover" loading="lazy" />
                    <span v-else class="num px-1 text-center">{{ i + 1 }}<br />{{ { video: 'فيديو', pdf: 'PDF' }[f.kind] ?? 'ملف' }}</span>
                </Link>
                <span v-if="f.open" class="num absolute -top-1 -start-1 rounded-full bg-amber-400 px-1.5 text-[10px] font-bold text-white">{{ f.open }}</span>
                <button v-if="removeBase && f.removable" type="button" title="حذف من النسخة" class="absolute -top-1 -end-1 hidden size-5 items-center justify-center rounded-full bg-red-600 text-xs text-white group-hover:flex" @click="removeFile(f)">×</button>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="card overflow-hidden p-3" :class="dark ? 'bg-slate-900/95' : ''">
                <div v-if="file.kind === 'image'" ref="box" class="relative mx-auto w-fit select-none" :class="canComment ? 'cursor-crosshair' : ''" @click="pin">
                    <img :src="src(file.id)" :alt="file.name" class="block max-h-[75vh] max-w-full" draggable="false" />
                    <button v-for="c in shown.filter((c) => c.x !== null)" :key="c.id" type="button"
                        class="num absolute flex size-7 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-white text-xs font-bold text-white shadow-lg transition"
                        :class="[c.resolved ? 'bg-emerald-600' : 'bg-brand', active === c.id ? 'scale-125 ring-4 ring-amber-300' : '']"
                        :style="{ left: `${c.x}%`, top: `${c.y}%` }" @click.stop="focus(c)">{{ number(c) }}</button>
                    <span v-if="draft.x !== null" class="absolute size-7 -translate-x-1/2 -translate-y-1/2 animate-pulse rounded-full border-2 border-white bg-amber-500 shadow-lg" :style="{ left: `${draft.x}%`, top: `${draft.y}%` }" />
                </div>
                <template v-else-if="file.kind === 'video'">
                    <video ref="video" :src="src(file.id)" controls preload="metadata" class="mx-auto block max-h-[70vh] w-full" @loadedmetadata="duration = $event.target.duration" />
                    <div class="relative mx-2 mt-3 h-3 rounded-full bg-white/15">
                        <button v-for="c in shown.filter((c) => c.at_seconds !== null)" :key="c.id" type="button" class="absolute top-1/2 size-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border border-white"
                            :class="c.resolved ? 'bg-emerald-500' : 'bg-amber-400'" :style="{ left: `${duration ? (c.at_seconds / duration) * 100 : 0}%` }" :title="`${number(c)} · ${clock(c.at_seconds)}`" @click="focus(c)" />
                    </div>
                    <div class="mt-3 text-center"><Btn v-if="canComment" size="sm" variant="secondary" @click="atNow"><Clock class="size-4" /> تعليق عند اللحظة الحالية</Btn></div>
                </template>
                <iframe v-else-if="file.kind === 'pdf'" :src="src(file.id)" class="h-[75vh] w-full rounded-lg bg-white" :title="file.name" />
                <div v-else class="flex flex-col items-center gap-3 py-16 text-center" :class="dark ? 'text-white' : 'text-slate-700'">
                    <FileText class="size-12 opacity-70" />
                    <p class="font-medium">{{ file.name }}</p>
                    <a :href="`${src(file.id)}${src(file.id).includes('?') ? '&' : '?'}download=1`" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-medium text-navy shadow"><Download class="size-4" /> تنزيل الملف</a>
                </div>
                <p v-if="file.kind === 'image' && canComment" class="mt-2 text-center text-xs" :class="dark ? 'text-white/60' : 'text-slate-500'">انقر على أي نقطة في التصميم لإضافة ملاحظة عليها.</p>
                <p v-if="['image', 'video', 'pdf'].includes(file.kind)" class="mt-2 text-center">
                    <a :href="`${src(file.id)}${src(file.id).includes('?') ? '&' : '?'}download=1`" class="text-xs underline" :class="dark ? 'text-white/60 hover:text-white' : 'text-slate-500'">تنزيل {{ file.name }}</a>
                </p>
            </div>

            <aside class="space-y-3">
                <div v-if="canComment" class="card p-4">
                    <p class="mb-2 flex items-center gap-1.5 text-xs text-slate-500">
                        <template v-if="draft.x !== null"><MapPin class="size-3.5 text-amber-500" /> على النقطة المحددة</template>
                        <template v-else-if="draft.at_seconds !== null"><Clock class="size-3.5 text-amber-500" /> عند <span class="num">{{ clock(draft.at_seconds) }}</span></template>
                        <template v-else><MessageSquare class="size-3.5" /> ملاحظة عامة على النسخة ن{{ file.version }}</template>
                        <button v-if="draft.x !== null || draft.at_seconds !== null" type="button" class="ms-auto text-slate-400 hover:text-red-600" @click="clearPlace">إلغاء التحديد</button>
                    </p>
                    <textarea ref="input" v-model="draft.body" rows="3" class="field-input text-sm" placeholder="اكتب ملاحظتك…" @keydown.ctrl.enter="send" @keydown.meta.enter="send" />
                    <p v-for="e in errors" :key="e" class="field-error">{{ e }}</p>
                    <div class="mt-2 flex justify-end"><Btn size="sm" :loading="busy" @click="send">إرسال</Btn></div>
                </div>

                <div class="flex items-center justify-between px-1 text-sm">
                    <span class="font-semibold text-navy">الملاحظات <span class="num text-slate-400">({{ board.comments.filter((c) => !c.resolved).length }} مفتوحة)</span></span>
                    <label class="flex items-center gap-1.5 text-xs text-slate-500"><input v-model="showResolved" type="checkbox" class="rounded" /> المحلولة</label>
                </div>
                <div v-for="c in shown" :id="`c${c.id}`" :key="c.id" class="card p-3 text-sm transition" :class="active === c.id ? 'ring-2 ring-amber-300' : ''" @click="focus(c)">
                    <div class="flex items-start gap-2">
                        <span class="num mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white" :class="c.resolved ? 'bg-emerald-600' : 'bg-brand'">{{ number(c) }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-slate-500"><span class="font-medium text-slate-700">{{ c.author }}</span> · {{ formatDateTime(c.created_at) }}
                                <span v-if="c.at_seconds !== null" class="num ms-1 rounded bg-amber-50 px-1 text-amber-800">{{ clock(c.at_seconds) }}</span></p>
                            <p class="mt-1 whitespace-pre-line text-slate-800" :class="c.resolved ? 'text-slate-400 line-through' : ''">{{ c.body }}</p>
                        </div>
                        <button v-if="board.can.resolve" type="button" class="rounded p-0.5" :class="c.resolved ? 'text-emerald-600' : 'text-slate-300 hover:text-emerald-600'" :title="c.resolved ? 'إعادة فتح' : 'تم التنفيذ'" @click.stop="resolve(c)">
                            <CircleCheckBig v-if="c.resolved" class="size-5" /><Circle v-else class="size-5" /></button>
                        <CircleCheckBig v-else-if="c.resolved" class="size-5 text-emerald-600" />
                        <button v-if="c.can_edit && board.can.resolve" type="button" class="rounded p-0.5 text-slate-300 hover:text-red-600" title="حذف" @click.stop="remove(c)"><Trash2 class="size-4" /></button>
                    </div>
                    <div v-for="r in c.replies" :key="r.id" class="ms-8 mt-2 border-s-2 border-slate-100 ps-2">
                        <p class="text-xs text-slate-500"><span class="font-medium text-slate-700">{{ r.author }}</span> · {{ formatDateTime(r.created_at) }}</p>
                        <p class="whitespace-pre-line text-slate-700">{{ r.body }}</p>
                    </div>
                    <input v-if="canComment && active === c.id" v-model="replies[c.id]" class="field-input ms-8 mt-2 w-[calc(100%-2rem)] py-1 text-xs" placeholder="ردّ… (Enter)" @click.stop @keydown.enter.prevent="reply(c)" />
                </div>
                <p v-if="!shown.length" class="card p-6 text-center text-sm text-slate-500">لا ملاحظات على هذه النسخة.</p>
            </aside>
        </div>
    </div>
</template>
