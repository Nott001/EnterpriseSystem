<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pay_periods (01b §6.6). Reference rows: written once by period generation, never changed.
 *
 * @property int $id
 * @property string $ulid
 * @property string $payroll_group
 * @property string $code
 * @property string $start_date
 * @property string $end_date
 * @property string $pay_date
 * @property int $cutoff_index
 */
final class PeriodRecord extends Model
{
    protected $table = 'pay_periods';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['cutoff_index' => 'integer'];
}
