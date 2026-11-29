<?php

declare(strict_types=1);

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Ulid;

it('accepts a valid ULID', function (): void {
    $ulid = new Ulid('01JD5Z8Q3N4M6P7R8S9T0V1W2X');

    expect((string) $ulid)->toBe('01JD5Z8Q3N4M6P7R8S9T0V1W2X')
        ->and(Ulid::isValid('01JD5Z8Q3N4M6P7R8S9T0V1W2X'))->toBeTrue()
        ->and($ulid->equals(new Ulid('01JD5Z8Q3N4M6P7R8S9T0V1W2X')))->toBeTrue();
});

it('rejects malformed ULIDs', function (string $value): void {
    try {
        new Ulid($value);
        $this->fail('Expected DomainRuleViolation');
    } catch (DomainRuleViolation $e) {
        expect($e->errorCode())->toBe('INVALID_ULID');
    }
})->with([
    'lowercase' => '01jd5z8q3n4m6p7r8s9t0v1w2x',
    'too short' => '01JD5Z8Q3N4M6P7R8S9T0V1W2',
    'too long' => '01JD5Z8Q3N4M6P7R8S9T0V1W2XY',
    'contains I' => '01JD5Z8Q3N4M6P7R8S9T0V1W2I',
    'contains L' => '01JD5Z8Q3N4M6P7R8S9T0V1W2L',
    'contains O' => '01JD5Z8Q3N4M6P7R8S9T0V1W2O',
    'contains U' => '01JD5Z8Q3N4M6P7R8S9T0V1W2U',
    'first char above 7' => '81JD5Z8Q3N4M6P7R8S9T0V1W2X',
    'empty' => '',
]);
