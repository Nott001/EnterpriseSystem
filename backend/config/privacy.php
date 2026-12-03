<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Privacy operations (Spec 12, ADR 036)
|--------------------------------------------------------------------------
|
| Defaults and statutory floors the DPO or counsel must confirm. They are
| editable through the Privacy Center; these values only seed and bound it.
|
*/

return [
    // Working days from receipt to the DSAR due date (Mon–Fri, Asia/Manila).
    'dsar_due_working_days' => ['default' => 15, 'min' => 5, 'max' => 30],

    // A rule may not go below these days (ADR 036 item 14).
    'retention_floors' => [
        'payroll.records' => 3650,
        'reporting.payroll_entries' => 3650,
        'sales.discount_references' => 3650,
        'employees.master' => 3650,
        'audit.archive' => 3650,
        'audit.logs' => 365,
    ],

    // Retention runs in batches of this size, one transaction per batch.
    'retention_batch' => 500,

    // Breach reminders, hours after discovery (ADR 036 item 23).
    'breach_reminder_hours' => [24, 48, 66],
    'breach_overdue_hours' => 72,

    // DSAR attachments (ADR 036 item 6).
    'attachment_max_bytes' => 5 * 1024 * 1024,
    'attachment_media_types' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],

    // The anonymous display name prefix. The suffix is HMAC-SHA256(ulid, BLIND_INDEX_KEY)[0..8).
    'anonymized_prefix' => 'ANONYMIZED-',
];
