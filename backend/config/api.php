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
        // Settings (spec 06): the logo appears on the sign-in page and receipts; the privacy notice is linked
        // from the sign-in page (DATA-02).
        'GET api/v1/company/logo',
        'GET api/v1/privacy/notice',
    ],
    // Routes that take multipart/form-data instead of JSON (02 §2: multipart only on upload endpoints).
    'upload_routes' => [
        'POST api/v1/settings/company/logo',
        // Employees (spec 07): the photo upload; the route parameter is named {employee}.
        'POST api/v1/employees/{employee}/photo',
        // Catalog (spec 08, ADR 029 item 9): product images and profile logos.
        'POST api/v1/catalog/products/{product}/image',
        'POST api/v1/catalog/profiles/{profile}/logo',
        // Privacy (spec 12, ADR 037 item 6): DSAR attachments.
        'POST api/v1/privacy/dsars/{dsar}/attachments',
        // Identity (ADR 043): the account holder's profile picture.
        'POST api/v1/me/avatar',
    ],
];
