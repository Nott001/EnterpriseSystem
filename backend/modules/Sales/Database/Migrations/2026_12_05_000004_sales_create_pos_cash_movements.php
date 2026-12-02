<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Sales (spec 09). Columns per 01b §6.5, which wins over the spec's Data section. APPEND-ONLY (build decision, ADR 030): app_rw has SELECT and INSERT only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('shift_id');
            $table->code('type', 32);
            $table->money('amount_centavos');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->str('reason', 255)->nullable();
            $table->xref('created_by');
            $table->ts('occurred_at');
            $table->index(['shift_id', 'occurred_at'], 'idx_pos_cash_movements_shift_id_occurred_at');
            $table->index('sale_id', 'idx_pos_cash_movements_sale_id');
            $table->foreign('shift_id', 'fk_pos_cash_movements_shift')->references('id')->on('pos_shifts')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('sale_id', 'fk_pos_cash_movements_sale')->references('id')->on('pos_sales')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_cash_movements', 'type', "type IN ('sale_in','change_out','refund_out','paid_in','paid_out','void_out')");
        SchemaMacros::check('pos_cash_movements', 'amount_centavos', 'amount_centavos >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_cash_movements');
    }
};
