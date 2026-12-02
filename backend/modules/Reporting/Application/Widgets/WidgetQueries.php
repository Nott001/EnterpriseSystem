<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Illuminate\Database\Query\Builder;

final class WidgetQueries
{
    /**
     * Limits a projection query to the caller's terminals (null = every terminal, [] = none).
     *
     * @param  ?list<string>  $terminals
     */
    public static function scoped(Builder $query, ?array $terminals): Builder
    {
        if ($terminals !== null) {
            $terminals === [] ? $query->whereRaw('1 = 0') : $query->whereIn('terminal_ulid', $terminals);
        }

        return $query;
    }
}
