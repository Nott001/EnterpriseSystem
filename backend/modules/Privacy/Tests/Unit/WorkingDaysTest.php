<?php

declare(strict_types=1);

use Modules\Privacy\Domain\WorkingDays;

it('counts Monday to Friday after the Manila receipt date and ends the last day at Manila midnight', function (): void {
    // Friday 2026-12-04 18:00 Manila = 10:00 UTC.
    $due = WorkingDays::dueAt(new DateTimeImmutable('2026-12-04T10:00:00Z'), 15, 'Asia/Manila');

    expect($due->format('Y-m-d\TH:i:s.u\Z'))->toBe('2026-12-25T15:59:59.999999Z');
});

it('uses the Manila date, not the UTC date, near midnight', function (): void {
    // Saturday 2026-12-05 00:30 Manila = Friday 16:30 UTC: the first working day is Monday the 7th.
    $due = WorkingDays::dueAt(new DateTimeImmutable('2026-12-04T16:30:00Z'), 1, 'Asia/Manila');

    expect($due->format('Y-m-d'))->toBe('2026-12-07');
});
