<?php

declare(strict_types=1);

use Tests\TestCase;

// Feature and architecture tests boot the Laravel application.
// Module unit tests (modules/<Module>/Tests/Unit) stay framework-free.

pest()->extend(TestCase::class)->in('Feature', 'Architecture', '../modules/*/Tests/Feature');
