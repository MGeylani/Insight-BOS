<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { LogOut, Menu, X, UserCog, TriangleAlert, CircleCheck, PanelRightClose, PanelRightOpen, Megaphone, LifeBuoy } from '@lucide/vue';
import NotificationBell from '@/components/NotificationBell.vue';
import TimerPill from '@/components/TimerPill.vue';
import AttendancePill from '@/components/AttendancePill.vue';
import { navigation } from '@/lib/navigation';
import { useAuth } from '@/lib/auth';
import { initials } from '@/lib/format';
import { live, bindLive } from '@/lib/live';

bindLive();
const badge = (key) => live[key] ?? page.props[key] ?? 0;

defineProps({ title: String, wide: Boolean });

const page = usePage();
const { user, can } = useAuth();
const mobileOpen = ref(false);
const menuOpen = ref(false);

// Desktop: the sidebar folds to an icon rail; the choice is kept in the person's account (same on every browser). Mobile keeps the drawer.
const collapsed = ref(Boolean(page.props.auth?.user?.sidebar_collapsed));
const toggleCollapsed = () => {
    collapsed.value = !collapsed.value;
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    fetch('/profile/sidebar', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ collapsed: collapsed.value }),
    }).catch(() => { /* the choice still holds for this visit */ });
};
// Rail tooltip: fixed-position so the scrolling nav does not clip it.
const tip = ref(null);
const showTip = (e, text) => {
    if (!collapsed.value || window.innerWidth < 1024) return;
    const r = e.currentTarget.getBoundingClientRect();
    tip.value = { text, top: r.top + r.height / 2, right: window.innerWidth - r.left + 8 };
};
const hideTip = () => (tip.value = null);

const permitted = (i) => !i.perm || (Array.isArray(i.perm) ? i.perm.some(can) : can(i.perm));
// Portal accounts: the portal only. Other guests: the task pages shared with them. Staff: by permission.
const allowed = (i) => {
    if (user.value?.is_portal) return Boolean(i.portal);
    if (user.value?.is_guest) return Boolean(i.guest);
    return !i.portal && permitted(i) && !(i.unless && can(i.unless)) && !(i.staff && user.value?.is_contractor) && !(i.flag && !page.props[i.flag]);
};
const sections = computed(() =>
    navigation
        .map((s) => ({ ...s, items: s.items.filter(allowed) }))
        .filter((s) => s.items.length),
);

const path = computed(() => page.url.split('?')[0]);
const under = (href) => path.value === href || path.value.startsWith(href + '/');
const isActive = (match) => (Array.isArray(match) ? match.some(under) : Boolean(match) && under(match));

// Inner pages of the open section: tabs above the page (tasks) or a menu beside it (settings).
const subnav = computed(() => {
    if (user.value?.is_guest) return null;
    for (const s of sections.value) {
        for (const item of s.items) {
            if (!item.children || !isActive(item.match ?? item.href)) continue;
            const kids = item.children.filter(permitted);
            const others = kids.filter((k) => !k.exact);
            const current = others.find((k) => under(k.href)) ?? kids.find((k) => k.exact && path.value === k.href);
            // Tabs show on the section's own pages only (not on a task's page, say).
            if (!current || kids.length < 2) return null;
            return { side: Boolean(item.side), label: item.label, items: kids.map((k) => ({ ...k, active: k === current })) };
        }
    }
    return null;
});

const flash = computed(() => page.props.flash ?? {});
const toast = ref(null);
watch(flash, (f) => {
    if (f.success || f.error) {
        toast.value = f.success ? { type: 'success', text: f.success } : { type: 'error', text: f.error };
        setTimeout(() => (toast.value = null), 4500);
    }
}, { immediate: true, deep: true });

const missingRates = computed(() => page.props.alerts?.missing_rates ?? []);
const pendingAck = computed(() => (page.url.startsWith('/announcements/') ? [] : page.props.pending_ack ?? []));

router.on('navigate', () => { mobileOpen.value = false; menuOpen.value = false; tip.value = null; });
const logout = () => router.post('/logout');
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen">
        <!-- Sidebar -->
        <aside
            class="brand-gradient fixed inset-y-0 start-0 z-40 flex w-72 flex-col text-white transition-[transform,width] duration-200 lg:translate-x-0"
            :class="[mobileOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0', collapsed ? 'lg:w-[4.5rem]' : '']"
        >
            <div class="flex h-20 items-center justify-between px-6" :class="collapsed ? 'lg:justify-center lg:px-2' : ''">
                <Link href="/dashboard">
                    <img src="/images/logo-white.svg" alt="Insight Media" class="h-10" :class="collapsed ? 'lg:hidden' : ''" />
                    <img v-if="collapsed" src="/images/logo-mark.svg" alt="Insight Media" class="hidden size-9 rounded-lg bg-white object-contain p-1 lg:block" />
                </Link>
                <button class="rounded-lg p-1.5 hover:bg-white/10 lg:hidden" @click="mobileOpen = false"><X class="size-5" /></button>
            </div>
            <nav class="flex-1 space-y-6 overflow-y-auto overflow-x-hidden px-4 pb-6" :class="collapsed ? 'lg:space-y-3 lg:px-3' : ''" @scroll="hideTip">
                <div v-for="(section, i) in sections" :key="i">
                    <p v-if="section.label" class="mb-2 px-3 text-[11px] font-semibold tracking-wide text-white/50" :class="collapsed ? 'lg:hidden' : ''">{{ section.label }}</p>
                    <div v-if="section.label && collapsed" class="mx-2 mb-2 hidden border-t border-white/15 lg:block" />
                    <ul class="space-y-0.5">
                        <li v-for="item in section.items" :key="item.label">
                            <Link
                                v-if="!item.soon"
                                :href="item.href"
                                class="relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition"
                                :class="[isActive(item.match ?? item.href) ? 'bg-white text-navy font-semibold shadow-lg shadow-navy-900/20' : 'text-white/85 hover:bg-white/10', collapsed ? 'lg:justify-center lg:px-0' : '']"
                                :aria-label="item.label"
                                @mouseenter="showTip($event, item.label)" @mouseleave="hideTip"
                            >
                                <component :is="item.icon" class="size-[18px] shrink-0" />
                                <span :class="collapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                                <span v-if="item.badge && badge(item.badge)" class="num ms-auto rounded-full bg-red-500 px-1.5 text-[10px] font-bold text-white"
                                    :class="collapsed ? 'lg:absolute lg:-top-0.5 lg:end-1 lg:ms-0' : ''">{{ badge(item.badge) > 99 ? '99+' : badge(item.badge) }}</span>
                            </Link>
                            <span v-else class="flex cursor-default items-center gap-3 rounded-xl px-3 py-2 text-sm text-white/40" :class="collapsed ? 'lg:justify-center lg:px-0' : ''"
                                @mouseenter="showTip($event, item.label + ' (قريباً)')" @mouseleave="hideTip">
                                <component :is="item.icon" class="size-[18px] shrink-0" />
                                <span :class="collapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                                <span class="ms-auto rounded-full bg-white/10 px-2 py-0.5 text-[10px] text-white/60" :class="collapsed ? 'lg:hidden' : ''">قريباً</span>
                            </span>
                        </li>
                    </ul>
                </div>
            </nav>
            <div class="border-t border-white/10 px-6 py-4 text-[11px] text-white/45" :class="collapsed ? 'lg:hidden' : ''">Deeper Insight, Greater Impact</div>
        </aside>
        <div v-if="mobileOpen" class="fixed inset-0 z-30 bg-navy-900/40 lg:hidden" @click="mobileOpen = false" />
        <div v-if="tip" class="pointer-events-none fixed z-50 -translate-y-1/2 whitespace-nowrap rounded-lg bg-navy-900 px-2.5 py-1.5 text-xs font-medium text-white shadow-lg"
            :style="{ top: tip.top + 'px', right: tip.right + 'px' }">{{ tip.text }}</div>

        <!-- Main -->
        <div class="transition-[padding] duration-200" :class="collapsed ? 'lg:ps-[4.5rem]' : 'lg:ps-72'">
            <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200/70 bg-white/85 px-4 backdrop-blur sm:px-8">
                <button class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="mobileOpen = true"><Menu class="size-5" /></button>
                <button class="hidden rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-navy lg:block" :title="collapsed ? 'إظهار القائمة الجانبية' : 'طيّ القائمة الجانبية'" @click="toggleCollapsed">
                    <component :is="collapsed ? PanelRightOpen : PanelRightClose" class="size-5" />
                </button>
                <img src="/images/logo.svg" alt="Insight Media" class="h-7 lg:hidden" />
                <AttendancePill class="ms-auto" />
                <TimerPill />
                <NotificationBell :class="page.props.timer || page.props.attendance ? '' : 'ms-auto'" />
                <div class="relative">
                    <button class="flex items-center gap-3 rounded-xl py-1.5 ps-1.5 pe-3 hover:bg-slate-100" @click="menuOpen = !menuOpen">
                        <span class="flex size-9 items-center justify-center rounded-full bg-navy text-sm font-semibold text-white">{{ initials(user?.name) }}</span>
                        <span class="hidden text-start sm:block">
                            <span class="block text-sm font-semibold leading-tight text-slate-800">{{ user?.name }}</span>
                            <span class="block text-xs text-slate-500">{{ user?.is_super_admin ? 'مدير النظام' : user?.email }}</span>
                        </span>
                    </button>
                    <div v-if="menuOpen" class="card absolute end-0 mt-2 w-56 overflow-hidden py-1 shadow-xl" @mouseleave="menuOpen = false">
                        <Link href="/profile" class="flex items-center gap-2 px-4 py-2.5 text-sm text-slate-700 hover:bg-slate-50"><UserCog class="size-4" /> حسابي</Link>
                        <Link v-if="!user?.is_guest" href="/help" class="flex items-center gap-2 px-4 py-2.5 text-sm text-slate-700 hover:bg-slate-50"><LifeBuoy class="size-4" /> دليل الاستخدام</Link>
                        <button class="flex w-full items-center gap-2 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50" @click="logout"><LogOut class="size-4" /> تسجيل الخروج</button>
                    </div>
                </div>
            </header>

            <div v-if="missingRates.length" class="border-b border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900 sm:px-8">
                <TriangleAlert class="me-1 inline size-4 align-[-3px]" />
                لم يُدخل سعر صرف اليوم لـ <strong>{{ missingRates.join('، ') }}</strong>؛ تُستخدم آخر الأسعار المسجلة.
                <Link href="/settings/currencies" class="ms-2 font-semibold underline">إدخال الأسعار</Link>
            </div>

            <div v-if="pendingAck.length" class="border-b border-brand/20 bg-brand/5 px-4 py-2.5 text-sm text-navy sm:px-8">
                <Megaphone class="me-1 inline size-4 align-[-3px] text-brand" />
                تعميم ينتظر تأكيد اطلاعك:
                <Link v-for="(a, i) in pendingAck" :key="a.id" :href="`/announcements/${a.id}`" class="font-semibold underline">{{ a.title }}<span v-if="i < pendingAck.length - 1">، </span></Link>
            </div>

            <nav v-if="subnav && !subnav.side" class="flex gap-1 overflow-x-auto border-b border-slate-200/70 bg-white px-4 sm:px-8" :aria-label="subnav.label">
                <Link v-for="t in subnav.items" :key="t.href" :href="t.href"
                    class="flex shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-sm transition"
                    :class="t.active ? 'border-brand font-semibold text-navy' : 'border-transparent text-slate-500 hover:text-navy'">
                    <component :is="t.icon" class="size-4" /> {{ t.label }}
                </Link>
            </nav>

            <main class="mx-auto px-4 py-8 sm:px-8" :class="wide ? 'max-w-none' : 'max-w-7xl'">
                <div v-if="subnav?.side" class="gap-8 lg:flex">
                    <nav class="card mb-6 flex shrink-0 gap-1 overflow-x-auto p-2 lg:sticky lg:top-24 lg:mb-0 lg:block lg:w-60 lg:space-y-0.5 lg:self-start" :aria-label="subnav.label">
                        <p class="hidden px-3 pb-2 pt-1 text-xs font-semibold text-slate-400 lg:block">{{ subnav.label }}</p>
                        <Link v-for="t in subnav.items" :key="t.href" :href="t.href"
                            class="flex shrink-0 items-center gap-2.5 rounded-lg px-3 py-2 text-sm transition"
                            :class="t.active ? 'bg-navy font-semibold text-white' : 'text-slate-600 hover:bg-slate-100'">
                            <component :is="t.icon" class="size-4 shrink-0" /> {{ t.label }}
                        </Link>
                    </nav>
                    <div class="min-w-0 flex-1"><slot /></div>
                </div>
                <slot v-else />
            </main>
        </div>

        <Transition enter-from-class="opacity-0 translate-y-2" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
            <div
                v-if="toast"
                class="fixed bottom-6 start-6 z-50 flex max-w-sm items-start gap-2 rounded-xl px-4 py-3 text-sm text-white shadow-2xl"
                :class="toast.type === 'success' ? 'bg-navy' : 'bg-red-600'"
            >
                <CircleCheck v-if="toast.type === 'success'" class="mt-0.5 size-4 shrink-0 text-sky" />
                <TriangleAlert v-else class="mt-0.5 size-4 shrink-0" />
                {{ toast.text }}
            </div>
        </Transition>
    </div>
</template>
