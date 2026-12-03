<?php

declare(strict_types=1);

use Pdo\Mysql;

/*
| MySQL 8.4 over verified TLS (ADR 005, ADR 014, CRY-01).
| "mysql" is the application connection (app_rw); "migrator" runs migrations (app_migrator).
*/
$mysql = static fn (string $username, string $password): array => [
    'driver' => 'mysql',
    'host' => env('DB_HOST', 'mysql'),
    'port' => env('DB_PORT', '3306'),
    'database' => env('DB_DATABASE', 'erp_dev'),
    'username' => $username,
    'password' => $password,
    'unix_socket' => '',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_0900_ai_ci',
    'prefix' => '',
    'prefix_indexes' => true,
    'strict' => true,
    'modes' => [
        'STRICT_TRANS_TABLES',
        'NO_ZERO_IN_DATE',
        'NO_ZERO_DATE',
        'ERROR_FOR_DIVISION_BY_ZERO',
        'ONLY_FULL_GROUP_BY',
        'NO_ENGINE_SUBSTITUTION',
    ],
    'timezone' => '+00:00',
    'engine' => 'InnoDB',
    'options' => [
        Mysql::ATTR_SSL_CA => env('DB_SSL_CA'),
        Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true,
    ],
];

return [
    'default' => env('DB_CONNECTION', 'mysql'),

    'connections' => [
        'mysql' => $mysql((string) env('DB_USERNAME', 'app_rw'), (string) env('DB_PASSWORD', '')),
        'migrator' => $mysql((string) env('DB_MIGRATOR_USERNAME', 'app_migrator'), (string) env('DB_MIGRATOR_PASSWORD', '')),
        // Read-only investigations and reporting (01b §7); also used by tests to prove column-level grants.
        'readonly' => $mysql((string) env('DB_READONLY_USERNAME', 'app_readonly'), (string) env('DB_READONLY_PASSWORD', '')),
        // Retention/archive command only (01b §7, spec 12); separate credentials so app_rw cannot delete audit rows.
        'retention' => $mysql((string) env('DB_RETENTION_USERNAME', 'app_retention'), (string) env('DB_RETENTION_PASSWORD', '')),
    ],

    /*
    | Administrative credentials used ONLY by `php artisan db:grants` in local and CI environments
    | (ADR 014). Production grants are applied by infrastructure tooling (spec 13); the command refuses
    | to run in production.
    */
    'admin' => [
        'username' => env('DB_ADMIN_USERNAME', 'root'),
        'password' => env('MYSQL_ROOT_PASSWORD'),
    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],
];
