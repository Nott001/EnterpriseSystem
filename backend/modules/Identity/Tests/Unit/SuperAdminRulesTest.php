<?php

declare(strict_types=1);

use Modules\Identity\Domain\Roles\SuperAdminRules;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

it('keeps between one and three active Super Admins', function (int $count, bool $ok): void {
    $fn = fn () => SuperAdminRules::assertCountAfterChange($count);

    $ok ? expect($fn)->not->toThrow(DomainRuleViolation::class)
        : expect($fn)->toThrow(fn (DomainRuleViolation $e) => expect($e->errorCode())->toBe('SUPER_ADMIN_LIMIT'));
})->with([[0, false], [1, true], [3, true], [4, false]]);
