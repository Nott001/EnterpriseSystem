<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestDatabase;

abstract class TestCase extends BaseTestCase
{
    /** Points every connection at the run's own test schema (see TestDatabase). */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $schema = TestDatabase::name();
        $app['config']->set('database.connections.mysql.database', $schema);
        $app['config']->set('database.connections.migrator.database', $schema);
        $app['config']->set('database.connections.readonly.database', $schema);

        return $app;
    }
}
