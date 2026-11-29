<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('migrates fresh, rolls everything back and migrates again (01b §9.3)', function (): void {
    expect(Artisan::call('migrate:fresh', ['--database' => 'migrator', '--force' => true]))->toBe(0);
    expect(Artisan::call('migrate:rollback', ['--database' => 'migrator', '--force' => true]))->toBe(0);
    expect(Schema::connection('migrator')->hasTable('aud_logs'))->toBeFalse();
    expect(Artisan::call('migrate', ['--database' => 'migrator', '--force' => true]))->toBe(0);

    foreach (['aud_logs', 'aud_chain_head', 'sys_settings', 'sys_idempotency_keys', 'sessions', 'jobs', 'failed_jobs'] as $table) {
        expect(Schema::connection('migrator')->hasTable($table))->toBeTrue();
    }
});

it('seeds the audit chain genesis row', function (): void {
    $head = DB::connection('migrator')->table('aud_chain_head')->first();

    expect($head->id)->toBe(1)
        ->and($head->last_log_id)->toBe(0)
        ->and($head->last_hash)->toBe(str_repeat('0', 64));
});
