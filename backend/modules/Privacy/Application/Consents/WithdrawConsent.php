<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Consents;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Privacy\ConsentWithdrawalHandler;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/**
 * POST /employees/{id}/consents/{purpose}/withdraw (spec 12 §2.1 item 4, ADR 037 item 19): ends the consent
 * and lets the owning module delete what depended on it (Employees deletes the photo).
 */
final readonly class WithdrawConsent
{
    public function __construct(
        private TransactionManager $transactions,
        private Container $container,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    /** @return array{employee_id: string, purpose: string, given_at: string, withdrawn_at: string} */
    public function handle(string $employeeUlid, string $purpose): array
    {
        return $this->transactions->run(function () use ($employeeUlid, $purpose): array {
            $consent = DB::table('prv_consents')->where('employee_ulid', $employeeUlid)->where('purpose', $purpose)
                ->whereNull('withdrawn_at')->lockForUpdate()->first()
                ?? throw new Conflict('CONSENT_NOT_ACTIVE', 'There is no active consent to withdraw.');
            $now = $this->clock->now();
            DB::table('prv_consents')->where('id', $consent->id)->update(['withdrawn_at' => $now->format('Y-m-d H:i:s.u')]);
            foreach ($this->container->tagged('privacy.consent_withdrawal_handlers') as $handler) {
                if ($handler instanceof ConsentWithdrawalHandler && $handler->purpose() === $purpose) {
                    $handler->withdrawn($employeeUlid);
                }
            }
            $this->audit->record('privacy.consent_withdrawn', new AuditSubject('employee', $employeeUlid), ['active' => true], ['purpose' => $purpose, 'active' => false]);

            return [
                'employee_id' => $employeeUlid,
                'purpose' => $purpose,
                'given_at' => ConsentList::iso((string) $consent->given_at),
                'withdrawn_at' => $now->format('Y-m-d\TH:i:s.v\Z'),
            ];
        });
    }
}
