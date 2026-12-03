<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestDatabase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Requests come from the SPA's own origin, so Sanctum starts a session (ADR 004).
        $this->withServerVariables(['HTTP_REFERER' => 'https://localhost/', 'HTTPS' => 'on']);
    }

    /** Points every connection at the run's own test schema (see TestDatabase). */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $schema = TestDatabase::name();
        $app['config']->set('database.connections.mysql.database', $schema);
        $app['config']->set('database.connections.migrator.database', $schema);
        $app['config']->set('database.connections.readonly.database', $schema);
        $app['config']->set('database.connections.retention.database', $schema);

        return $app;
    }
}
