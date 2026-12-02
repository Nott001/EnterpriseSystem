<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pay_loan_ledger (01b §6.6). Append-only; written only on release, once per (loan, entry).
 *
 * @property int $id
 * @property int $loan_id
 * @property int $entry_id
 * @property int $amount_centavos
 * @property int $balance_after_centavos
 * @property string $posted_at
 */
final class LedgerRecord extends Model
{
    protected $table = 'pay_loan_ledger';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['loan_id' => 'integer', 'entry_id' => 'integer', 'amount_centavos' => 'integer', 'balance_after_centavos' => 'integer'];
}
