<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Http\JsonResponse;
use Modules\Payroll\Application\Payslips\PayslipQuery;

/** Payslips (spec 10 §4.2) and My Payslips (§4.5). */
final class PayslipsController
{
    use Responds;

    public function __construct(private readonly PayslipQuery $payslips) {}

    public function show(string $payslip): JsonResponse
    {
        return self::one($this->payslips->show($payslip));
    }

    public function mine(): JsonResponse
    {
        $mine = $this->payslips->mine();

        return self::many($mine ?? [], ['linked' => $mine !== null]);
    }
}
