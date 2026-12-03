<?php

declare(strict_types=1);

use App\Logging\RedactSecretsProcessor;
use App\Logging\TraceIdProcessor;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Processor\PsrLogMessageProcessor;

/*
| Structured JSON logs to stderr (LOG-04): php-fpm forwards them to the container log, CloudWatch in
| production. Processors run in order: trace ID, redaction, then placeholder replacement, so a placeholder
| can only ever pull in an already-redacted value.
*/
return [
    'default' => env('LOG_CHANNEL', 'json'),

    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace' => false,
    ],

    'channels' => [
        'json' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'info'),
            'handler' => StreamHandler::class,
            'handler_with' => [
                'stream' => env('LOG_STREAM', 'php://stderr'),
            ],
            'formatter' => JsonFormatter::class,
            'processors' => [
                TraceIdProcessor::class,
                RedactSecretsProcessor::class,
                PsrLogMessageProcessor::class,
            ],
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],
    ],
];
