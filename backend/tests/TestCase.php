<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Schema changes run as app_migrator; the application under test connects as app_rw (ADR 014).
     *
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        return [
            '--database' => 'migrator',
            '--drop-views' => false,
            '--seed' => false,
        ];
    }
}
