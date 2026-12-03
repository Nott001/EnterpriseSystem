<?php

declare(strict_types=1);

use Modules\Shared\Application\Privacy\SubjectRef;

it('needs at least one ULID', function (): void {
    expect(fn () => new SubjectRef(null, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new SubjectRef('', ''))->toThrow(InvalidArgumentException::class);
});

it('carries an employee, a user, or both', function (): void {
    $employee = '01KB0000000000000000000001';
    $user = '01KB0000000000000000000002';

    expect((new SubjectRef($employee, null))->employeeUlid)->toBe($employee)
        ->and((new SubjectRef(null, $user))->userUlid)->toBe($user)
        ->and((new SubjectRef($employee, $user))->userUlid)->toBe($user);
});
