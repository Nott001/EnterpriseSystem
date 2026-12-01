<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * hr_positions (01b §6.3). A position may belong to one department (ADR 028 item 10).
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property string $title
 * @property int|null $department_id
 * @property bool $active
 * @property string $created_at
 * @property string $updated_at
 * @property-read DepartmentRecord|null $department
 */
final class PositionRecord extends Model
{
    protected $table = 'hr_positions';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'department_id' => 'integer'];

    /** @return BelongsTo<DepartmentRecord, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(DepartmentRecord::class, 'department_id');
    }
}
