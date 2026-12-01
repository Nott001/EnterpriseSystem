<?php

declare(strict_types=1);

namespace Modules\Reporting\Contracts;

/** One dashboard widget (spec 06 §2). The frontend widgetRegistry renders it by key. */
interface DashboardWidget
{
    /** Stable snake_case key, e.g. "security". */
    public function key(): string;

    /** The permission a user needs to see the widget. */
    public function permission(): string;

    /**
     * A small JSON-safe DTO for the given user. Never secrets; timestamps as ISO 8601 UTC strings.
     *
     * @return array<string, mixed>
     */
    public function data(string $userUlid): array;
}
