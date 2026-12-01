<?php

declare(strict_types=1);

use Modules\Identity\Contracts\UserDirectory;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('lists active users holding any of the permissions, sorted by name', function (): void {
    $cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Zed Cashier']);
    $supervisor = $this->makeUser(['SUPERVISOR'], ['display_name' => 'Ana Supervisor']);
    $this->makeUser(['HR'], ['display_name' => 'Hal HR']);
    $this->makeUser(['CASHIER'], ['display_name' => 'Dee Disabled', 'status' => UserRecord::STATUS_DISABLED]);

    $users = app(UserDirectory::class)->withAnyPermission(['pos.sell', 'pos.authorize']);

    expect(array_keys($users))->toBe([$supervisor->ulid, $cashier->ulid])
        ->and($users[$cashier->ulid])->toBe(['username' => $cashier->username, 'display_name' => 'Zed Cashier'])
        ->and(app(UserDirectory::class)->withAnyPermission([]))->toBe([]);
});
