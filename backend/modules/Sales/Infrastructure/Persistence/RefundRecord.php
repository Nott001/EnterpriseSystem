<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pos_refunds (01b §6.5). Times come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property int $sale_id
 * @property int $shift_id
 * @property string $method
 * @property string|null $reference_no
 * @property int $amount_centavos
 * @property string $reason
 * @property string $authorized_by
 * @property string $created_by
 * @property string $refunded_at
 */
final class RefundRecord extends Model
{
    protected $table = 'pos_refunds';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['sale_id' => 'integer', 'shift_id' => 'integer', 'amount_centavos' => 'integer'];
}
