<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature\Http;

use Illuminate\Support\Facades\DB;
use Modules\Settings\Contracts\SettingsSchema;

/** Helpers shared by the Settings HTTP tests. */
final class Support
{
    /** The ETag the API reports for a group right now. */
    public static function etag(string $group): string
    {
        $pairs = [];
        foreach (app(SettingsSchema::class)->group($group) as $definition) {
            $version = DB::table('sys_settings')->where('group', $group)->where('key', $definition->key)->value('version');
            $pairs[$definition->key] = $definition->key.':'.(int) ($version ?? 0);
        }
        ksort($pairs, SORT_STRING);

        return '"'.hash('sha256', implode("\n", $pairs)).'"';
    }

    /** @return list<object> */
    public static function auditRows(string $action): array
    {
        return DB::table('aud_logs')->where('action', $action)->orderBy('id')->get()->all();
    }
}
