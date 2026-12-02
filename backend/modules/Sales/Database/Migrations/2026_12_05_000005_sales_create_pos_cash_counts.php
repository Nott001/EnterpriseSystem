<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Sales (spec 09). Columns per 01b §6.5, which wins over the spec's Data section. APPEND-ONLY (build decision, ADR 030): counts are written once at close.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_cash_counts', function (Blueprint $table): void {
            $table->unsignedBigInteger('shift_id');
            $table->unsignedBigInteger('denomination_centavos'); // BIGINT like every *_centavos column (01b §3 lint)
            $table->unsignedInteger('count');
            $table->primary(['shift_id', 'denomination_centavos']);
            $table->foreign('shift_id', 'fk_pos_cash_counts_shift')->references('id')->on('pos_shifts')
                ->cascadeOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_cash_counts', 'denomination', 'denomination_centavos IN (100000,50000,20000,10000,5000,2000,1000,500,100,25)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_cash_counts');
    }
};
