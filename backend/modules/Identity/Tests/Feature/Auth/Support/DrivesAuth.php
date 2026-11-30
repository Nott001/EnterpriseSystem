<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Auth\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Domain\Mfa\Totp;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\TestCase;

/**
 * Drives the sign-in API like a browser: database sessions, the session cookie carried between requests,
 * and a fresh session store and guard for every request, so nothing survives in memory that a real
 * second request would not see.
 *
 * @mixin TestCase
 */
trait DrivesAuth
{
    public const SESSION_COOKIE = '__Host-session';

    public const MFA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected ?string $sessionId = null;

    protected FrozenClock $clock;

    protected function setUpAuth(string $at = '2026-12-01T00:00:00Z'): void
    {
        $this->clock = new FrozenClock(new \DateTimeImmutable($at));
        $this->app->instance(Clock::class, $this->clock);
        config(['session.driver' => 'database']);
        // The rate limiters are tested elsewhere; these tests send many sign-ins from one address.
        config(['rate-limits.login.per_username_ip_per_minute' => 1000, 'rate-limits.login.per_ip_per_minute' => 1000,
            'rate-limits.mfa.per_minute' => 1000, 'rate-limits.password-reset.per_minute' => 1000]);
        $this->newRequestCycle();
    }

    /** Forgets everything a new PHP request would not have: the session store and the guard's user. */
    protected function newRequestCycle(): void
    {
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->make('auth')->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app->forgetScopedInstances();
    }

    /** @param array<string, mixed> $data */
    public function send(string $method, string $uri, array $data = []): TestResponse
    {
        $this->newRequestCycle();
        $this->withCredentials();
        if ($this->sessionId !== null) {
            $this->withCookie(self::SESSION_COOKIE, $this->sessionId);
        }
        $response = $this->json($method, $uri, $data);
        $cookie = $response->getCookie(self::SESSION_COOKIE);
        if ($cookie !== null) {
            $this->sessionId = (string) $cookie->getValue();
        }

        return $response;
    }

    public function login(string $username, string $password): TestResponse
    {
        return $this->send('POST', '/api/v1/auth/login', ['username' => $username, 'password' => $password]);
    }

    protected function enrollMfa(UserRecord $user, string $secret = self::MFA_SECRET): void
    {
        app(MfaRepository::class)->saveSecret($user->id, $secret);
        DB::table('iam_mfa')->where('user_id', $user->id)->update([
            'confirmed_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
            'last_used_step' => null,
        ]);
    }

    protected function totpNow(string $secret = self::MFA_SECRET): string
    {
        return (new Totp)->codeAt($secret, intdiv($this->clock->now()->getTimestamp(), Totp::PERIOD));
    }

    /** @return array<string, mixed>|null the stored session attributes for the current cookie */
    protected function storedSession(?string $id = null): ?array
    {
        $row = DB::table('sessions')->where('id', $id ?? $this->sessionId)->first();
        if ($row === null) {
            return null;
        }

        /** @var array<string, mixed> */
        return json_decode((string) base64_decode((string) $row->payload), true);
    }

    /** A stored session attribute, by its dotted name (the session nests dotted keys). */
    protected function sessionValue(string $key, ?string $id = null): mixed
    {
        return data_get($this->storedSession($id), $key);
    }

    /** @return list<object> audit rows for an action, oldest first */
    protected function auditRows(string $action): array
    {
        return array_values(DB::table('aud_logs')->where('action', $action)->orderBy('id')->get()->all());
    }
}
