<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Identity\Contracts\UserAccountExtension;

/** "Terminals this user can operate" on the User Accounts page (spec 08 §3.5, ADR 029 item 3). Read-only. */
final readonly class TerminalsUserAccountExtension implements UserAccountExtension
{
    public function __construct(private CatalogReader $catalog) {}

    public function key(): string
    {
        return 'terminals';
    }

    public function title(): string
    {
        return 'Terminals this user can operate';
    }

    public function permission(): string
    {
        return 'catalog.read';
    }

    public function data(string $userUlid): array
    {
        return ['terminals' => array_map(fn (TerminalSummary $t) => [
            'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'active' => $t->active,
            'profiles' => array_map(fn (array $p) => $p['name'], $t->profiles),
        ], $this->catalog->terminalsForUser($userUlid))];
    }
}
