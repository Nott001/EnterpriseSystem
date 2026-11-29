<?php

declare(strict_types=1);

/*
| Named rate limiters (02 §6, VAL-07, INF-06). Defaults per the API standard; change the numbers here.
*/
return [
    'login' => ['per_username_ip_per_minute' => 5, 'per_ip_per_minute' => 20],
    'mfa' => ['per_minute' => 5],
    'password-reset' => ['per_minute' => 5],
    'api' => ['per_minute' => 120],
    'pos-sale' => ['per_minute' => 60],
    'exports' => ['per_hour' => 10],
    'uploads' => ['per_hour' => 20],
];
