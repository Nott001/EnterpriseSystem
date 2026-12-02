<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pay_runs (01b §6.6): one regular run per period; a period belongs to one payroll group.
 *
 * @property int $id
 * @property string $ulid
 * @property int $period_id
 * @property string $payroll_group
 * @property int $rule_set_id
 * @property string|null $rule_set_override_reason
 * @property string $status
 * @property int $headcount
 * @property int $gross_centavos
 * @property int $deductions_centavos
 * @property int $net_centavos
 * @property string $created_by
 * @property string|null $submitted_by
 * @property string|null $submitted_at
 * @property string|null $approved_by
 * @property string|null $approved_at
 * @property string|null $rejected_reason
 * @property string|null $released_by
 * @property string|null $released_at
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class RunRecord extends Model
{
    protected $table = 'pay_runs';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['period_id' => 'integer', 'rule_set_id' => 'integer', 'headcount' => 'integer', 'gross_centavos' => 'integer', 'deductions_centavos' => 'integer', 'net_centavos' => 'integer', 'version' => 'integer'];
}
