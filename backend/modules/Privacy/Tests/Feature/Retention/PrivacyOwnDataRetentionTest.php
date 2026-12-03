<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Privacy\Infrastructure\Retention\DsarRetentionHandler;
use Modules\Privacy\Infrastructure\Retention\IncidentRetentionHandler;
use Modules\Shared\Application\Privacy\HeldSubjects;

const POD_ULID = '01JD5Z8Q3N4M6P7R8S9T0V1W2X';

function podDsar(string $ulid, string $closedAt): void
{
    DB::table('prv_dsars')->insert([
        'ulid' => $ulid, 'type' => 'access', 'requester_name_enc' => 'x', 'requester_contact_enc' => 'x',
        'subject_employee_ulid' => POD_ULID, 'received_at' => '2020-01-01 00:00:00.000000',
        'due_at' => '2020-01-31 00:00:00.000000', 'status' => 'completed', 'closed_at' => $closedAt,
        'created_at' => $closedAt, 'updated_at' => $closedAt,
    ]);
}

function podIncident(string $ulid, string $closedAt, string $title): void
{
    DB::table('prv_incidents')->insert([
        'ulid' => $ulid, 'title' => $title, 'category' => 'security', 'severity' => 'low',
        'discovered_at' => '2010-01-01 00:00:00.000000', 'is_personal_data_breach' => false,
        'status' => 'closed', 'closed_at' => $closedAt, 'root_cause' => 'A name', 'created_by' => POD_ULID,
        'created_at' => $closedAt, 'updated_at' => $closedAt,
    ]);
}

it('deletes closed DSARs after five years, keeping newer ones and skipping holds', function (): void {
    $now = new DateTimeImmutable('2026-12-01T00:00:00Z');
    podDsar(str_pad('OLD', 26, '0'), '2020-01-01 00:00:00.000000');
    podDsar(str_pad('NEW', 26, '0'), '2026-01-01 00:00:00.000000');
    podDsar(str_pad('HELD', 26, '0'), '2020-01-01 00:00:00.000000');
    $handler = app(DsarRetentionHandler::class);

    expect($handler->dispose(1825, HeldSubjects::none(), $now, 500)->count)->toBe(2)
        ->and($handler->dispose(1825, HeldSubjects::none(), $now, 500)->count)->toBe(0)
        ->and(DB::table('prv_dsars')->pluck('ulid')->all())->toBe([str_pad('NEW', 26, '0')]);

    $held = new HeldSubjects(['dsar' => [str_pad('NEW', 26, '0')]]);
    expect($handler->count(1825, $held, $now))->toBe(0);
});

it('clears incident free text after ten years and keeps the counts', function (): void {
    $now = new DateTimeImmutable('2026-12-01T00:00:00Z');
    podIncident(str_pad('OLD', 26, '0'), '2010-01-01 00:00:00.000000', 'Maria Dela Cruz leak');
    podIncident(str_pad('NEW', 26, '0'), '2026-01-01 00:00:00.000000', 'Recent incident');
    $handler = app(IncidentRetentionHandler::class);

    expect($handler->dispose(3650, HeldSubjects::none(), $now, 500)->count)->toBe(1)
        ->and($handler->dispose(3650, HeldSubjects::none(), $now, 500)->count)->toBe(0);

    $old = DB::table('prv_incidents')->where('ulid', str_pad('OLD', 26, '0'))->first();
    expect($old->title)->toBe('ANONYMIZED')
        ->and($old->root_cause)->toBeNull()
        ->and($old->severity)->toBe('low')
        ->and(DB::table('prv_incidents')->where('ulid', str_pad('NEW', 26, '0'))->value('title'))->toBe('Recent incident');
});
