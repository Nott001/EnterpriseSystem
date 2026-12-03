<?php

declare(strict_types=1);

namespace Modules\Employees\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Employees\Application\Photos\EmployeePhotoStorage;
use Modules\Shared\Application\Privacy\AnonymizedName;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\TransactionManager;

/** employees.master: anonymize separated employees ten years after separation (ADR 037 item 26). */
final class EmployeeMasterRetentionHandler extends BatchedRetentionHandler
{
    public function __construct(TransactionManager $transactions, private readonly EmployeePhotoStorage $photos)
    {
        parent::__construct($transactions);
    }

    public function category(): string
    {
        return 'employees.master';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $count = $this->updateInBatches(
            $this->eligible($retainDays, $held, $now)->select(['id', 'ulid', 'photo_key']),
            'hr_employees',
            'id',
            $batch,
            function ($rows) use ($now): void {
                foreach ($rows as $row) {
                    $row = (array) $row;
                    if ($row['photo_key'] !== null) {
                        $this->photos->delete((string) $row['photo_key']);
                    }

                    $name = AnonymizedName::for((string) $row['ulid']);
                    DB::table('hr_employees')->where('id', $row['id'])->update([
                        'first_name' => $name,
                        'middle_name' => null,
                        'surname' => $name,
                        'suffix' => null,
                        'birthdate_enc' => Crypt::encryptString(''),
                        'contact_enc' => null,
                        'city' => null,
                        'province' => null,
                        'zip_code' => null,
                        'sss_enc' => null,
                        'sss_bidx' => null,
                        'tin_enc' => null,
                        'tin_bidx' => null,
                        'philhealth_enc' => null,
                        'pagibig_enc' => null,
                        'bank_account_enc' => null,
                        'emergency_enc' => null,
                        'education_enc' => null,
                        'photo_key' => null,
                        'photo_consent_at' => null,
                        'status' => 'anonymized',
                        'updated_at' => $now->format('Y-m-d H:i:s.u'),
                    ]);
                }
            },
        );

        return new DisposalResult($count, 'anonymize');
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        return DB::table('hr_employees')
            ->where('status', 'separated')
            ->where('date_separated', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d'))
            ->whereNotIn('ulid', $held->ulids('employee'));
    }
}
