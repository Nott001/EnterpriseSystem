<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pay_payslips (01b §6.6). Write-once; published on release.
 *
 * @property int $id
 * @property string $ulid
 * @property int $entry_id
 * @property string $payslip_no
 * @property string $employee_ulid
 * @property string $published_at
 */
final class PayslipRecord extends Model
{
    protected $table = 'pay_payslips';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['entry_id' => 'integer'];
}
