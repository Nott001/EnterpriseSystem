<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Reports;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Shared\Application\Exceptions\Forbidden;

/**
 * The supervisor terminal scope (spec 11 §3.3, ADR 035 item 10): holders of reports.sales_all see every terminal;
 * other holders of reports.sales see only the terminals assigned to them.
 */
final readonly class SalesScope
{
    public const ALL = 'reports.sales_all';

    public function __construct(private CurrentUser $user, private CatalogReader $catalog) {}

    /** @return ?list<string> Null for every terminal; otherwise the assigned terminal ULIDs (possibly none). */
    public function terminals(): ?array
    {
        if ($this->user->can(self::ALL)) {
            return null;
        }
        $ulid = $this->user->identity()?->ulid;

        return $ulid === null ? [] : array_map(fn ($t) => $t->id, $this->catalog->terminalsForUser($ulid));
    }

    /**
     * The terminals a query covers: the filter's terminal (which must be in scope) or the whole scope.
     *
     * @return ?list<string>
     *
     * @throws Forbidden TERMINAL_OUT_OF_SCOPE
     */
    public function narrow(?string $terminalUlid): ?array
    {
        return self::within($this->terminals(), $terminalUlid);
    }

    /**
     * As narrow(), against a scope captured earlier (an export runs without a signed-in user).
     *
     * @param  ?list<string>  $scope
     * @return ?list<string>
     *
     * @throws Forbidden TERMINAL_OUT_OF_SCOPE
     */
    public static function within(?array $scope, ?string $terminalUlid): ?array
    {
        if ($terminalUlid === null) {
            return $scope;
        }
        if ($scope !== null && ! in_array($terminalUlid, $scope, true)) {
            throw new Forbidden('TERMINAL_OUT_OF_SCOPE', 'You can see sales reports only for the terminals assigned to you.');
        }

        return [$terminalUlid];
    }
}
