<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pay_entries (01b §6.6). Inputs, results and the segregation-of-duties trail of one employee in one run.
 *
 * @property int $id
 * @property string $ulid
 * @property int $run_id
 * @property string $employee_ulid
 * @property string $employee_no
 * @property string $employee_name
 * @property string $department_name
 * @property string $position_title
 * @property int $basic_rate_centavos
 * @property int $basic_hours_x100
 * @property int $honorarium_rate_centavos
 * @property int $honorarium_hours_x100
 * @property int $other_rate_centavos
 * @property int $other_hours_x100
 * @property int $gross_centavos
 * @property int $sss_centavos
 * @property int $philhealth_centavos
 * @property int $pagibig_centavos
 * @property int $taxable_centavos
 * @property int $tax_centavos
 * @property int $loans_centavos
 * @property int $other_deductions_centavos
 * @property int $total_deductions_centavos
 * @property int $net_centavos
 * @property string $status
 * @property list<string>|null $warnings
 * @property list<string> $edited_by
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class EntryRecord extends Model
{
    protected $table = 'pay_entries';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['basic_rate_centavos' => 'integer', 'basic_hours_x100' => 'integer', 'honorarium_rate_centavos' => 'integer', 'honorarium_hours_x100' => 'integer', 'other_rate_centavos' => 'integer', 'other_hours_x100' => 'integer', 'gross_centavos' => 'integer', 'sss_centavos' => 'integer', 'philhealth_centavos' => 'integer', 'pagibig_centavos' => 'integer', 'taxable_centavos' => 'integer', 'tax_centavos' => 'integer', 'loans_centavos' => 'integer', 'other_deductions_centavos' => 'integer', 'total_deductions_centavos' => 'integer', 'net_centavos' => 'integer', 'run_id' => 'integer', 'warnings' => 'array', 'edited_by' => 'array', 'version' => 'integer'];
}
