<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Reporting\Privacy\ExportRetentionHandler;
use Modules\Shared\Application\Privacy\HeldSubjects;

it('deletes expired export rows and files, keeping newer ones', function (): void {
    Storage::fake('exports');
    Storage::disk('exports')->put('user/old.csv', 'x');
    $now = new DateTimeImmutable('2026-12-01T00:00:00Z');

    foreach ([['old', $now->modify('-25 hours'), 'user/old.csv'], ['new', $now->modify('-1 hour'), null]] as [$name, $at, $key]) {
        DB::table('rpt_exports')->insert([
            'ulid' => str_pad($name, 26, '0'), 'user_ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X', 'report' => 'sales.daily',
            'params' => '{}', 'format' => 'csv', 'reason' => 'Test', 'status' => 'ready', 'file_key' => $key,
            'created_at' => $at->format('Y-m-d H:i:s.u'), 'updated_at' => $at->format('Y-m-d H:i:s.u'),
        ]);
    }

    $handler = app(ExportRetentionHandler::class);
    expect($handler->count(1, HeldSubjects::none(), $now))->toBe(1)
        ->and($handler->dispose(1, HeldSubjects::none(), $now, 500)->count)->toBe(1)
        ->and($handler->dispose(1, HeldSubjects::none(), $now, 500)->count)->toBe(0)
        ->and(DB::table('rpt_exports')->pluck('ulid')->all())->toBe([str_pad('new', 26, '0')]);
    Storage::disk('exports')->assertMissing('user/old.csv');
});
