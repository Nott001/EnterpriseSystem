<?php

declare(strict_types=1);

/*
| Named rate limiters (02 §6, VAL-07, INF-06). Defaults per the API standard; change the numbers here.
| RATE_LIMIT_API_PER_MINUTE overrides the general API limit; only the CI e2e job sets it, because its
| single worker drives one Super Admin session through every test (keep the default elsewhere).
*/
return [
    'login' => ['per_username_ip_per_minute' => 5, 'per_ip_per_minute' => 20],
    'mfa' => ['per_minute' => 5],
    'password-reset' => ['per_minute' => 5],
    'api' => ['per_minute' => (int) env('RATE_LIMIT_API_PER_MINUTE', 120)],
    'pos-sale' => ['per_minute' => 60],
    'exports' => ['per_hour' => 10],
    'uploads' => ['per_hour' => 20],
];
