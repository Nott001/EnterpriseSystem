<?php

declare(strict_types=1);

namespace Modules\Payroll\Domain\Engine;

/**
 * One statutory contribution method (spec 10 §2.2). Each method is a small strategy, so adding a method never
 * touches the others. Amounts are centavos for one contribution period (a month when the rule set projects
 * monthly, otherwise the pay period).
 */
interface Contribution
{
    public function basis(): Basis;

    /** The employee share for $basisCentavos (≥ 0). */
    public function amount(int $basisCentavos): int;
}
