<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Compliance;

use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Shared\Application\Privacy\InventoryEntry;

/** Builds docs/privacy/data-inventory.md from each module's PersonalDataProvider (DATA-01, ADR 037 item 30). */
final readonly class DataInventory
{
    private const HEADINGS = [
        'employees' => 'Employees (`employee`)',
        'identity' => 'User accounts (`user`)',
        'payroll' => 'Payroll (`pay_`, Spec 10)',
        'sales' => 'Sales (`pos_`, Spec 09)',
        'reporting' => 'Reporting (`rpt_`, Spec 11)',
        'audit' => 'Audit (`aud_`)',
        'privacy' => 'Privacy (`prv_`, Spec 12)',
    ];

    public function __construct(private PrivacyParticipants $participants) {}

    public function render(string $intro): string
    {
        $out = rtrim($intro)."\n";
        $providers = [];
        foreach ($this->participants->providers() as $provider) {
            $providers[$provider->module()] = $provider->inventory();
        }
        foreach (array_keys(self::HEADINGS + $providers) as $module) {
            $entries = $providers[$module] ?? [];
            if ($entries === []) {
                continue;
            }
            $out .= "\n## ".(self::HEADINGS[$module] ?? ucfirst($module))."\n\n"
                ."| Field | Class | Purpose | Lawful basis | Retention | Access |\n|---|---|---|---|---|---|\n";
            foreach ($entries as $e) {
                $out .= self::row($e);
            }
        }

        return $out;
    }

    private static function row(InventoryEntry $e): string
    {
        $cell = static fn (string $v): string => str_replace(['|', "\n"], ['\\|', ' '], $v);

        return sprintf("| `%s` | %s | %s | %s | `%s` | %s |\n", $e->field, $e->classification, $cell($e->purpose), $cell($e->lawfulBasis),
            $e->retentionCategory, $cell(implode(', ', $e->roles)));
    }
}
