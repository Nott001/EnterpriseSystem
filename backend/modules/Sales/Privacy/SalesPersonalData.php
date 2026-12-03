<?php

declare(strict_types=1);

namespace Modules\Sales\Privacy;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Application\Privacy\SubjectRows;

/** The sales a user rang up and the overrides they authorised, never customer details. */
final readonly class SalesPersonalData implements PersonalDataProvider
{
    public function module(): string
    {
        return 'sales';
    }

    public function collect(SubjectRef $subject): PersonalDataSet
    {
        if ($subject->userUlid === null) {
            return new PersonalDataSet;
        }

        $sales = DB::table('pos_sales')->where('cashier_user_ulid', $subject->userUlid)
            ->orderBy('completed_at')->orderBy('id')
            ->get(['id', 'ulid', 'receipt_no', 'terminal_code', 'profile_ulid', 'profile_name', 'status', 'gross_total_centavos', 'discount_total_centavos', 'vat_amount_centavos', 'amount_due_centavos', 'change_centavos', 'completed_at']);
        $saleIds = $sales->pluck('id')->all();
        $lines = $saleIds === [] ? collect() : DB::table('pos_sale_lines')->whereIn('sale_id', $saleIds)
            ->orderBy('sale_id')->orderBy('line_no')
            ->get(['sale_id', 'line_no', 'sku', 'name', 'qty', 'unit_price_centavos', 'line_net_centavos', 'discount_code', 'discount_kind']);
        $authorizations = DB::table('pos_authorizations as a')->leftJoin('pos_sales as s', 's.id', '=', 'a.sale_id')
            ->where('a.supervisor_user_ulid', $subject->userUlid)->orderBy('a.created_at')->orderBy('a.id')
            ->get(['a.action', 'a.terminal_ulid', 'a.created_at', 'a.used_at', 's.receipt_no', 's.amount_due_centavos']);

        $saleRows = $sales->map(static fn (object $r): array => (array) $r)->all();
        $lineRows = $lines->map(static fn (object $r): array => (array) $r)->all();
        $authRows = $authorizations->map(static fn (object $r): array => (array) $r)->all();

        return new PersonalDataSet(
            json: ['sales_as_cashier' => $saleRows, 'sale_lines' => $lineRows, 'supervisor_authorizations' => $authRows],
            datasets: ['sales' => SubjectRows::from($sales), 'sale_lines' => SubjectRows::from($lines), 'supervisor_authorizations' => SubjectRows::from($authorizations)],
        );
    }

    public function inventory(): array
    {
        $entries = [];
        foreach (['receipt_no' => 'identifying the sale', 'terminal_code' => 'recording the terminal', 'completed_at' => 'sales reporting'] as $field => $purpose) {
            $entries[] = new InventoryEntry('pos_sales', $field, 'internal', $purpose, 'Legitimate interest', 'sales.transactions', ['sales.read', 'reports.sales']);
        }
        foreach (['gross_total_centavos', 'discount_total_centavos', 'vat_amount_centavos', 'amount_due_centavos', 'change_centavos'] as $field) {
            $entries[] = new InventoryEntry('pos_sales', $field, 'confidential', 'Recording the sale', 'Legitimate interest', 'sales.transactions', ['sales.read', 'reports.sales']);
        }
        foreach (['sku', 'name', 'qty', 'unit_price_centavos', 'line_net_centavos', 'discount_code', 'discount_kind'] as $field) {
            $entries[] = new InventoryEntry('pos_sale_lines', $field, 'internal', 'Recording what was sold', 'Legitimate interest', 'sales.transactions', ['sales.read']);
        }
        $entries[] = new InventoryEntry('pos_authorizations', 'supervisor_user_ulid', 'internal', 'Recording who approved an override', 'Legal obligation', 'sales.authorizations', ['sales.read']);
        $entries[] = new InventoryEntry('pos_authorizations', 'action', 'internal', 'Recording what was approved', 'Legal obligation', 'sales.authorizations', ['sales.read']);

        return $entries;
    }
}
