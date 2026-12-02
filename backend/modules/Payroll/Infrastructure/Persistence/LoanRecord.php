<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pay_loans (01b §6.6). Loans and savings deposits (ADR 034 items 7 and 9). The balance changes only on release.
 *
 * @property int $id
 * @property string $ulid
 * @property string $employee_ulid
 * @property string $type
 * @property int $principal_centavos
 * @property int $amortization_centavos
 * @property int $balance_centavos
 * @property int $start_period_id
 * @property string $status
 * @property string $created_by
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class LoanRecord extends Model
{
    protected $table = 'pay_loans';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['principal_centavos' => 'integer', 'amortization_centavos' => 'integer', 'balance_centavos' => 'integer', 'start_period_id' => 'integer', 'version' => 'integer'];
}
