<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pos_sales (01b §6.5). Times come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $receipt_no
 * @property string $terminal_ulid
 * @property string $terminal_code
 * @property int $shift_id
 * @property string $cashier_user_ulid
 * @property string $cashier_name
 * @property string $profile_ulid
 * @property string $profile_name
 * @property int $profile_version
 * @property string $tax_mode
 * @property int $vat_ppm
 * @property int $total_qty
 * @property int $gross_total_centavos
 * @property int $discount_total_centavos
 * @property int $amount_due_centavos
 * @property int $vatable_sales_centavos
 * @property int $vat_amount_centavos
 * @property int $vat_exempt_sales_centavos
 * @property int $paid_total_centavos
 * @property int $change_centavos
 * @property string $status
 * @property string $completed_at
 * @property string|null $voided_at
 * @property string|null $void_reason
 * @property string|null $void_authorized_by
 */
final class SaleRecord extends Model
{
    protected $table = 'pos_sales';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['shift_id' => 'integer', 'profile_version' => 'integer', 'vat_ppm' => 'integer', 'total_qty' => 'integer', 'gross_total_centavos' => 'integer', 'discount_total_centavos' => 'integer', 'amount_due_centavos' => 'integer', 'vatable_sales_centavos' => 'integer', 'vat_amount_centavos' => 'integer', 'vat_exempt_sales_centavos' => 'integer', 'paid_total_centavos' => 'integer', 'change_centavos' => 'integer'];
}
