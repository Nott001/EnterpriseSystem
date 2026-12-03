<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 12). DSAR timeline: APPEND-ONLY (01b §4.4, §6.8).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_dsar_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('dsar_id');
            $table->xref('actor_ulid');
            $table->code('action', 32);
            $table->str('note', 500)->nullable();
            $table->ts('occurred_at');
            $table->index('dsar_id', 'idx_prv_dsar_events_dsar_id');
            $table->foreign('dsar_id', 'fk_prv_dsar_events_dsar')->references('id')->on('prv_dsars')
                ->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_dsar_events');
    }
};
