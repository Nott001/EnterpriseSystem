<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure;

use Modules\Settings\Application\CachedSettingsReader;
use Modules\Settings\Contracts\Events\SettingsChanged;

/** Drops a changed key from this request's settings cache. */
final class ForgetChangedSetting
{
    public function __construct(private readonly CachedSettingsReader $reader) {}

    public function handle(SettingsChanged $event): void
    {
        $this->reader->forget($event->group, $event->key);
    }
}
