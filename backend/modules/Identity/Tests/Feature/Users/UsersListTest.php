<?php

declare(strict_types=1);

use Tests\Support\SignsIn;

uses(SignsIn::class);

it('needs users.read', function (array $roles, int $status): void {
    $this->signInAs($roles);

    $this->getJson('/api/v1/users')->assertStatus($status);
})->with([
    'HR' => [['HR'], 403],
    'Auditor' => [['AUDITOR'], 200],
    'IT Admin' => [['IT_ADMIN'], 200],
]);

it('answers 401 when signed out', function (): void {
    $this->getJson('/api/v1/users')->assertUnauthorized();
});

it('lists users as user resources with pagination meta and links', function (): void {
    $this->signInAs(['AUDITOR'], ['username' => 'aaa.auditor']);
    foreach (range(1, 4) as $n) {
        $this->makeUser(['EMPLOYEE'], ['username' => "staff.{$n}"]);
    }

    $response = $this->getJson('/api/v1/users?page[size]=2&page[number]=2')->assertOk();

    expect($response->json('meta.page'))->toBe(['number' => 2, 'size' => 2, 'total' => 5, 'total_pages' => 3])
        ->and(array_column($response->json('data'), 'username'))->toBe(['staff.2', 'staff.3'])
        ->and($response->json('data.0.type'))->toBe('user')
        ->and($response->json('data.0.roles'))->toBe([['code' => 'EMPLOYEE', 'name' => 'Employee']])
        ->and($response->json('links.next'))->toContain('page[number]=3')->toContain('page[size]=2')
        ->and($response->json('links.prev'))->toContain('page[number]=1');
});

it('filters by status and role and searches username and display name', function (): void {
    $this->signInAs(['AUDITOR'], ['username' => 'the.auditor', 'display_name' => 'Audit Person']);
    $this->makeUser(['CASHIER'], ['username' => 'ana.cruz', 'display_name' => 'Ana Cruz']);
    $this->makeUser(['CASHIER'], ['username' => 'ben.reyes', 'display_name' => 'Benjamin Santos', 'status' => 'disabled']);
    $this->makeUser(['HR'], ['username' => 'carla.diaz', 'display_name' => 'Carla Santos']);

    $names = fn (string $query): array => array_column($this->getJson('/api/v1/users?'.$query)->assertOk()->json('data'), 'username');

    expect($names('filter[status]=disabled'))->toBe(['ben.reyes'])
        ->and($names('filter[role]=CASHIER'))->toBe(['ana.cruz', 'ben.reyes'])
        ->and($names('filter[role]=CASHIER&filter[status]=active'))->toBe(['ana.cruz'])
        ->and($names('q=santos'))->toBe(['ben.reyes', 'carla.diaz'])
        ->and($names('q=ANA.c'))->toBe(['ana.cruz'])
        ->and($names('sort=-display_name&filter[role]=CASHIER'))->toBe(['ben.reyes', 'ana.cruz']);
});

it('treats LIKE wildcards in q literally', function (): void {
    $this->signInAs(['AUDITOR'], ['username' => 'the.auditor']);
    $this->makeUser(['CASHIER'], ['username' => 'ana_cruz']);
    $this->makeUser(['CASHIER'], ['username' => 'anaxcruz']);

    expect(array_column($this->getJson('/api/v1/users?q=a_c')->assertOk()->json('data'), 'username'))->toBe(['ana_cruz']);
});

it('rejects unknown filters, sorts and statuses', function (string $query): void {
    $this->signInAs(['AUDITOR']);

    $this->getJson('/api/v1/users?'.$query)->assertStatus(400)->assertJsonPath('code', 'INVALID_QUERY_PARAMETER');
})->with(['filter[email]=x', 'sort=password_hash', 'page[size]=101', 'filter[status]=deleted']);
