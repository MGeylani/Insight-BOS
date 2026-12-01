<?php

return [
    // Two-step sign-in required for the system admin and managers (App\Services\Auth\TwoFactor).
    // The switch in «الإعدادات ← بيانات الشركة ← الأمان» overrides this default once saved.
    'two_factor_managers' => (bool) env('TWO_FACTOR_ENFORCE', true),
];
