<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pos_readings (01b §6.5). Times come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property int $shift_id
 * @property string $type
 * @property array<string, mixed> $data
 * @property string $generated_by
 * @property string $generated_at
 */
final class ReadingRecord extends Model
{
    protected $table = 'pos_readings';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'shift_id' => 'integer'];
}
