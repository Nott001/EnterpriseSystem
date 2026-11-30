<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Identity\Tests\Feature\Users\Support\Fixtures;
use Modules\Identity\Tests\Feature\Users\Support\RecordingPasswordResetLinks;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    $this->resetLinks = RecordingPasswordResetLinks::install();
});

it('creates a user and sends a reset link by default', function (): void {
    $actor = $this->signInAs(['IT_ADMIN']);
    $body = Fixtures::newUserBody();
    unset($body['initial_password']);

    $response = $this->postJson('/api/v1/users', $body)->assertCreated();

    $user = app(UserRepository::class)->findByUsername('ana.cruz');
    expect($user)->not->toBeNull()
        ->and($response->json('data.id'))->toBe($user->ulid)
        ->and($response->json('data.type'))->toBe('user')
        ->and($response->json('data.email'))->toBe('ana@example.test')
        ->and($response->json('data.roles'))->toBe([['code' => 'CASHIER', 'name' => 'Cashier']])
        ->and($response->json('data.must_change_password'))->toBeTrue()
        ->and($response->json('meta'))->not->toHaveKey('one_time_password')
        ->and($this->resetLinks->sentTo)->toBe([$user->ulid])
        ->and($user->created_by)->toBe($actor->ulid)
        ->and($response->headers->get('Location'))->toEndWith('/api/v1/users/'.$user->ulid);
});

it('normalises the username and email it stores', function (): void {
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['username' => ' Ana.Cruz ', 'email' => ' ANA@Example.TEST ']))
        ->assertCreated()
        ->assertJsonPath('data.username', 'ana.cruz')
        ->assertJsonPath('data.email', 'ana@example.test');
});

it('returns a generated one-time password once and never audits or logs it', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.json_encode($e->context);
    });
    $this->signInAs(['IT_ADMIN']);

    $response = $this->postJson('/api/v1/users', Fixtures::newUserBody(['initial_password' => 'generated']))->assertCreated();

    $password = (string) $response->json('meta.one_time_password');
    $user = app(UserRepository::class)->findByUsername('ana.cruz');
    expect(mb_strlen($password))->toBeGreaterThanOrEqual(16)
        ->and(app(PasswordPolicy::class)->violations($password, new PasswordContext('ana.cruz', 'ana@example.test', 'Ana Cruz')))->toBe([])
        ->and(Hash::check($password, $user->password_hash))->toBeTrue()
        ->and($this->resetLinks->sentTo)->toBe([])
        ->and(json_encode(DB::table('aud_logs')->get()))->not->toContain($password);
    expect(implode("\n", $logged))->not->toContain($password);
    $this->getJson('/api/v1/users/'.$user->ulid)->assertOk()->assertJsonMissingPath('meta.one_time_password');
});

it('requires the generated password when there is no email', function (): void {
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['email' => null]))
        ->assertStatus(422)->assertJsonValidationErrors(['initial_password']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['email' => null, 'initial_password' => 'generated']))
        ->assertCreated()->assertJsonPath('data.email', null);
});

it('rejects a username taken in another case', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['username' => 'Ana.Cruz', 'email' => 'other@example.test']))
        ->assertStatus(422)
        ->assertJsonPath('code', 'USERNAME_TAKEN')
        ->assertJsonPath('errors.username.0', 'This username is already taken.');
});

it('rejects an email taken in another case', function (): void {
    $this->signInAs(['IT_ADMIN']);
    $this->makeUser(['EMPLOYEE'], ['username' => 'someone', 'email' => 'ana@example.test']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['email' => 'ANA@example.test ']))
        ->assertStatus(422)
        ->assertJsonPath('code', 'EMAIL_TAKEN')
        ->assertJsonPath('errors.email.0', 'This email is already used by another account.');
});

it('validates the fields', function (): void {
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['username' => 'Bad Name']))
        ->assertStatus(422)->assertJsonValidationErrors(['username']);
    $this->postJson('/api/v1/users', Fixtures::newUserBody(['email' => 'not-an-email', 'roles' => ['NOPE'], 'status' => 'gone', 'employee_id' => 'x']))
        ->assertStatus(422)->assertJsonValidationErrors(['email', 'roles.0', 'status', 'employee_id']);
    $this->postJson('/api/v1/users', Fixtures::newUserBody(['roles' => []]))
        ->assertStatus(422)->assertJsonValidationErrors(['roles']);
});

it('forbids an IT Admin to grant a privileged role', function (): void {
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['roles' => ['PAYROLL_APPROVER'], 'reason' => 'Needed']))
        ->assertStatus(422)->assertJsonPath('code', 'ROLE_GRANT_FORBIDDEN');
    expect(app(UserRepository::class)->findByUsername('ana.cruz'))->toBeNull();
});

it('lets a Super Admin grant a privileged role only with a reason, and stores the reason', function (): void {
    $this->signInAs(['SUPER_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['roles' => ['PAYROLL_APPROVER']]))
        ->assertStatus(422)->assertJsonValidationErrors(['reason']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['roles' => ['PAYROLL_APPROVER', 'EMPLOYEE'], 'reason' => 'Ticket 42']))->assertCreated();

    $user = app(UserRepository::class)->findByUsername('ana.cruz');
    expect(DB::table('iam_user_roles')->where('user_id', $user->id)->pluck('reason')->unique()->all())->toBe(['Ticket 42']);
});

it('audits user.created with the email redacted', function (): void {
    $this->signInAs(['IT_ADMIN']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody(['reason' => 'New hire']))->assertCreated();

    $row = DB::table('aud_logs')->where('action', 'user.created')->first();
    expect($row)->not->toBeNull()
        ->and($row->reason)->toBe('New hire')
        ->and((string) $row->changes)->not->toContain('ana@example.test')->not->toContain('Ana Cruz')
        ->and((string) $row->changes)->toContain('CASHIER')->toContain('ana.cruz');
});

it('needs users.manage', function (): void {
    $this->signInAs(['AUDITOR']);

    $this->postJson('/api/v1/users', Fixtures::newUserBody())->assertForbidden();
});
