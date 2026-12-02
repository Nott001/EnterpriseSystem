<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pos_shifts (01b §6.5). Times come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $terminal_ulid
 * @property string $terminal_code
 * @property string $cashier_user_ulid
 * @property string $status
 * @property string $opened_at
 * @property int $opening_float_centavos
 * @property string|null $closed_at
 * @property int|null $expected_cash_centavos
 * @property int|null $counted_cash_centavos
 * @property int|null $variance_centavos
 * @property string|null $variance_note
 * @property string|null $variance_authorized_by
 * @property string|null $closed_by
 * @property int $version
 */
final class ShiftRecord extends Model
{
    protected $table = 'pos_shifts';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['opening_float_centavos' => 'integer', 'expected_cash_centavos' => 'integer', 'counted_cash_centavos' => 'integer', 'variance_centavos' => 'integer', 'version' => 'integer'];
}
