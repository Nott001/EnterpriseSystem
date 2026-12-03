<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\ConsentRegistry;
use Modules\Shared\Domain\Clock;

/** `prv_consents` (spec 12 §2.1 item 4, ADR 037 item 19). Giving an active consent again changes nothing. */
final readonly class DatabaseConsentRegistry implements ConsentRegistry
{
    public const PURPOSES = ['photo'];

    public function __construct(private Clock $clock) {}

    public function give(string $employeeUlid, string $purpose, array $evidence): void
    {
        if ($this->active($employeeUlid, $purpose)) {
            return;
        }
        DB::table('prv_consents')->insert([
            'employee_ulid' => $employeeUlid,
            'purpose' => $purpose,
            'given_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
            'withdrawn_at' => null,
            'evidence' => json_encode($evidence, JSON_THROW_ON_ERROR),
        ]);
    }

    public function active(string $employeeUlid, string $purpose): bool
    {
        return DB::table('prv_consents')->where('employee_ulid', $employeeUlid)->where('purpose', $purpose)->whereNull('withdrawn_at')->exists();
    }
}
