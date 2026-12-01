<script setup>
// The client portal's frame: Insight Media's identity, the client's name and the portal sections.
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Home, Briefcase, PackageCheck, ReceiptText, MessageSquarePlus, FolderOpen, LogOut, KeyRound, CircleCheck, TriangleAlert, Menu, X, ShieldCheck, FileBarChart } from '@lucide/vue';

const props = defineProps({ title: String, client: Object, section: String, nav: Object });
const page = usePage();
const user = computed(() => page.props.auth?.user);
const company = computed(() => page.props.company?.name ?? 'Insight Media');
const open = ref(false);

const items = computed(() => [
    { key: 'home', label: 'الرئيسية', href: '/portal', icon: Home },
    { key: 'projects', label: 'المشاريع', href: '/portal/projects', icon: Briefcase },
    { key: 'deliverables', label: 'التسليمات', href: '/portal/deliverables', icon: PackageCheck, badge: props.nav?.awaiting },
    ...(props.nav?.finance ? [{ key: 'invoices', label: 'الفواتير والحساب', href: '/portal/invoices', icon: ReceiptText }] : []),
    { key: 'requests', label: 'طلب جديد', href: '/portal/requests', icon: MessageSquarePlus },
    { key: 'files', label: 'الملفات', href: '/portal/files', icon: FolderOpen },
    { key: 'reports', label: 'التقارير الشهرية', href: '/portal/reports', icon: FileBarChart },
    ...(props.nav?.finance && page.props.can_verify ? [{ key: 'verify', label: 'التحقق من وثيقة', href: '/verify', icon: ShieldCheck }] : []),
]);

const toast = ref(null);
watch(() => page.props.flash, (f) => {
    if (f?.success || f?.error) {
        toast.value = f.success ? { type: 'success', text: f.success } : { type: 'error', text: f.error };
        setTimeout(() => (toast.value = null), 5000);
    }
}, { immediate: true, deep: true });
router.on('navigate', () => (open.value = false));
const logout = () => router.post('/logout');
</script>

<template>
    <Head :title="title ? `${title} · ${company}` : company" />
    <div class="min-h-screen bg-slate-50" dir="rtl">
        <header class="brand-gradient text-white">
            <div class="mx-auto flex max-w-6xl items-center gap-4 px-4 py-4 sm:px-6">
                <Link href="/portal" class="shrink-0"><img src="/images/logo-white.svg" :alt="company" class="h-9" /></Link>
                <div class="min-w-0 border-s border-white/25 ps-4">
                    <p class="text-[11px] text-white/70">بوابة العميل</p>
                    <p class="truncate font-semibold">{{ client?.name }}</p>
                </div>
                <div class="ms-auto hidden items-center gap-1 text-sm sm:flex">
                    <span class="me-2 text-white/80">{{ user?.name }}</span>
                    <Link href="/profile" class="rounded-lg p-2 text-white/80 hover:bg-white/10 hover:text-white" title="كلمة المرور والملف الشخصي"><KeyRound class="size-4" /></Link>
                    <button type="button" class="rounded-lg p-2 text-white/80 hover:bg-white/10 hover:text-white" title="تسجيل الخروج" @click="logout"><LogOut class="size-4" /></button>
                </div>
                <button type="button" class="ms-auto rounded-lg p-2 hover:bg-white/10 sm:hidden" @click="open = !open"><X v-if="open" class="size-5" /><Menu v-else class="size-5" /></button>
            </div>
            <nav class="mx-auto max-w-6xl px-2 sm:px-4" :class="open ? 'block' : 'hidden sm:block'">
                <div class="flex flex-col gap-1 pb-2 sm:flex-row sm:gap-0 sm:overflow-x-auto sm:pb-0">
                    <Link v-for="i in items" :key="i.key" :href="i.href"
                        class="flex items-center gap-2 whitespace-nowrap rounded-lg px-4 py-2.5 text-sm transition sm:rounded-none sm:rounded-t-xl"
                        :class="section === i.key ? 'bg-slate-50 font-semibold text-navy' : 'text-white/85 hover:bg-white/10 hover:text-white'">
                        <component :is="i.icon" class="size-4" />{{ i.label }}
                        <span v-if="i.badge" class="num rounded-full bg-sand px-1.5 text-[11px] font-bold text-navy">{{ i.badge }}</span>
                    </Link>
                    <div class="flex gap-1 border-t border-white/20 pt-2 sm:hidden">
                        <Link href="/profile" class="flex items-center gap-2 rounded-lg px-4 py-2 text-sm text-white/85"><KeyRound class="size-4" /> كلمة المرور</Link>
                        <button type="button" class="flex items-center gap-2 rounded-lg px-4 py-2 text-sm text-white/85" @click="logout"><LogOut class="size-4" /> خروج</button>
                    </div>
                </div>
            </nav>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-8">
            <slot />
        </main>
        <footer class="pb-8 text-center text-xs text-slate-400">{{ company }} · بوابة العميل</footer>

        <Transition enter-from-class="opacity-0 translate-y-2" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
            <div v-if="toast" class="fixed bottom-5 left-1/2 z-50 flex max-w-md -translate-x-1/2 items-center gap-2 rounded-2xl px-4 py-3 text-sm text-white shadow-xl"
                :class="toast.type === 'success' ? 'bg-emerald-600' : 'bg-red-600'">
                <CircleCheck v-if="toast.type === 'success'" class="size-4 shrink-0" /><TriangleAlert v-else class="size-4 shrink-0" />{{ toast.text }}
            </div>
        </Transition>
    </div>
</template>
