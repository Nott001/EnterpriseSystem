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
        Schema::create('pos_refund_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('refund_id');
            $table->unsignedBigInteger('sale_line_id');
            $table->unsignedInteger('qty');
            $table->money('amount_centavos');
            $table->primary(['refund_id', 'sale_line_id']);
            $table->index('sale_line_id', 'idx_pos_refund_lines_sale_line_id');
            $table->foreign('refund_id', 'fk_pos_refund_lines_refund')->references('id')->on('pos_refunds')
                ->cascadeOnDelete()->restrictOnUpdate();
            $table->foreign('sale_line_id', 'fk_pos_refund_lines_sale_line')->references('id')->on('pos_sale_lines')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_refund_lines', 'qty', 'qty BETWEEN 1 AND 9999');
        SchemaMacros::check('pos_refund_lines', 'amount_centavos', 'amount_centavos >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_refund_lines');
    }
};
