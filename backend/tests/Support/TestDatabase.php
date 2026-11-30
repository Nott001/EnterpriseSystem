<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Name of the schema the test run owns. Defaults to erp_test; parallel worktrees set
 * ERP_TEST_DB=erp_test_<suffix> so concurrent runs never share a schema.
 */
final class TestDatabase
{
    public static function name(): string
    {
        $name = getenv('ERP_TEST_DB') ?: 'erp_test';
        if (preg_match('/^erp_test(_[a-z0-9]+)?$/', $name) !== 1) {
            throw new \RuntimeException("ERP_TEST_DB must be erp_test or erp_test_<suffix>, got {$name}.");
        }

        return $name;
    }
}
