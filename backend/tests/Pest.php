<?php

declare(strict_types=1);

use Tests\Support\RefreshDatabaseAsMigrator;
use Tests\TestCase;

// Feature and architecture tests boot Laravel and run inside a rolled-back transaction (as app_rw).
pest()->extend(TestCase::class)->use(RefreshDatabaseAsMigrator::class)->in('Feature', 'Architecture', '../modules/*/Tests/Feature');

// Database tests boot Laravel without a wrapping transaction (migrations, concurrency).
pest()->extend(TestCase::class)->in('Database', '../modules/*/Tests/Database');

// Module unit tests (modules/<Module>/Tests/Unit) stay framework-free.
