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
        Schema::create('pos_refunds', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('shift_id');
            $table->code('method', 32);
            $table->code('reference_no', 40)->nullable();
            $table->money('amount_centavos');
            $table->str('reason', 255);
            $table->xref('authorized_by');
            $table->xref('created_by');
            $table->ts('refunded_at');
            $table->index('sale_id', 'idx_pos_refunds_sale_id');
            $table->index('shift_id', 'idx_pos_refunds_shift_id');
            $table->index('refunded_at', 'idx_pos_refunds_refunded_at');
            $table->foreign('sale_id', 'fk_pos_refunds_sale')->references('id')->on('pos_sales')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('shift_id', 'fk_pos_refunds_shift')->references('id')->on('pos_shifts')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_refunds', 'method', "method IN ('CASH','CARD_EXTERNAL','EWALLET_EXTERNAL')");
        SchemaMacros::check('pos_refunds', 'amount', 'amount_centavos > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_refunds');
    }
};
