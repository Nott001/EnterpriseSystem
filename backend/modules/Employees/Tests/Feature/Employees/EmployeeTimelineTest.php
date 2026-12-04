<?php

declare(strict_types=1);

use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('shows employee.updated with the actor name and redacted SPI, newest first', function (): void {
    $employee = EmployeeFixtures::employee();
    $hr = $this->signInAs(['HR'], ['display_name' => 'Hana Reyes']);
    $etag = $this->getJson('/api/v1/employees/'.$employee->ulid)->headers->get('ETag');
    $this->patchJson('/api/v1/employees/'.$employee->ulid, ['tin' => '987-654-321', 'city' => 'Pasig'], ['If-Match' => $etag])->assertOk();

    $entries = $this->getJson('/api/v1/employees/'.$employee->ulid.'/timeline')->assertOk()->json('data');

    expect($entries[0]['action'])->toBe('employee.updated')
        ->and($entries[0]['actor_name'])->toBe('Hana Reyes')
        ->and($entries[0]['changes']['after']['tin'])->toBe('[REDACTED]')
        ->and($entries[0]['changes']['after']['city'])->toBe('Pasig')
        ->and($entries[0]['occurred_at'])->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?Z$/')
        ->and(array_column($entries, 'action'))->toBe(['employee.updated', 'employee.created'])
        ->and(json_encode($entries))->not->toContain('987654321');
});

it('needs employees.read', function (): void {
    $employee = EmployeeFixtures::employee();
    $this->signInAs(['TEST_IT_ADMIN']);

    $this->getJson('/api/v1/employees/'.$employee->ulid.'/timeline')->assertForbidden();
});
