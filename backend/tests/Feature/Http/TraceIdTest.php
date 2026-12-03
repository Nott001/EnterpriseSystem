<?php

declare(strict_types=1);

use Modules\Shared\Domain\Ulid;

pest()->group('control:LOG-04');

it('assigns a fresh ULID trace id to every response', function (): void {
    $first = $this->get('/api/v1/health')->headers->get('X-Trace-Id');
    $second = $this->get('/api/v1/health')->headers->get('X-Trace-Id');

    expect(Ulid::isValid((string) $first))->toBeTrue()
        ->and(Ulid::isValid((string) $second))->toBeTrue()
        ->and($first)->not->toBe($second);
});

it('never takes the trace id from the client', function (): void {
    $response = $this->get('/api/v1/health', ['X-Trace-Id' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X', 'X-Request-Id' => 'abc']);

    expect($response->headers->get('X-Trace-Id'))->not->toBe('01JD5Z8Q3N4M6P7R8S9T0V1W2X')
        ->and(Ulid::isValid((string) $response->headers->get('X-Trace-Id')))->toBeTrue();
});
