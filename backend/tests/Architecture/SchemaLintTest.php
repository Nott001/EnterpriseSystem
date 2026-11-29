<?php

declare(strict_types=1);

use Tests\Support\SchemaLinter;

it('has a schema that follows the database standard (01b §10)', function (): void {
    $violations = array_map(fn ($v) => (string) $v, SchemaLinter::lint('erp_test'));

    expect($violations)->toBe([]);
});
