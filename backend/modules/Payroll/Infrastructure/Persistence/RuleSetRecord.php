<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * pay_rule_sets (01b §6.6). Timestamps come from the Clock. `row_version` is the ETag version; `version` is the rule set's own version number.
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property int $version
 * @property string $name
 * @property array<string, mixed> $definition
 * @property string $status
 * @property string|null $effective_from
 * @property string $created_by
 * @property string|null $activated_by
 * @property string|null $activated_at
 * @property int $row_version
 * @property string $created_at
 * @property string $updated_at
 */
final class RuleSetRecord extends Model
{
    protected $table = 'pay_rule_sets';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['definition' => 'array', 'version' => 'integer', 'row_version' => 'integer'];
}
