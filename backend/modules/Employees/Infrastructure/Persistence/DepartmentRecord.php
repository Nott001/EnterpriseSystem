<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * hr_departments (01b §6.3). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property string $name
 * @property bool $active
 * @property string $created_at
 * @property string $updated_at
 */
final class DepartmentRecord extends Model
{
    protected $table = 'hr_departments';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean'];
}
