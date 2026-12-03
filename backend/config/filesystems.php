<?php

declare(strict_types=1);

/*
| Files are private: local disk for framework scratch space, S3 (MinIO locally, ADR 007) for
| application files. No public disk: uploads are never served from the app domain root (VAL-05).
*/
return [
    'default' => env('FILESYSTEM_DISK', 's3'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'ap-southeast-1'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Audit archives (spec 12 §2.1, ADR 036 item 18): private gzip NDJSON and manifests. Production uses the
        // Spec 13 backups-audit bucket; locally the MinIO bucket under audit/.
        'backups' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'ap-southeast-1'),
            'bucket' => env('AWS_BACKUPS_BUCKET') ?: env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Report exports (spec 11 §4, ADR 035 item 13): private, under exports/{user}/{ulid}. Production uses the
        // Spec 13 exports bucket; locally the MinIO bucket.
        'exports' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'ap-southeast-1'),
            // An empty AWS_EXPORTS_BUCKET (as in .env.example) means the main bucket, not a bucket named ''.
            'bucket' => env('AWS_EXPORTS_BUCKET') ?: env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'root' => 'exports',
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],
    ],

    'links' => [],
];
