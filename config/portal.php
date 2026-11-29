<?php

/*
 * Client portal vocabulary and defaults. The switches can be changed from Settings ← Company data
 * (keys portal.*); these are the values used until then.
 */
return [
    'deliverable_statuses' => [
        'draft' => 'قيد التحضير',
        'sent' => 'بانتظار العميل',
        'changes' => 'تعديلات مطلوبة',
        'approved' => 'معتمد',
        'cancelled' => 'ملغى',
    ],
    'decisions' => ['approved' => 'اعتماد', 'changes' => 'طلب تعديل'],

    // Rounds of changes included when the contract does not say.
    'default_revision_rounds' => 3,
    // Days a review link stays valid.
    'link_days' => 14,
    // Approving a deliverable tied to a contract payment makes a draft invoice for that payment.
    'invoice_on_approval' => true,
    // Show invoices, balance and the statement in the portal.
    'show_finance' => true,
];
