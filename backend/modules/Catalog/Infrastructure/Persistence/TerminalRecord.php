<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_terminals (01b §6.4). Timestamps come from the Clock, set by the code that writes the row.
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property string $name
 * @property string|null $location
 * @property bool $active
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 */
final class TerminalRecord extends Model
{
    protected $table = 'cat_terminals';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'version' => 'integer'];
}
