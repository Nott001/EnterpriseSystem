<?php

declare(strict_types=1);

namespace Modules\Reporting\Contracts;

interface DashboardWidgetRegistry
{
    /** @throws \LogicException When another widget already uses the key. */
    public function register(DashboardWidget $widget): void;

    /**
     * @param  list<string>  $permissions  The caller's permission codes.
     * @return list<DashboardWidget> Widgets those permissions allow, in registration order.
     */
    public function visibleTo(array $permissions): array;
}
