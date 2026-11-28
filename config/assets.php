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
    // Days before warranty end to warn the assets team (step 5 sends the reminders).
    'warranty_warning_days' => 30,
];
