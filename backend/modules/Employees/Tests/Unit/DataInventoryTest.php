<?php

declare(strict_types=1);

use Modules\Employees\Application\EmployeeFields;

pest()->group('control:DATA-01');

/**
 * DATA-01: docs/privacy/data-inventory.md lists every classified field with the same class as the code.
 *
 * @return array<string, string> field => class, from the table under the given heading.
 */
function inventorySection(string $heading): array
{
    $doc = (string) file_get_contents(dirname(__DIR__, 4).'/../docs/privacy/data-inventory.md');
    $start = strpos($doc, "## {$heading}");
    expect($start)->not->toBeFalse();
    $section = substr($doc, (int) $start + 3);
    $next = strpos($section, "\n## ");
    $section = $next === false ? $section : substr($section, 0, $next);

    $rows = [];
    foreach (explode("\n", $section) as $line) {
        if (preg_match('/^\| `([a-z0-9_]+)` \| (Public|Internal|Confidential|PI|SPI) \|/', $line, $m) === 1) {
            $rows[$m[1]] = $m[2];
        }
    }

    return $rows;
}

it('lists every employee field with the class the code uses', function (): void {
    $documented = inventorySection('Employees (`employee`)');
    $code = array_map(fn ($class) => $class->name, EmployeeFields::classes());

    expect($documented)->toEqual($code);
});

it('lists the user fields the Identity module classifies, with the same class', function (): void {
    $documented = inventorySection('User accounts (`user`)');

    expect($documented['email'] ?? null)->toBe('PI')
        ->and($documented['display_name'] ?? null)->toBe('PI');
});
