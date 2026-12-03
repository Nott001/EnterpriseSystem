<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Identity\Infrastructure\Persistence\TrustedDeviceRepository;
use Modules\Identity\Privacy\LoginAttemptRetentionHandler;
use Modules\Identity\Privacy\PasswordResetRetentionHandler;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Domain\Clock;

/** Daily retention through the rules: login attempts and password reset tokens (spec 05 §4); expired trusted devices. */
final class PurgeIdentityDataCommand extends Command
{
    protected $signature = 'iam:purge';

    protected $description = 'Delete old login attempts, spent password reset tokens and expired trusted devices.';

    public function handle(LoginAttemptRetentionHandler $attempts, PasswordResetRetentionHandler $resets, RetentionRules $rules, Clock $clock, TrustedDeviceRepository $devices): int
    {
        $attemptsRule = $rules->active('identity.login_attempts');
        $resetsRule = $rules->active('identity.password_resets');
        $days = [
            'identity.login_attempts' => $attemptsRule === null ? 90 : $attemptsRule->retainDays,
            'identity.password_resets' => $resetsRule === null ? 1 : $resetsRule->retainDays,
        ];

        $now = $clock->now();
        $a = $attempts->dispose($days['identity.login_attempts'], HeldSubjects::none(), $now, 500)->count;
        $r = $resets->dispose($days['identity.password_resets'], HeldSubjects::none(), $now, 500)->count;
        $d = $devices->purgeExpired($now);
        $this->info("Deleted {$a} login attempts, {$r} reset tokens and {$d} expired trusted devices.");

        return self::SUCCESS;
    }
}
