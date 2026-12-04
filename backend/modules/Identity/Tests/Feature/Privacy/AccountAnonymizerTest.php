<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\Privacy\AccountAnonymizer;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T00:00:00Z')));
    $this->employee = EmployeeFixtures::employee();
    $this->user = app(UserRepository::class)->create(
        username: 'maria.delacruz',
        displayName: 'Maria Dela Cruz',
        email: 'maria@example.test',
        passwordHash: Hash::make('correct horse battery staple'),
        employeeUlid: $this->employee->ulid,
    );
    $this->subject = new SubjectRef(employeeUlid: $this->employee->ulid, userUlid: $this->user->ulid);
    $this->anonymizer = app(AccountAnonymizer::class);
    $this->rules = app(RetentionRules::class);
});

function identitySessions(int $userId): void
{
    $now = now()->format('Y-m-d H:i:s');
    DB::table('sessions')->insert([
        'id' => 'sess-'.uniqid(), 'user_id' => $userId, 'ip_address' => '127.0.0.1', 'user_agent' => 'test',
        'payload' => 'x', 'last_activity' => time(),
    ]);
    DB::table('iam_mfa')->insert(['user_id' => $userId, 'secret_enc' => Crypt::encryptString('secret'), 'confirmed_at' => $now]);
    DB::table('iam_recovery_codes')->insert(['user_id' => $userId, 'code_hash' => str_repeat('a', 32)]);
    DB::table('iam_password_resets')->insert([
        'user_id' => $userId, 'token_hash' => str_repeat('b', 64), 'expires_at' => $now, 'created_at' => $now,
    ]);
}

it('disables the account, revokes it and replaces its identifiers after retention', function (): void {
    DB::table('hr_employees')->where('id', $this->employee->id)->update([
        'status' => 'separated', 'date_hired' => '2000-01-01', 'date_separated' => '2010-01-01',
    ]);
    identitySessions($this->user->id);

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);
    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::ERASE);

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(1);
    $user = DB::table('iam_users')->where('id', $this->user->id)->first();

    expect($user->status)->toBe('disabled')
        ->and($user->username)->toMatch('/^anon-[0-9a-f]{8}$/')
        ->and($user->display_name)->toStartWith('ANONYMIZED-')
        ->and($user->email_enc)->toBeNull()
        ->and($user->email_bidx)->toBeNull();

    expect(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0)
        ->and(DB::table('iam_mfa')->where('user_id', $this->user->id)->count())->toBe(0)
        ->and(DB::table('iam_recovery_codes')->where('user_id', $this->user->id)->count())->toBe(0)
        ->and(DB::table('iam_password_resets')->where('user_id', $this->user->id)->count())->toBe(0);

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0);
});

it('only disables and revokes while the account is still retained', function (): void {
    DB::table('hr_employees')->where('id', $this->employee->id)->update([
        'status' => 'separated', 'date_hired' => '2024-01-01', 'date_separated' => '2025-06-30',
    ]);
    identitySessions($this->user->id);
    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);

    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::BLOCK);
    $this->anonymizer->apply($this->subject, $plan);

    $user = DB::table('iam_users')->where('id', $this->user->id)->first();
    expect($user->status)->toBe('disabled')
        ->and($user->username)->toBe('maria.delacruz')
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0);
});

it('returns held and leaves the account untouched', function (): void {
    DB::table('hr_employees')->where('id', $this->employee->id)->update(['status' => 'separated', 'date_hired' => '2000-01-01', 'date_separated' => '2010-01-01']);
    $held = new HeldSubjects(['employee' => [$this->employee->ulid]]);
    $before = DB::table('iam_users')->where('id', $this->user->id)->first();

    $plan = $this->anonymizer->plan($this->subject, $held, $this->rules);

    expect($plan->held())->toBeTrue()
        ->and($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0)
        ->and(DB::table('iam_users')->where('id', $this->user->id)->first())->toEqual($before);
});

it('deletes the profile picture and clears its key when it erases the account (ADR 043)', function (): void {
    Storage::fake('s3');
    $key = 'media/avatars/'.str_repeat('c', 32);
    Storage::disk('s3')->put("{$key}-96.webp", 'x');
    Storage::disk('s3')->put("{$key}-256.webp", 'x');
    DB::table('iam_users')->where('id', $this->user->id)->update(['avatar_key' => $key]);
    DB::table('hr_employees')->where('id', $this->employee->id)->update([
        'status' => 'separated', 'date_hired' => '2000-01-01', 'date_separated' => '2010-01-01',
    ]);

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);
    $this->anonymizer->apply($this->subject, $plan);

    expect(DB::table('iam_users')->where('id', $this->user->id)->value('avatar_key'))->toBeNull()
        ->and(Storage::disk('s3')->allFiles())->toBe([]);
});
