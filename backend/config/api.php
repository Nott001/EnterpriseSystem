<?php

declare(strict_types=1);

/*
| API platform settings (02). Problem `type` URLs are https://{APP_DOMAIN}/problems/<kebab-code> (ADR 016).
*/
return [
    'problem_base_url' => 'https://'.env('APP_DOMAIN', 'erp.example.test').'/problems/',

    // `METHOD uri` pairs that need no permission middleware (AC-01 route audit). Everything else does.
    'public_routes' => [
        'GET api/v1/health',
        'GET api/v1/health/ready',
        // Identity (spec 05): signing in and recovering a password happen before there is a user.
        'GET api/v1/auth/csrf',
        'POST api/v1/auth/login',
        'POST api/v1/auth/password/forgot',
        'POST api/v1/auth/password/reset',
    ],
];
