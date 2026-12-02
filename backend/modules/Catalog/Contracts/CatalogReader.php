<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * What other modules may read from the Catalog (spec 08 §5): published layouts, server-side line pricing from a
 * snapshot version (VAL-07), discount types as published, and terminals.
 */
interface CatalogReader
{
    /** The published layouts of a terminal's profiles, or null when the terminal does not exist. */
    public function layoutForTerminal(string $terminalUlid): ?TerminalLayout;

    /**
     * Prices one line from the given published version, never from the client. With a page, the item placed on that
     * page is used (its price override and custom values); otherwise the first placement in the version.
     *
     * @param  list<string>  $modifierOptionUlids
     *
     * @throws DomainRuleViolation CATALOG_ITEM_NOT_IN_VERSION when the version
     *                             does not contain the product; CATALOG_MODIFIERS_INVALID when the options do not fit its groups.
     */
    public function priceLine(string $profileUlid, int $version, string $productUlid, array $modifierOptionUlids, ?string $pageUlid = null): PricedItem;

    /** A discount type as that version published it (inactive ones included, flagged), or null when the version does not allow the code. */
    public function discountType(string $profileUlid, int $version, string $code): ?DiscountTypeInfo;

    /**
     * A published version of a profile. Without a version: the current one, or null when the profile is archived
     * or was never published. With a version: that version, archived or not, or null when it does not exist.
     */
    public function publishedProfile(string $profileUlid, ?int $version = null): ?PublishedProfile;

    public function terminal(string $terminalUlid): ?TerminalSummary;

    /** @return list<TerminalSummary> Terminals the user is assigned to, by code. */
    public function terminalsForUser(string $userUlid): array;

    public function isAssigned(string $terminalUlid, string $userUlid): bool;
}
