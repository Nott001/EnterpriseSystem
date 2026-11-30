<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** GET /settings/{group}. */
final readonly class ReadSettingsGroup
{
    public function __construct(
        private SettingsGroups $groups,
        private SettingsGroupStore $store,
    ) {}

    public function handle(string $group): SettingsGroupView
    {
        $this->groups->definitions($group);

        return $this->groups->view($group, $this->store->rows($group));
    }
}
