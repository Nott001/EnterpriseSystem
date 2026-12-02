<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Sales (spec 09). Columns per 01b §6.5, which wins over the spec's Data section. APPEND-ONLY (build decision, ADR 030).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->code('method', 32);
            $table->money('amount_centavos');
            $table->str('provider', 32)->nullable();
            $table->code('reference_no', 40)->nullable();
            $table->code('card_brand', 16)->nullable();
            $table->char('card_last4', 4)->charset('ascii')->collation('ascii_bin')->nullable();
            // PCI-01: no other card data columns may ever be added (SchemaLinter::POS_PAYMENTS_COLUMNS).
            $table->index('sale_id', 'idx_pos_payments_sale_id');
            $table->index('method', 'idx_pos_payments_method');
            $table->foreign('sale_id', 'fk_pos_payments_sale')->references('id')->on('pos_sales')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_payments', 'method', "method IN ('CASH','CARD_EXTERNAL','EWALLET_EXTERNAL')");
        SchemaMacros::check('pos_payments', 'amount', 'amount_centavos > 0');
        SchemaMacros::check('pos_payments', 'card_last4', "card_last4 IS NULL OR card_last4 REGEXP '^[0-9]{4}$'");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_payments');
    }
};
