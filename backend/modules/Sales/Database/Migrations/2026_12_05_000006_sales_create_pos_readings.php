<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Sales (spec 09). Columns per 01b §6.5, which wins over the spec's Data section. APPEND-ONLY (build decision, ADR 030): a reading never changes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_readings', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('shift_id');
            $table->code('type', 32);
            $table->json('data');
            $table->xref('generated_by');
            $table->ts('generated_at');
            // One Z-reading per shift (01b §6.5).
            $table->unsignedBigInteger('z_key')->nullable()->virtualAs("IF(type = 'Z', shift_id, NULL)")->unique('uq_pos_readings_z_key');
            $table->index('shift_id', 'idx_pos_readings_shift_id');
            $table->foreign('shift_id', 'fk_pos_readings_shift')->references('id')->on('pos_shifts')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_readings', 'type', "type IN ('X','Z')");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_readings');
    }
};
