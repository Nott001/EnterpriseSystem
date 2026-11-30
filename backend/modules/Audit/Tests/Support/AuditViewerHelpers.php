<?php

declare(strict_types=1);

namespace Modules\Audit\Tests\Support;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Tests\Support\SignsIn;

/**
 * Audit viewer feature tests: rows written as a given user or the system, and forged rows.
 *
 * @mixin SignsIn
 */
trait AuditViewerHelpers
{
    /**
     * Records one row as the given user (or the system when null).
     *
     * @param  array<string, mixed>  $after
     */
    protected function auditAs(?UserRecord $user, string $action, ?AuditSubject $subject = null, array $after = [], AuditOutcome $outcome = AuditOutcome::Success, ?string $reason = null): string
    {
        if ($user !== null) {
            $this->signInExisting($user);
        } else {
            app('auth')->guard('web')->forgetUser();
        }
        $ulid = app(AuditLogger::class)->record($action, $subject, after: $after, reason: $reason, outcome: $outcome);
        app()->forgetScopedInstances();

        return $ulid;
    }

    protected function signInAuditor(): UserRecord
    {
        $user = $this->signInAs(['AUDITOR'], ['username' => 'audit.lead', 'display_name' => 'Audit Lead']);
        $this->satisfyReauth();

        return $user;
    }

    /** A row added straight to the table (app_rw may INSERT) whose hash does not match its content. */
    protected function forgeAuditRow(string $occurredAt): string
    {
        $last = DB::table('aud_logs')->orderByDesc('id')->first();
        $ulid = '01KB0F0RGED00000000000000'.random_int(0, 9);
        DB::table('aud_logs')->insert([
            'ulid' => $ulid, 'occurred_at' => $occurredAt, 'action' => 'user.created', 'outcome' => 'success',
            'prev_hash' => $last->hash, 'hash' => str_repeat('f', 64),
        ]);

        return $ulid;
    }

    protected function lastAuditRow(string $action): object
    {
        return DB::table('aud_logs')->where('action', $action)->orderByDesc('id')->first();
    }
}
