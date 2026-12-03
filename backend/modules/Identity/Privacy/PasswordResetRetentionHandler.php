<?php

declare(strict_types=1);

namespace Modules\Identity\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** identity.password_resets: delete tokens one day after expiry (spec 05 §4). */
final class PasswordResetRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'identity.password_resets';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        return new DisposalResult(
            $this->deleteInBatches($this->eligible($retainDays, $now), 'iam_password_resets', 'id', $batch),
            'delete',
        );
    }

    private function eligible(int $retainDays, DateTimeImmutable $now): Builder
    {
        $cutoff = $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u');

        return DB::table('iam_password_resets')
            ->where(fn ($q) => $q->where('expires_at', '<', $cutoff)->orWhere('used_at', '<', $cutoff));
    }
}
