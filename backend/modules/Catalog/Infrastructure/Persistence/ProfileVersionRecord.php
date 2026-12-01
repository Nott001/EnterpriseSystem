<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * cat_profile_versions (01b §6.4). Timestamps come from the Clock, set by the code that writes the row. Append-only (01b §4.4): inserted once, never updated.
 *
 * @property int $id
 * @property int $profile_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property string $snapshot_hash
 * @property string $published_by
 * @property string $published_at
 * @property string|null $note
 */
final class ProfileVersionRecord extends Model
{
    protected $table = 'cat_profile_versions';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['profile_id' => 'integer', 'version' => 'integer', 'snapshot' => 'array'];
}
