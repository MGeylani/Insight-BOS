import {
    LayoutDashboard, ReceiptText, Users, Briefcase, ListChecks, Wallet, UserRound, Package, MessagesSquare, BarChart3,
    ShieldCheck, ScrollText, Building2, Coins, Tags, Hash, Cloud, KeyRound, SquareKanban, Sun, Inbox, Gauge, ClipboardCheck, FileInput, CalendarCheck, Megaphone, Settings, FileUp, Activity, LifeBuoy, Mail, MailPen,
} from '@lucide/vue';

// `match` widens the active state to a whole section (a prefix, or a list of prefixes).
// `soon: true` items are planned modules (later phases) shown greyed out.
// Client portal accounts see only the item marked `portal: true`; other guests (outside collaborators) the items marked `guest: true`.
// `children` are the item's inner pages: a tab strip above the page, or (with `side: true`) a menu beside it.
// `staff: true` hides an item from outside contractors (no attendance or leave for them).
// `flag` shows an item only when that shared page prop is true (decided on the server).
export const navigation = [
    {
        label: 'الرئيسية',
        items: [
            { label: 'لوحة القيادة', href: '/dashboard', icon: LayoutDashboard },
            { label: 'بوابة العميل', href: '/portal', match: '/portal', icon: Building2, portal: true },
            { label: 'عملي', href: '/my-work', match: '/my-work', icon: Sun, perm: 'tasks.view', guest: true },
            { label: 'الوارد', href: '/inbox', icon: Inbox, badge: 'notifications_unread', guest: true },
        ],
    },
    {
        label: 'العمل',
        items: [
            {
                label: 'المهام', href: '/tasks', match: '/tasks', icon: ListChecks, perm: 'tasks.view', guest: true,
                children: [
                    { label: 'المهام', href: '/tasks', icon: ListChecks, exact: true },
                    { label: 'ضغط العمل', href: '/tasks/workload', icon: Gauge, perm: 'tasks.view' },
                    { label: 'جداول الساعات', href: '/tasks/timesheets', icon: ClipboardCheck, perm: 'tasks.approve_time' },
                    { label: 'نماذج الاستقبال', href: '/tasks/forms', icon: FileInput, perm: 'tasks.view' },
                ],
            },
            { label: 'المشاريع', href: '/projects', match: '/projects', icon: Briefcase, perm: 'projects.view' },
            { label: 'العملاء والمبيعات', href: '/crm/leads', match: '/crm', icon: Users, perm: 'crm.view' },
        ],
    },
    {
        label: 'المالية',
        items: [
            { label: 'المالية', href: '/finance', match: '/finance', icon: Wallet, perm: 'finance.view' },
            // Employees without finance access: their own expenses and advances.
            { label: 'مصروفاتي', href: '/finance/expenses', match: '/finance', icon: ReceiptText, perm: 'finance.expense', unless: 'finance.view' },
        ],
    },
    {
        label: 'الفريق',
        items: [
            { label: 'الموارد البشرية', href: '/hr', match: '/hr', icon: UserRound, perm: ['hr.view', 'hr.approve_leave', 'payroll.view'] },
            { label: 'حضوري وإجازاتي', href: '/self/attendance', match: '/self', icon: CalendarCheck, staff: true },
            { label: 'الأصول', href: '/assets', match: '/assets', icon: Package, perm: 'assets.view' },
        ],
    },
    {
        label: 'التواصل',
        items: [
            { label: 'الدردشة', href: '/chat', match: '/chat', icon: MessagesSquare, perm: 'comms.view', badge: 'chat_unread' },
            { label: 'الإعلانات', href: '/announcements', match: '/announcements', icon: Megaphone, badge: 'announcements_unread' },
        ],
    },
    {
        label: 'الإدارة',
        items: [
            { label: 'دليل الاستخدام', href: '/help', icon: LifeBuoy },
            { label: 'التحقق من وثيقة', href: '/verify', match: '/verify', icon: ShieldCheck, flag: 'can_verify' },
            { label: 'التقارير', href: '/reports', match: '/reports', icon: BarChart3, perm: 'reports.view' },
            {
                label: 'الإعدادات', href: '/settings', match: ['/settings', '/admin'], icon: Settings, side: true,
                perm: ['users.view', 'users.manage', 'audit.view', 'settings.manage', 'settings.exchange_rates', 'settings.storage'],
                children: [
                    { label: 'المستخدمون', href: '/admin/users', icon: ShieldCheck, perm: 'users.view' },
                    { label: 'قوالب الصلاحيات', href: '/admin/roles', icon: KeyRound, perm: 'users.manage' },
                    { label: 'سجل التدقيق', href: '/admin/activity', icon: ScrollText, perm: 'audit.view' },
                    { label: 'بيانات الشركة', href: '/settings/company', icon: Building2, perm: 'settings.manage' },
                    { label: 'العملات وأسعار الصرف', href: '/settings/currencies', icon: Coins, perm: 'settings.exchange_rates' },
                    { label: 'تصنيفات الخدمات والضريبة', href: '/settings/service-categories', icon: Tags, perm: 'settings.manage' },
                    { label: 'ترقيم المستندات', href: '/settings/numbering', icon: Hash, perm: 'settings.manage' },
                    { label: 'التخزين السحابي', href: '/settings/storage', icon: Cloud, perm: 'settings.storage' },
                    { label: 'البريد الصادر', href: '/settings/mail', icon: Mail, perm: 'settings.manage' },
                    { label: 'نصوص الرسائل', href: '/settings/mail-texts', icon: MailPen, perm: 'settings.manage' },
                    { label: 'المهام: الحالات والوسوم', href: '/settings/tasks', icon: SquareKanban, perm: 'settings.manage' },
                    { label: 'الاستيراد من Excel', href: '/settings/import', icon: FileUp, perm: 'settings.manage' },
                    { label: 'حالة النظام والنسخ الاحتياطي', href: '/settings/system', icon: Activity, perm: 'settings.manage' },
                ],
            },
        ],
    },
];

/** The settings pages in menu order with the permission each needs (the server sends /settings to the first one allowed). */
export const settingsPages = navigation.at(-1).items.at(-1).children;
