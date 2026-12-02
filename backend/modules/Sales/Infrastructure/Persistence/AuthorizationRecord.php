<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pos_authorizations (01b §6.5). Times come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $supervisor_user_ulid
 * @property string $action
 * @property int|null $sale_id
 * @property int|null $shift_id
 * @property string $terminal_ulid
 * @property string $expires_at
 * @property string|null $used_at
 * @property string $created_at
 */
final class AuthorizationRecord extends Model
{
    protected $table = 'pos_authorizations';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['sale_id' => 'integer', 'shift_id' => 'integer'];
}
