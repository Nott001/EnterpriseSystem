<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Settings\Contracts\SettingsReader;

/**
 * The receipt view model (spec 09 §2 step 9, §4, ADR 030 items 10, 11, 16 and 17). Header and footer come from the
 * sale's profile version, falling back to the company settings. A senior/PWD reference shows only its last 4
 * characters, with blank Name and Signature lines. The footer says "This is not an official receipt" unless
 * `pos.bir_accredited` is on with every permit detail entered.
 */
final readonly class ReceiptBuilder
{
    public const NOT_OFFICIAL = 'This is not an official receipt.';

    public function __construct(private CatalogReader $catalog, private SettingsReader $settings) {}

    /** @return array<string, mixed> */
    public function build(SaleRecord $sale, bool $reprint): array
    {
        $profile = $this->catalog->publishedProfile($sale->profile_ulid, $sale->profile_version);
        $setting = fn (string $group, string $key): string => (string) $this->settings->get($group, $key);
        $pick = fn (?string $own, string $fallback): ?string => $own !== null && trim($own) !== '' ? $own : (trim($fallback) === '' ? null : $fallback);

        $lines = DB::table('pos_sale_lines')->where('sale_id', $sale->id)->orderBy('line_no')->get();
        $modifiers = DB::table('pos_sale_line_modifiers')->whereIn('line_id', $lines->pluck('id')->all() ?: [0])->orderBy('line_id')->orderBy('name')->get()->groupBy('line_id');
        $needsSignature = false;
        $outLines = [];
        foreach ($lines as $line) {
            $masked = null;
            if ($line->discount_reference_enc !== null) {
                $masked = '••••'.mb_substr(Crypt::decryptString((string) $line->discount_reference_enc), -4);
                $needsSignature = $needsSignature || $line->discount_kind === 'statutory_senior_pwd';
            }
            $outLines[] = [
                'id' => (int) $line->id, 'line_no' => (int) $line->line_no, 'product_id' => (string) $line->product_ulid,
                'sku' => (string) $line->sku, 'name' => (string) $line->name,
                'attributes' => $line->attributes === null ? [] : json_decode((string) $line->attributes, true, 8, JSON_THROW_ON_ERROR),
                'modifiers' => ($modifiers[$line->id] ?? collect())->map(fn ($m) => ['name' => (string) $m->name, 'price_delta_centavos' => (int) $m->price_delta_centavos])->values()->all(),
                'unit_price_centavos' => (int) $line->unit_price_centavos, 'qty' => (int) $line->qty, 'line_gross_centavos' => (int) $line->line_gross_centavos,
                'discount_code' => $line->discount_code, 'discount_kind' => (string) $line->discount_kind, 'discount_rate_ppm' => (int) $line->discount_rate_ppm,
                'discount_centavos' => (int) $line->discount_centavos, 'line_net_centavos' => (int) $line->line_net_centavos,
                'vat_exempt' => (bool) $line->vat_exempt, 'reference_masked' => $masked, 'refunded_qty' => (int) $line->refunded_qty,
            ];
        }
        $payments = DB::table('pos_payments')->where('sale_id', $sale->id)->orderBy('id')
            ->get(['method', 'amount_centavos', 'provider', 'reference_no', 'card_brand', 'card_last4'])
            ->map(fn ($p) => [
                'method' => (string) $p->method, 'amount_centavos' => (int) $p->amount_centavos, 'provider' => $p->provider,
                'reference_no' => $p->reference_no, 'card_brand' => $p->card_brand, 'card_last4' => $p->card_last4,
            ])->values()->all();

        $permits = ['ptu_number' => $setting('pos', 'ptu_number'), 'accreditation_number' => $setting('pos', 'accreditation_number'),
            'min' => $setting('pos', 'min'), 'serial_number' => $setting('pos', 'serial_number')];
        $official = (bool) $this->settings->get('pos', 'bir_accredited') && ! in_array('', array_map('trim', $permits), true);

        return [
            'sale_id' => $sale->ulid,
            'receipt_no' => $sale->receipt_no,
            'reprint' => $reprint,
            'status' => $sale->status,
            'completed_at' => SalesTime::iso($sale->completed_at),
            'voided_at' => $sale->voided_at === null ? null : SalesTime::iso($sale->voided_at),
            'terminal_code' => $sale->terminal_code,
            'cashier_name' => $sale->cashier_name,
            'profile_name' => $sale->profile_name,
            'company' => [
                'legal_name' => $setting('company', 'legal_name'), 'trade_name' => $setting('company', 'trade_name') ?: null,
                'address' => $setting('company', 'address') ?: null, 'tin' => $setting('company', 'tin') ?: null,
            ],
            'header' => $pick($profile?->receiptHeader, $setting('company', 'receipt_header')),
            'footer' => $pick($profile?->receiptFooter, $setting('company', 'receipt_footer')),
            'tax_mode' => $sale->tax_mode,
            'vat_ppm' => $sale->vat_ppm,
            'lines' => $outLines,
            'totals' => [
                'total_qty' => $sale->total_qty, 'gross_total_centavos' => $sale->gross_total_centavos,
                'discount_total_centavos' => $sale->discount_total_centavos, 'amount_due_centavos' => $sale->amount_due_centavos,
                'vatable_sales_centavos' => $sale->vatable_sales_centavos, 'vat_amount_centavos' => $sale->vat_amount_centavos,
                'vat_exempt_sales_centavos' => $sale->vat_exempt_sales_centavos, 'paid_total_centavos' => $sale->paid_total_centavos,
                'change_centavos' => $sale->change_centavos,
            ],
            'payments' => $payments,
            'signature_lines' => $needsSignature,
            'legal' => $official
                ? ['official' => true, 'text' => null] + $permits
                : ['official' => false, 'text' => self::NOT_OFFICIAL, 'ptu_number' => null, 'accreditation_number' => null, 'min' => null, 'serial_number' => null],
        ];
    }
}
