<?php

declare(strict_types=1);

use Modules\Identity\Domain\Roles\RoleGrantRules;
use Modules\Identity\Domain\Roles\RoleInfo;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

pest()->group('control:AC-02');

const GRANT_ACTOR = '01JD5Z8Q3N4M6P7R8S9T0V1W2A';
const GRANT_TARGET = '01JD5Z8Q3N4M6P7R8S9T0V1W2B';

function roleHr(): RoleInfo
{
    return new RoleInfo('HR', false, true);
}

function roleApprover(): RoleInfo
{
    return new RoleInfo('PAYROLL_APPROVER', true, true);
}

function grantCode(callable $fn): ?string
{
    try {
        $fn();

        return null;
    } catch (DomainRuleViolation $e) {
        return $e->errorCode();
    }
}

it('refuses changes to your own roles', function (): void {
    expect(grantCode(fn () => RoleGrantRules::assertCanSetRoles(GRANT_ACTOR, GRANT_ACTOR, ['users.manage', 'users.grant_privileged'], [roleHr()], [], null)))
        ->toBe('USER_SELF_MODIFICATION');
});

it('lets users.manage grant non-privileged roles without a reason', function (): void {
    expect(grantCode(fn () => RoleGrantRules::assertCanSetRoles(GRANT_ACTOR, GRANT_TARGET, ['users.manage'], [roleHr()], [], null)))->toBeNull();
});

it('needs users.grant_privileged to add or remove a privileged role', function (array $new, array $old): void {
    expect(grantCode(fn () => RoleGrantRules::assertCanSetRoles(GRANT_ACTOR, GRANT_TARGET, ['users.manage'], $new, $old, 'Reason.')))
        ->toBe('ROLE_GRANT_FORBIDDEN');
})->with([
    'add' => [[roleApprover()], []],
    'remove' => [[], [roleApprover()]],
]);

it('needs a reason for a privileged change', function (): void {
    $perms = ['users.manage', 'users.grant_privileged'];

    expect(grantCode(fn () => RoleGrantRules::assertCanSetRoles(GRANT_ACTOR, GRANT_TARGET, $perms, [roleApprover()], [], null)))->toBe('VALIDATION')
        ->and(grantCode(fn () => RoleGrantRules::assertCanSetRoles(GRANT_ACTOR, GRANT_TARGET, $perms, [roleApprover()], [], '   ')))->toBe('VALIDATION')
        ->and(grantCode(fn () => RoleGrantRules::assertCanSetRoles(GRANT_ACTOR, GRANT_TARGET, $perms, [roleApprover()], [], 'Approved by the owner.')))->toBeNull();
});

it('does not treat keeping an existing privileged role as a change', function (): void {
    expect(grantCode(fn () => RoleGrantRules::assertCanSetRoles(GRANT_ACTOR, GRANT_TARGET, ['users.manage'], [roleApprover(), roleHr()], [roleApprover()], null)))->toBeNull();
});
