<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

/*
| Sanctum in SPA cookie mode only (ADR 004, ADR 017): the SPA and the API share one origin, sessions live in
| the database, and no API tokens are issued (no personal_access_tokens table).
*/
return [

    // Hosts whose requests get session cookies and CSRF checks: the app domain, plus localhost and the
    // nginx container name used by local development and the e2e suite.
    'stateful' => array_values(array_unique(array_filter([
        (string) env('APP_DOMAIN', 'erp.example.test'),
        'localhost',
        'nginx',
    ]))),

    'guard' => ['web'],

    'expiration' => null,

    'token_prefix' => '',

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],

];
