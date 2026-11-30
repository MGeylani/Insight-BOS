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
    // Approval does not draft invoices: the account manager issues the invoice, and issued ones show in the portal as due.
    'invoice_on_approval' => false,
    // Moving a project task to this status sends its latest files to the client as a deliverable.
    'auto_deliver' => true,
    'auto_deliver_status' => 'بانتظار العميل',
    // Show invoices, balance and the statement in the portal.
    'show_finance' => true,
];
