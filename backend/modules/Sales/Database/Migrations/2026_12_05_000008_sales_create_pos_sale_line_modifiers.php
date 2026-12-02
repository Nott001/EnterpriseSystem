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
        Schema::create('pos_sale_line_modifiers', function (Blueprint $table): void {
            $table->unsignedBigInteger('line_id');
            $table->xref('option_ulid');
            $table->str('name', 64); // snapshot
            $table->money('price_delta_centavos'); // snapshot
            $table->primary(['line_id', 'option_ulid']);
            $table->foreign('line_id', 'fk_pos_sale_line_modifiers_line')->references('id')->on('pos_sale_lines')
                ->cascadeOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_sale_line_modifiers', 'price_delta_centavos', 'price_delta_centavos >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_line_modifiers');
    }
};
