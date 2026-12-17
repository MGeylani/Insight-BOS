<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { CircleCheck, TriangleAlert, CircleX, DatabaseBackup, RefreshCw, Lock, Download, ExternalLink, RotateCw, Eye, Paperclip } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Badge from '@/components/Badge.vue';
import { formatDateTime } from '@/lib/format';

const props = defineProps({ status: Object, canDownloadBackups: Boolean });
const busy = ref(false);
const backup = () => confirm('أخذ نسخة احتياطية الآن؟ قد تستغرق دقيقة.') && router.post('/settings/system/backup', {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
const refresh = () => router.reload();
const icon = { ok: CircleCheck, warn: TriangleAlert, bad: CircleX };
const tone = { ok: 'text-emerald-600', warn: 'text-amber-500', bad: 'text-red-600' };
const size = (b) => (b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB');
const backupLabel = { ok: ['green', 'في خدمة التخزين'], local: ['amber', 'على الخادم فقط'], failed: ['red', 'فشلت'] };
const e = props.status.environment;
const mailLabel = { sent: ['green', 'أُرسلت'], pending: ['amber', 'بالانتظار'], failed: ['red', 'فشلت'] };
const kindLabel = (k) => k.startsWith('notify.digest') ? 'ملخص يومي' : k.startsWith('notify.') ? 'إشعار'
    : ({ 'account.reset': 'استعادة كلمة المرور', 'client.invoice': 'فاتورة', 'client.quote': 'عرض سعر', 'client.deliverables': 'تذكير بالتسليمات', 'client.invoice_overdue': 'تذكير بفاتورة' })[k]
    ?? (k.startsWith('account.invite') ? 'دعوة / رابط كلمة المرور' : k);
const retry = (m) => router.post(`/settings/system/mail/${m.id}/retry`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout title="حالة النظام">
        <PageHeader title="حالة النظام والنسخ الاحتياطي" subtitle="هل المهام المجدولة تعمل، وهل أُخذت نسخة الليلة، وهل تعطّل شيء.">
            <template #actions>
                <Btn variant="secondary" @click="refresh"><RefreshCw class="size-4" /> تحديث</Btn>
                <Btn :loading="busy" @click="backup"><DatabaseBackup class="size-4" /> نسخة احتياطية الآن</Btn>
            </template>
        </PageHeader>

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="space-y-6 xl:col-span-2">
                <div class="card divide-y divide-slate-100">
                    <div v-for="c in status.checks" :key="c.title" class="flex items-start gap-3 px-5 py-3.5">
                        <component :is="icon[c.level]" class="mt-0.5 size-5 shrink-0" :class="tone[c.level]" />
                        <div><p class="font-semibold text-slate-800">{{ c.title }}</p><p class="text-sm text-slate-600">{{ c.text }}</p></div>
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-5 py-3">
                        <h2 class="me-auto font-semibold text-navy">النسخ الاحتياطية</h2>
                        <span class="text-xs text-slate-500">يومياً 02:30 · تُحفظ {{ status.backup_settings.keep_days }} يوماً ·
                            <template v-if="status.backup_settings.ready"><Lock class="inline size-3" /> مشفّرة</template><template v-else>متوقفة حتى تُضبط BACKUP_PASSWORD</template></span>
                    </div>
                    <p class="border-b border-slate-100 px-5 py-2 text-xs text-slate-500">النسخة تضم قاعدة البيانات فقط. احفظ نسخة من ملف <span dir="ltr">.env</span> (فيه APP_KEY) مع كلمة مرور النسخ خارج الخادم.</p>
                    <div class="overflow-x-auto">
                        <table v-if="status.backups.length" class="tbl">
                            <thead><tr><th>التاريخ</th><th>الحالة</th><th>الحجم</th><th>الجداول / الصفوف</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="b in status.backups" :key="b.id">
                                    <td class="num whitespace-nowrap">{{ formatDateTime(b.created_at) }}</td>
                                    <td><Badge :tone="backupLabel[b.status][0]">{{ backupLabel[b.status][1] }}</Badge><p v-if="b.error" class="mt-0.5 max-w-72 text-xs text-slate-500">{{ b.error }}</p></td>
                                    <td class="num">{{ b.size ? size(b.size) : '—' }}</td>
                                    <td class="num">{{ b.tables }} / {{ b.rows }}</td>
                                    <td class="whitespace-nowrap">
                                        <a v-if="b.url" :href="b.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs text-brand hover:underline"><ExternalLink class="size-3.5" /> فتح</a>
                                        <a v-else-if="b.status === 'local' && canDownloadBackups" :href="`/settings/system/backups/${b.id}`" class="inline-flex items-center gap-1 text-xs text-brand hover:underline"><Download class="size-3.5" /> تنزيل</a>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-else class="px-5 py-6 text-sm text-slate-500">لا نسخ بعد. اضغط «نسخة احتياطية الآن» للتجربة.</p>
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-5 py-3">
                        <h2 class="me-auto font-semibold text-navy">البريد الصادر</h2>
                        <span class="text-xs text-slate-500">بالانتظار <span class="num">{{ status.mail.pending }}</span> · فشل <span class="num">{{ status.mail.failed }}</span> · أُرسل في 24 ساعة <span class="num">{{ status.mail.sent_24h }}</span> ·
                            <a href="/settings/mail" class="text-brand hover:underline">الإعداد</a></span>
                    </div>
                    <div class="overflow-x-auto">
                        <table v-if="status.mail.recent.length" class="tbl">
                            <thead><tr><th>الوقت</th><th>إلى</th><th>الموضوع</th><th>الحالة</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="m in status.mail.recent" :key="m.id">
                                    <td class="num whitespace-nowrap">{{ formatDateTime(m.sent_at ?? m.created_at) }}</td>
                                    <td><span class="block max-w-48 truncate" dir="ltr" :title="m.to_email">{{ m.to_email }}</span><span class="text-xs text-slate-400">{{ kindLabel(m.kind) }}</span></td>
                                    <td><span class="block max-w-72 truncate" :title="m.subject">{{ m.subject }}</span><span v-if="m.files" class="inline-flex items-center gap-0.5 text-xs text-slate-400"><Paperclip class="size-3" /> {{ m.files }}</span></td>
                                    <td><Badge :tone="mailLabel[m.status][0]">{{ mailLabel[m.status][1] }}</Badge>
                                        <p v-if="m.error" class="mt-0.5 max-w-72 break-words text-xs text-slate-500" dir="ltr" :title="m.error">{{ m.error.slice(0, 160) }}</p>
                                        <p v-if="m.status === 'pending' && m.attempts" class="text-xs text-slate-400">محاولة <span class="num">{{ m.attempts }}</span>، تُعاد تلقائياً</p></td>
                                    <td class="whitespace-nowrap">
                                        <a :href="`/settings/system/mail/${m.id}`" target="_blank" rel="noopener" class="me-2 inline-flex items-center gap-1 text-xs text-brand hover:underline"><Eye class="size-3.5" /> عرض</a>
                                        <button v-if="m.status !== 'sent'" type="button" class="inline-flex items-center gap-1 text-xs text-brand hover:underline" @click="retry(m)"><RotateCw class="size-3.5" /> إعادة الإرسال</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-else class="px-5 py-6 text-sm text-slate-500">لم تُرسل رسائل بعد.</p>
                    </div>
                </div>

                <div v-if="status.performance" class="card overflow-hidden">
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3">
                        <h2 class="me-auto font-semibold text-navy">الأداء والطابور</h2>
                        <span class="text-xs text-slate-500">
                            أبطأ من <span class="num">{{ (status.performance.threshold_ms / 1000).toFixed(1) }}</span> ث في 24 ساعة: <span class="num">{{ status.performance.slow.count_24h }}</span> ·
                            في الطابور <span class="num">{{ status.performance.queue.pending }}</span> · فشل <span class="num">{{ status.performance.queue.failed }}</span>
                        </span>
                    </div>
                    <div class="overflow-x-auto">
                        <table v-if="status.performance.slow.recent.length" class="tbl">
                            <thead><tr><th>الوقت</th><th>الصفحة</th><th class="text-center">المدة</th><th class="text-center">الاستعلامات</th><th>أبطأ استعلام</th></tr></thead>
                            <tbody>
                                <tr v-for="(r, i) in status.performance.slow.recent" :key="i">
                                    <td class="num whitespace-nowrap text-xs text-slate-500">{{ formatDateTime(r.at) }}</td>
                                    <td class="text-xs" dir="ltr"><span class="text-slate-400">{{ r.method }}</span> {{ r.path }} <span class="text-slate-400">{{ r.status }}</span></td>
                                    <td class="num text-center">{{ (r.ms / 1000).toFixed(1) }} ث</td>
                                    <td class="num text-center">{{ r.queries }}</td>
                                    <td class="max-w-xs truncate text-xs text-slate-500" dir="ltr" :title="r.slowest"><span class="num">{{ r.slowest_ms }}ms</span> {{ r.slowest }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-else class="px-5 py-6 text-sm text-slate-500">لا طلبات بطيئة مسجّلة.</p>
                    </div>
                    <p v-if="status.performance.queue.last_failure" class="border-t border-slate-100 px-5 py-2.5 text-xs text-red-700" dir="ltr">{{ status.performance.queue.last_failure }}</p>
                </div>

                <div class="card overflow-hidden">
                    <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-navy">آخر الأخطاء <span class="num text-xs font-normal text-slate-500">({{ status.errors.count_24h }} في 24 ساعة)</span></h2>
                    <ul v-if="status.errors.recent.length" class="divide-y divide-slate-100 text-sm">
                        <li v-for="(x, i) in status.errors.recent" :key="i" class="px-5 py-2.5"><span class="num text-xs text-slate-400">{{ formatDateTime(x.at) }}</span>
                            <p class="break-words text-slate-700" dir="ltr">{{ x.message }}</p></li>
                    </ul>
                    <p v-else class="px-5 py-6 text-sm text-slate-500">لا أخطاء مسجّلة.</p>
                </div>
            </div>

            <div class="space-y-6">
                <div class="card p-5 text-sm">
                    <h2 class="mb-3 font-semibold text-navy">البيئة</h2>
                    <dl class="space-y-2">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">البيئة</dt><dd><Badge :tone="e.env === 'production' ? 'green' : 'amber'">{{ e.env }}</Badge></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">الرابط</dt><dd class="truncate" dir="ltr">{{ e.url }}</dd></div>
                        <div v-if="e.version" class="flex justify-between gap-3"><dt class="text-slate-500">الإصدار</dt><dd class="num" dir="ltr">{{ e.version.slice(0, 7) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">PHP / Laravel</dt><dd class="num" dir="ltr">{{ e.php }} / {{ e.laravel }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">قاعدة البيانات</dt><dd class="num truncate" dir="ltr">{{ e.database }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">التوقيت</dt><dd class="num" dir="ltr">{{ e.timezone }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">المساحة المتاحة</dt><dd class="num">{{ e.disk_free_mb === null ? '—' : e.disk_free_mb + ' MB' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">البريد</dt><dd dir="ltr">{{ e.mailer }}</dd></div>
                    </dl>
                </div>
                <div class="card overflow-hidden text-sm">
                    <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-navy">المهام المجدولة</h2>
                    <ul v-if="status.scheduler.tasks.length" class="divide-y divide-slate-100">
                        <li v-for="t in status.scheduler.tasks" :key="t.name" class="flex items-center gap-2 px-5 py-2">
                            <component :is="t.ok ? CircleCheck : CircleX" class="size-4 shrink-0" :class="t.ok ? 'text-emerald-600' : 'text-red-600'" />
                            <span class="me-auto truncate" dir="ltr" :title="t.error ?? ''">{{ t.name }}</span>
                            <span class="num whitespace-nowrap text-xs text-slate-500">{{ formatDateTime(t.at) }}</span>
                        </li>
                    </ul>
                    <p v-else class="px-5 py-4 text-slate-500">لم يُسجَّل تشغيل بعد. تظهر هنا كل مهمة مع آخر تشغيل لها.</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
