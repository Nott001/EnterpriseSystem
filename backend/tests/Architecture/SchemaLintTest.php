<?php

declare(strict_types=1);

use Tests\Support\SchemaLinter;
use Tests\Support\TestDatabase;

it('has a schema that follows the database standard (01b §10)', function (): void {
    $violations = array_map(fn ($v) => (string) $v, SchemaLinter::lint(TestDatabase::name()));

    expect($violations)->toBe([]);
});
