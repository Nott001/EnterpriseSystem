<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Illuminate\Contracts\Config\Repository as Config;
use Modules\Identity\Application\Roles\MfaRequirement;
use Modules\Identity\Application\Users\UserChangeRecorder;
use Modules\Identity\Contracts\Events\MfaChanged;
use Modules\Identity\Domain\Mfa\RecoveryCodes;
use Modules\Identity\Domain\Mfa\Totp;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Ulid;

/** My Account MFA: enrol (also ADR 018 step 3), disable and regenerate recovery codes (AUTH-05). */
final readonly class MfaEnrollment
{
    public function __construct(
        private Totp $totp,
        private MfaRepository $mfa,
        private RoleRepository $roles,
        private UserRepository $users,
        private TransactionManager $transactions,
        private UserChangeRecorder $recorder,
        private AdvancesLoginStage $stages,
        private Clock $clock,
        private Config $config,
        private MfaRequirement $mfaRequirement,
    ) {}

    /** @return array{secret: string, otpauth_uri: string} */
    public function setup(UserRecord $user): array
    {
        $this->assertNotEnrolled($user);
        $secret = $this->totp->generateSecret();
        $this->mfa->saveSecret($user->id, $secret);

        return ['secret' => $secret, 'otpauth_uri' => $this->totp->otpauthUri((string) $this->config->get('app.name'), $user->username, $secret)];
    }

    /** @return list<string> the recovery codes, shown once */
    public function confirm(UserRecord $user, #[\SensitiveParameter] string $code): array
    {
        $codes = $this->transactions->run(function () use ($user, $code): array {
            // Serialises parallel confirms of the same enrolment.
            $locked = $this->users->lockForUpdate($user->id) ?? $user;
            $state = $this->mfa->get($user->id) ?? throw self::notEnrolled();
            if ($state->isConfirmed()) {
                throw self::alreadyEnrolled();
            }
            $step = $this->totp->verify($state->secret, trim($code), $this->clock->now()->getTimestamp(), $state->lastUsedStep);
            if ($step === null) {
                throw new DomainRuleViolation('AUTH_MFA_INVALID', 'That code is not right. Enter the current code from your authenticator app.', [
                    'errors' => ['code' => ['That code is not right. Enter the current code from your authenticator app.']],
                ]);
            }
            $this->mfa->confirm($user->id, $step);
            $this->users->save($locked); // mfa_enrolled changes, so the user's ETag changes
            $codes = RecoveryCodes::generate();
            $this->mfa->replaceRecoveryCodes($user->id, $codes);
            $this->recorder->audit('mfa.enrolled', $user);
            $this->raise($user, 'enrolled');

            return $codes;
        });
        $this->stages->advance($user);

        return $codes;
    }

    public function disable(UserRecord $user): void
    {
        if ($this->mfaRequirement->requiresMfa($this->roles->rolesOf($user->id))) {
            throw new DomainRuleViolation('AUTH_MFA_REQUIRED', 'One of your roles requires MFA, so it cannot be turned off.');
        }
        $this->transactions->run(function () use ($user): void {
            $locked = $this->users->lockForUpdate($user->id) ?? $user;
            if (! $this->mfa->isConfirmed($user->id)) {
                throw self::notEnrolled();
            }
            $this->mfa->delete($user->id);
            $this->users->save($locked);
            $this->recorder->audit('mfa.disabled', $user);
            $this->raise($user, 'disabled');
        });
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(UserRecord $user): array
    {
        return $this->transactions->run(function () use ($user): array {
            $this->users->lockForUpdate($user->id);
            if (! $this->mfa->isConfirmed($user->id)) {
                throw self::notEnrolled();
            }
            $codes = RecoveryCodes::generate();
            $this->mfa->replaceRecoveryCodes($user->id, $codes);
            $this->recorder->audit('mfa.recovery_codes_regenerated', $user);
            $this->raise($user, 'recovery_codes_regenerated');

            return $codes;
        });
    }

    private function assertNotEnrolled(UserRecord $user): void
    {
        if ($this->mfa->isConfirmed($user->id)) {
            throw self::alreadyEnrolled();
        }
    }

    private function raise(UserRecord $user, string $change): void
    {
        $this->recorder->raise(fn (Ulid $id, \DateTimeImmutable $at) => new MfaChanged($id, $at, $user->ulid, $change));
    }

    private static function alreadyEnrolled(): DomainRuleViolation
    {
        return new DomainRuleViolation('MFA_ALREADY_ENROLLED', 'MFA is already set up. Turn it off first to set it up again.');
    }

    private static function notEnrolled(): DomainRuleViolation
    {
        return new DomainRuleViolation('MFA_NOT_ENROLLED', 'MFA is not set up for this account.');
    }
}
