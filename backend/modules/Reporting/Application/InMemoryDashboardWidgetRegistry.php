<?php

declare(strict_types=1);

namespace Modules\Reporting\Application;

use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Reporting\Contracts\DashboardWidgetRegistry;

/** Filled by module providers at boot (spec 06 §2). Keeps registration order. */
final class InMemoryDashboardWidgetRegistry implements DashboardWidgetRegistry
{
    /** @var array<string, DashboardWidget> */
    private array $widgets = [];

    public function register(DashboardWidget $widget): void
    {
        $key = $widget->key();
        if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) !== 1) {
            throw new \InvalidArgumentException("Dashboard widget key \"{$key}\" must be a snake_case code.");
        }
        if (isset($this->widgets[$key])) {
            throw new \LogicException("A dashboard widget with the key \"{$key}\" is already registered.");
        }
        $this->widgets[$key] = $widget;
    }

    public function visibleTo(array $permissions): array
    {
        return array_values(array_filter(
            $this->widgets,
            fn (DashboardWidget $w): bool => in_array($w->permission(), $permissions, true),
        ));
    }
}
