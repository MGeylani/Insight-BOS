<?php

/*
 * Outgoing mail (phase 8). SMTP is set from «الإعدادات ← البريد الصادر» (stored settings win over .env);
 * mail goes through the outbox (outbox_mails) which the scheduler empties every minute: mail:send.
 */
return [
    'from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@insightpromedia.com'),
    'from_name' => 'Insight Media', // changeable in «البريد الصادر» (MAIL_FROM_NAME in .env is the app name)

    // Outbox: messages per run, attempts before «failed», how long sent mail is kept in the log.
    'batch' => 40,
    'max_attempts' => 5,
    'keep_days' => 30,

    // Daily digest time (the morning task summary goes out at 08:30, so this comes after it).
    'digest_at' => '08:45',

    /*
     * Notification groups a person chooses a channel for: app (in-app only) | mail (in-app + email now)
     * | digest (in-app + one email a day). A kind matches the first group listing it in `kinds`, else by `prefixes`.
     */
    'channels' => [
        'app' => 'داخل النظام فقط',
        'mail' => 'داخل النظام + بريد فوري',
        'digest' => 'داخل النظام + ملخص يومي بالبريد',
    ],
    'groups' => [
        'mentions' => [
            'label' => 'الإسناد والإشارات',
            'hint' => 'مهمة أُسندت إليك، إشارة @ باسمك، تعليق مسند إليك، رسالة خاصة.',
            'default' => 'mail',
            'kinds' => ['task.assigned', 'task.mentioned', 'task.comment_assigned', 'chat.mention', 'chat.dm'],
        ],
        'approvals' => [
            'label' => 'بانتظار اعتمادي',
            'hint' => 'طلبات الإجازة والمصروفات وجداول الساعات التي تعتمدها.',
            'default' => 'mail',
            'kinds' => ['hr.leave_requested', 'finance.expense_submitted', 'timesheet.submitted'],
        ],
        'mine' => [
            'label' => 'قرارات طلباتي',
            'hint' => 'اعتماد أو رفض إجازتك ومصروفك وجدول ساعاتك، تقييم أدائك، العهد المسلّمة لك.',
            'default' => 'mail',
            'kinds' => ['hr.leave_decided', 'finance.expense_decided', 'timesheet.approve', 'timesheet.reject', 'timesheet.reopen', 'assets.assigned'],
            'prefixes' => ['hr.review'],
        ],
        'tasks' => [
            'label' => 'تحديثات المهام',
            'hint' => 'التعليقات وتغيير الحالة والمواعيد والتذكيرات والأتمتة وملخص الصباح.',
            'default' => 'digest',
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
            'hint' => 'الفواتير المتأخرة، مسودات العقود الشهرية، تنبيهات الميزانيات.',
            'default' => 'digest',
            'prefixes' => ['finance.'],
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
            'default' => 'digest',
            'prefixes' => ['assets.'],
        ],
        'chat' => [
            'label' => 'الدردشة',
            'hint' => 'الردود في نقاشاتك وبقية رسائل القنوات.',
            'default' => 'app',
            'prefixes' => ['chat.'],
        ],
        'other' => [
            'label' => 'أخرى',
            'hint' => 'كل ما لم يدخل في المجموعات السابقة.',
            'default' => 'digest',
            'prefixes' => [''],
        ],
    ],

    /*
     * Reminders to clients (each can be switched off in «البريد الصادر»):
     * deliverables waiting for the client's decision (first after N days, then every M days),
     * and overdue invoices on set days past due (with the PDF).
     */
    'client_reminders' => [
        'deliverables' => true,
        'deliverables_after_days' => 2,
        'deliverables_every_days' => 3,
        'invoices' => false,
        'invoice_days' => [3, 14, 30],
    ],
];
