<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:LOG-05');

beforeEach(fn () => $this->setUpAuth());

it('alerts SUPER_ADMIN_LOGIN when a Super Admin completes sign-in, without personal data', function (): void {
    $user = $this->makeUser(['SUPER_ADMIN'], ['username' => 'root.admin', 'email' => 'root@example.test', 'display_name' => 'Rootly Admin']);
    $this->enrollMfa($user);
    Log::spy();

    $this->login('root.admin', self::TEST_PASSWORD)->assertJsonPath('data.status', 'mfa_required');
    Log::shouldNotHaveReceived('alert');
    $this->send('POST', '/api/v1/auth/mfa/verify', ['code' => $this->totpNow()])->assertJsonPath('data.status', 'ok');

    Log::shouldHaveReceived('alert')->once()->withArgs(function (string $message, array $context) use ($user): bool {
        $all = $message.json_encode($context);

        return $context['security_alert'] === 'SUPER_ADMIN_LOGIN'
            && $context['user_ulid'] === $user->ulid
            && is_string($context['trace_id'])
            && array_keys($context) === ['security_alert', 'user_ulid', 'trace_id']
            && ! str_contains($all, 'root.admin') && ! str_contains($all, 'root@example.test') && ! str_contains($all, 'Rootly');
    });
});

it('does not alert for other roles', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    Log::spy();

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    Log::shouldNotHaveReceived('alert');
});
