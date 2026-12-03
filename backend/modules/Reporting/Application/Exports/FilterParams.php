<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Modules\Shared\Application\Exceptions\InvalidQueryParameter;

trait FilterParams
{
    /**
     * params.filter as field => string value.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    private static function filter(array $params): array
    {
        $filter = $params['filter'] ?? [];
        if (! is_array($filter)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'params.filter must be an object.', ['parameter' => 'params.filter']);
        }
        $out = [];
        foreach ($filter as $field => $value) {
            if (! is_string($value) || mb_strlen($value) > 100) {
                throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', "params.filter.{$field} must be text of at most 100 characters.", ['parameter' => "params.filter.{$field}"]);
            }
            $out[(string) $field] = $value;
        }

        return $out;
    }
}
