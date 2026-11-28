<?php

return [
    'statuses' => [
        'available' => 'متاح',
        'assigned' => 'في عهدة',
        'maintenance' => 'في الصيانة',
        'disposed' => 'مُستبعد',
    ],
    'conditions' => [
        'new' => 'جديد',
        'good' => 'جيد',
        'fair' => 'مقبول',
        'damaged' => 'تالف',
    ],
    'disposal_methods' => [
        'sold' => 'بيع',
        'scrapped' => 'إتلاف',
        'donated' => 'تبرّع',
        'lost' => 'فُقد',
    ],
    // Days before warranty end to warn the assets team (assets:reminders).
    'warranty_warning_days' => 30,
    'renewal_warning_days' => 7,
    'maintenance_warning_days' => 3,
    'maintenance_types' => ['preventive' => 'وقائية', 'repair' => 'إصلاح', 'inspection' => 'فحص'],
    'subscription_categories' => ['software' => 'برمجيات', 'hosting' => 'استضافة', 'domain' => 'نطاق', 'other' => 'أخرى'],
    'cycles' => ['monthly' => 'شهري', 'yearly' => 'سنوي'],
];
