<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** A settings group as the API shows it: every defined key's effective value, plus the group's ETag. */
final readonly class SettingsGroupView
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(
        public string $group,
        public array $values,
        public string $etag,
    ) {}
}
