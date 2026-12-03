<?php

declare(strict_types=1);

namespace Modules\Identity\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** identity.login_attempts: delete attempts older than 90 days by default (spec 05 §4). */
final class LoginAttemptRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'identity.login_attempts';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        return new DisposalResult(
            $this->deleteInBatches($this->eligible($retainDays, $now), 'iam_login_attempts', 'id', $batch),
            'delete',
        );
    }

    private function eligible(int $retainDays, DateTimeImmutable $now): Builder
    {
        return DB::table('iam_login_attempts')
            ->where('attempted_at', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u'));
    }
}
