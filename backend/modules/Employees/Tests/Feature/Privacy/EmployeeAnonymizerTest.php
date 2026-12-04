<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Employees\Infrastructure\DatabaseEmployeeDirectory;
use Modules\Employees\Privacy\EmployeeAnonymizer;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    Storage::fake('s3');
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T00:00:00Z')));
    $this->employee = EmployeeFixtures::employee();
    $this->subject = new SubjectRef(employeeUlid: $this->employee->ulid);
    $this->anonymizer = app(EmployeeAnonymizer::class);
    $this->rules = app(RetentionRules::class);
});

it('erases the master record, deletes the photo and leaves employment terms alone', function (): void {
    $key = 'media/employees/'.str_repeat('a', 32).'.jpg';
    Storage::disk('s3')->put($key, 'full');
    Storage::disk('s3')->put(substr($key, 0, -4).'-thumb.jpg', 'thumb');
    DB::table('hr_employees')->where('id', $this->employee->id)->update([
        'date_hired' => '2000-01-01', 'date_separated' => '2010-01-01',
        'photo_key' => $key,
        'photo_consent_at' => '2026-01-01 00:00:00.000000',
    ]);
    $before = DB::table('hr_employees')->where('id', $this->employee->id)->first();

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);
    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::ERASE);

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(1);
    $after = DB::table('hr_employees')->where('id', $this->employee->id)->first();

    expect($after->first_name)->toStartWith('ANONYMIZED-')
        ->and($after->surname)->toBe($after->first_name)
        ->and($after->middle_name)->toBeNull()
        ->and($after->sss_enc)->toBeNull()
        ->and($after->sss_bidx)->toBeNull()
        ->and($after->tin_enc)->toBeNull()
        ->and($after->tin_bidx)->toBeNull()
        ->and($after->philhealth_enc)->toBeNull()
        ->and($after->pagibig_enc)->toBeNull()
        ->and($after->contact_enc)->toBeNull()
        ->and($after->emergency_enc)->toBeNull()
        ->and($after->education_enc)->toBeNull()
        ->and($after->bank_account_enc)->toBeNull()
        ->and($after->photo_key)->toBeNull()
        ->and($after->photo_consent_at)->toBeNull()
        ->and($after->status)->toBe('anonymized')
        ->and($after->date_hired)->toBe($before->date_hired)
        ->and($after->date_separated)->toBe($before->date_separated)
        ->and($after->department_id)->toBe($before->department_id)
        ->and($after->basic_rate_centavos)->toBe($before->basic_rate_centavos);

    Storage::disk('s3')->assertMissing($key);
    Storage::disk('s3')->assertMissing(substr($key, 0, -4).'-thumb.jpg');

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0);
    expect(DB::table('hr_employees')->where('id', $this->employee->id)->first())->toEqual($after);
});

it('blocks a separated employee still inside master retention', function (): void {
    DB::table('hr_employees')->where('id', $this->employee->id)->update([
        'status' => 'separated',
        'date_hired' => '2024-01-01', 'date_separated' => '2025-06-30',
    ]);

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);
    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::BLOCK)
        ->and($plan->entries[0]->retainUntil?->format('Y-m-d'))->toBe('2035-06-28');

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(1);
    expect(DB::table('hr_employees')->where('id', $this->employee->id)->value('blocked_at'))->not->toBeNull();
});

it('returns held and changes nothing under an active legal hold', function (): void {
    DB::table('hr_employees')->where('id', $this->employee->id)->update(['status' => 'separated', 'date_hired' => '2000-01-01', 'date_separated' => '2010-01-01']);
    $before = DB::table('hr_employees')->where('id', $this->employee->id)->first();
    $held = new HeldSubjects(['employee' => [$this->employee->ulid]]);

    $plan = $this->anonymizer->plan($this->subject, $held, $this->rules);

    expect($plan->held())->toBeTrue()
        ->and($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0)
        ->and(DB::table('hr_employees')->where('id', $this->employee->id)->first())->toEqual($before);
});

it('hides a blocked employee from HR but not from an Administrator (privacy.manage)', function (): void {
    DB::table('hr_employees')->where('id', $this->employee->id)->update(['blocked_at' => '2026-12-01 00:00:00.000000']);

    $this->signInAs(['HR']);
    $this->getJson('/api/v1/employees/'.$this->employee->ulid)->assertNotFound();

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $this->getJson('/api/v1/employees/'.$this->employee->ulid)->assertOk()->assertJsonPath('data.id', $this->employee->ulid);

    $directory = app(DatabaseEmployeeDirectory::class);
    expect($directory->find($this->employee->ulid))->toBeNull()
        ->and($directory->search('Dela'))->toBe([])
        ->and($directory->roster())->toBe([]);
});
