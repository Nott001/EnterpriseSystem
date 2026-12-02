<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Sales (spec 09). Columns per 01b §6.5, which wins over the spec's Data section.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_sale_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedSmallInteger('line_no');
            $table->xref('product_ulid');
            $table->code('sku', 40); // snapshot
            $table->str('name', 150); // snapshot
            $table->str('page_name', 64)->nullable(); // snapshot, for "sales by subpage"
            $table->json('attributes')->nullable(); // snapshot of attributes shown on the receipt
            $table->money('unit_price_centavos');
            $table->unsignedInteger('qty');
            $table->money('line_gross_centavos');
            $table->code('discount_code', 32)->nullable();
            $table->code('discount_kind', 32);
            $table->rate('discount_rate_ppm')->default(0);
            $table->money('discount_centavos');
            $table->money('line_net_centavos');
            $table->boolFlag('vat_exempt');
            $table->enc('discount_reference_enc')->nullable(); // senior/PWD ID no. (SPI, CRY-03)
            $table->unsignedInteger('refunded_qty')->default(0);
            $table->unique(['sale_id', 'line_no'], 'uq_pos_sale_lines_sale_id_line_no');
            $table->index('product_ulid', 'idx_pos_sale_lines_product_ulid');
            $table->index('discount_code', 'idx_pos_sale_lines_discount_code');
            $table->foreign('sale_id', 'fk_pos_sale_lines_sale')->references('id')->on('pos_sales')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_sale_lines', 'qty', 'qty BETWEEN 1 AND 9999');
        SchemaMacros::check('pos_sale_lines', 'discount_kind', "discount_kind IN ('none','percent_line','bundle','statutory_senior_pwd')");
        SchemaMacros::check('pos_sale_lines', 'discount_rate_ppm', 'discount_rate_ppm <= 1000000');
        SchemaMacros::check('pos_sale_lines', 'vat_exempt', 'vat_exempt IN (0,1)');
        SchemaMacros::check('pos_sale_lines', 'refunded_qty', 'refunded_qty <= qty');
        SchemaMacros::check('pos_sale_lines', 'unit_price_centavos', 'unit_price_centavos >= 0');
        SchemaMacros::check('pos_sale_lines', 'line_gross_centavos', 'line_gross_centavos >= 0');
        SchemaMacros::check('pos_sale_lines', 'discount_centavos', 'discount_centavos >= 0');
        SchemaMacros::check('pos_sale_lines', 'line_net_centavos', 'line_net_centavos >= 0');
        SchemaMacros::check('pos_sale_lines', 'line_gross', 'line_gross_centavos = unit_price_centavos * qty');
        SchemaMacros::check('pos_sale_lines', 'line_net', 'line_net_centavos = line_gross_centavos - discount_centavos');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_lines');
    }
};
