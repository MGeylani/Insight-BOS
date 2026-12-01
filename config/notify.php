<?php

/*
 * Outgoing mail (phase 8). SMTP is set from «الإعدادات ← البريد الصادر» (stored settings win over .env);
 * mail goes through the outbox (outbox_mails) which the scheduler empties every minute: mail:send.
 */
return [
    'from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@insightpromedia.com'),
    'from_name' => 'Insight Media BOS', // changeable in «البريد الصادر» (MAIL_FROM_NAME in .env is not used)

    // Outbox: messages per run, attempts before «failed», how long sent mail is kept in the log.
    'batch' => 40,
    'max_attempts' => 5,
    'keep_days' => 366,

    // Daily digest time (the morning task summary goes out at 08:30, so this comes after it).
    'digest_at' => '08:45',

    /*
     * Notification groups a person chooses a channel for: app (in-app only) | mail (in-app + email now)
     * | digest (in-app + one email a day). A kind matches the first group listing it in `kinds`, else by `prefixes`.
     * `default` is the person's starting choice. Whether email is allowed at all, and to whom (everyone / managers / no one),
     * is set by the admin in «البريد الصادر ← الرسائل التلقائية» (MailSettings::automation()). `locked` = in-app only, always.
     * The daily digest is for managers by default (staff start on in-app only; a manager turns it on from «حسابي»).
     */
    'channels' => [
        'app' => 'داخل النظام فقط',
        'mail' => 'داخل النظام + بريد فوري',
        'digest' => 'داخل النظام + ملخص يومي بالبريد',
    ],
    'groups' => [
        'mentions' => [
            'label' => 'الإسناد والإشارات',
            'hint' => 'مهمة أُسندت إليك، إشارة @ باسمك في مهمة أو قناة، تعليق مسند إليك.',
            'default' => 'mail',
            'kinds' => ['task.assigned', 'task.mentioned', 'task.comment_assigned', 'chat.mention'],
        ],
        'approvals' => [
            'label' => 'بانتظار اعتمادي',
            'hint' => 'طلبات الإجازة والمصروفات وجداول الساعات وكشوف الرواتب وطلبات السلف التي تعتمدها.',
            'default' => 'mail',
            'kinds' => ['hr.leave_requested', 'finance.expense_submitted', 'timesheet.submitted', 'payroll.submitted', 'payroll.advance_requested'],
        ],
        'mine' => [
            'label' => 'قرارات طلباتي',
            'hint' => 'اعتماد أو رفض إجازتك ومصروفك وجدول ساعاتك، تقييم أدائك، العهد المسلّمة لك.',
            'default' => 'mail',
            'kinds' => ['hr.leave_decided', 'finance.expense_decided', 'timesheet.approve', 'timesheet.reject', 'timesheet.reopen', 'assets.assigned', 'payroll.advance_decided'],
            'prefixes' => ['hr.review'],
        ],
        'tasks' => [
            'label' => 'تحديثات المهام',
            'hint' => 'التعليقات وتغيير الحالة والمواعيد والتذكيرات والأتمتة وملخص الصباح.',
            'default' => 'app',
            'prefixes' => ['task.', 'timer.', 'timesheet.'],
        ],
        'portal' => [
            'label' => 'العملاء والتسليمات',
            'hint' => 'قرار العميل على تسليم، تعليقاته، طلباته الجديدة من البوابة.',
            'default' => 'mail',
            'prefixes' => ['portal.'],
        ],
        'announcements' => [
            'label' => 'الإعلانات والتعاميم',
            'hint' => 'إعلان جديد أو معدَّل وتذكير تأكيد الاطلاع.',
            'default' => 'mail',
            'prefixes' => ['announcement.'],
        ],
        'finance' => [
            'label' => 'المالية',
            'hint' => 'الفواتير المتأخرة، مسودات العقود الشهرية، تنبيهات الميزانيات، الرواتب الجاهزة للصرف.',
            'default' => 'app',
            'prefixes' => ['finance.', 'payroll.'],
        ],
        'sales' => [
            'label' => 'تذكيرات المبيعات',
            'hint' => 'موعد نشاط في CRM (اتصال، اجتماع، متابعة).',
            'default' => 'mail',
            'prefixes' => ['crm.'],
        ],
        'assets' => [
            'label' => 'الأصول والاشتراكات',
            'hint' => 'تجديد اشتراك، صيانة مستحقة، ضمان ينتهي، حجوزات.',
            'default' => 'app',
            'prefixes' => ['assets.'],
        ],
        'chat' => [
            'label' => 'الدردشة',
            'hint' => 'الرسائل الخاصة والردود ورسائل القنوات: داخل النظام فقط.',
            'default' => 'app',
            'locked' => true,
            'prefixes' => ['chat.'],
        ],
        'other' => [
            'label' => 'أخرى',
            'hint' => 'كل ما لم يدخل في المجموعات السابقة.',
            'default' => 'app',
            'prefixes' => [''],
        ],
    ],

    /*
     * Reminders to clients (each can be switched off in «البريد الصادر»):
     * deliverables waiting for the client's decision (first after N days, then every M days),
     * and overdue invoices on set days past due (with the PDF).
     */
    // Defaults of «الرسائل التلقائية»: audience of the notification emails per group, and of the daily digest.
    'automation' => [
        'enabled' => true,
        'audience' => 'all',          // all | managers | off (per group, changeable)
        'digest' => 'managers',       // all | managers | off
    ],

    'client_reminders' => [
        'deliverables' => true,
        'deliverables_after_days' => 2,
        'deliverables_every_days' => 3,
        'invoices' => false,
        'invoice_days' => [3, 14, 30],
        // The monthly report (phase 10) on the 1st, with the PDF: off until the admin turns it on.
        'monthly_report' => false,
    ],
];
