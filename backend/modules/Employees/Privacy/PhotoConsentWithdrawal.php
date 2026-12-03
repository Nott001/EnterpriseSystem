<?php

declare(strict_types=1);

namespace Modules\Employees\Privacy;

use Modules\Employees\Application\Photos\EmployeePhotos;
use Modules\Shared\Application\Privacy\ConsentWithdrawalHandler;

/** Withdrawing the photo consent deletes the photo (spec 12 §2.1 item 4, ADR 037 item 19). */
final readonly class PhotoConsentWithdrawal implements ConsentWithdrawalHandler
{
    public function __construct(private EmployeePhotos $photos) {}

    public function purpose(): string
    {
        return 'photo';
    }

    public function withdrawn(string $employeeUlid): void
    {
        $this->photos->removeForWithdrawnConsent($employeeUlid);
    }
}
