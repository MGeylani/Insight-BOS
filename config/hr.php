<?php

/*
| HR vocabulary and checklist templates. Labels are Arabic; keys are stored.
*/

return [
    'employment_types' => [
        'full_time' => 'دوام كامل',
        'part_time' => 'دوام جزئي',
        'freelancer' => 'مستقل',
        'intern' => 'متدرب',
    ],

    'statuses' => [
        'onboarding' => 'قيد التهيئة',
        'active' => 'على رأس العمل',
        'offboarding' => 'قيد المغادرة',
        'left' => 'غادر',
    ],

    'pay_types' => [
        'monthly' => 'راتب شهري',
        'hourly' => 'بالساعة',
        'per_task' => 'بالمهمة',
    ],

    'checklist_owners' => [
        'hr' => 'الموارد البشرية',
        'manager' => 'المدير المباشر',
        'employee' => 'الموظف',
        'it' => 'التقنية',
        'finance' => 'المالية',
    ],

    // Checklists: [title, owner, due offset in days from the start (onboarding) or the last day (offboarding)].
    'checklists' => [
        'onboarding' => [
            'title' => 'تهيئة موظف جديد',
            'items' => [
                ['استلام صورة الهوية والعقد الموقّع ورفعها في الوثائق', 'hr', 0],
                ['إنشاء حساب BOS ومنح الصلاحيات المناسبة', 'it', 0],
                ['البريد الإلكتروني وحسابات الأدوات (Adobe، Drive، …)', 'it', 0],
                ['تسليم الجهاز والمعدات وتسجيلها كعهدة', 'it', 1],
                ['التعريف بالفريق وطريقة العمل والهوية البصرية', 'manager', 1],
                ['ضبط ساعات العمل وأيام الدوام في الملف', 'hr', 1],
                ['أول مهمة وخطة الأسبوعين الأولين', 'manager', 3],
                ['مراجعة نهاية فترة التجربة', 'manager', 90],
            ],
        ],
        'offboarding' => [
            'title' => 'مغادرة موظف',
            'items' => [
                ['إعادة إسناد مهامه المفتوحة ومشاريعه', 'manager', -3],
                ['تسليم الملفات وكلمات مرور الحسابات المشتركة', 'employee', -1],
                ['استرداد العهد والأجهزة', 'it', 0],
                ['إيقاف الحسابات والاشتراكات باسمه', 'it', 0],
                ['تسوية السلف والمستحقات', 'finance', 0],
                ['مقابلة المغادرة', 'hr', 0],
            ],
        ],
    ],
];
