<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Identity\Infrastructure\Persistence\LoginAttemptRepository;
use Modules\Identity\Infrastructure\Persistence\PasswordResetRepository;
use Modules\Shared\Domain\Clock;

/** Daily retention: login attempts after 90 days (spec 05 §4), used or expired reset tokens after 7 days. */
final class PurgeIdentityDataCommand extends Command
{
    protected $signature = 'iam:purge';

    protected $description = 'Delete old login attempts and spent password reset tokens.';

    public function handle(LoginAttemptRepository $attempts, PasswordResetRepository $resets, Clock $clock): int
    {
        $now = $clock->now();
        $a = $attempts->purgeOlderThan($now->modify('-90 days'));
        $r = $resets->purge($now->modify('-7 days'));
        $this->info("Deleted {$a} login attempts and {$r} reset tokens.");

        return self::SUCCESS;
    }
}
