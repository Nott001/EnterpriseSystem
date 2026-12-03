<?php

declare(strict_types=1);

namespace Modules\Identity\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\AnonymizedName;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** identity.accounts: anonymize disabled accounts of separated employees after three years (ADR 036 item 26). */
final class AccountRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'identity.accounts';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $count = $this->updateInBatches(
            $this->eligible($retainDays, $held, $now)->select(['u.id', 'u.ulid', 'u.employee_ulid', 'u.display_name']),
            'iam_users',
            'u.id',
            $batch,
            function ($rows) use ($now): void {
                $ids = [];
                foreach ($rows as $row) {
                    $row = (array) $row;
                    $ids[] = (int) $row['id'];
                    $name = AnonymizedName::for((string) $row['employee_ulid']);
                    DB::table('iam_users')->where('id', $row['id'])->update([
                        'username' => 'anon-'.substr($name, 11),
                        'display_name' => $name,
                        'email_enc' => null,
                        'email_bidx' => null,
                        'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                        'status' => 'disabled',
                        'updated_at' => $now->format('Y-m-d H:i:s.u'),
                    ]);
                }

                DB::table('sessions')->whereIn('user_id', $ids)->delete();
                DB::table('iam_mfa')->whereIn('user_id', $ids)->delete();
                DB::table('iam_recovery_codes')->whereIn('user_id', $ids)->delete();
                DB::table('iam_password_resets')->whereIn('user_id', $ids)->delete();
            },
        );

        return new DisposalResult($count, 'anonymize');
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        $cutoff = $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u');

        return DB::table('iam_users as u')
            ->join('hr_employees as e', 'e.ulid', '=', 'u.employee_ulid')
            ->where('u.status', 'disabled')
            ->whereIn('e.status', ['separated', 'anonymized'])
            ->where('e.date_separated', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d'))
            ->where('u.updated_at', '<=', $cutoff)
            ->where('u.username', 'not like', 'anon-%')
            ->whereNotIn('u.employee_ulid', $held->ulids('employee'));
    }
}
