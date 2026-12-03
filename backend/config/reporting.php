<?php

declare(strict_types=1);

// Reporting (spec 11, ADR 035).
return [
    // Projections and report dates use this calendar (ADR 035 item 2). Changing it needs `reporting:rebuild all`.
    'timezone' => 'Asia/Manila',

    // Exports (spec 11 §4): more rows are refused, never cut short.
    'export_max_rows' => 100000,
    // "PDF" print views (ADR 035 item 14).
    'print_max_rows' => 5000,
    'export_ttl_hours' => 24,

    // A review is due when none was signed off within this many days (ADR 035 item 18).
    'access_review_interval_days' => 90,
];
