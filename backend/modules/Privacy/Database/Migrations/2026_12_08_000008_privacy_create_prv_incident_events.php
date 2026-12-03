<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 12). Incident timeline: APPEND-ONLY (01b §4.4, §6.8). `action` marks reminders (ADR 036 item 20).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_incident_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('incident_id');
            $table->xref('actor_ulid');
            $table->code('action', 32);
            $table->text('note');
            $table->ts('occurred_at');
            $table->index('incident_id', 'idx_prv_incident_events_incident_id');
            $table->foreign('incident_id', 'fk_prv_incident_events_incident')->references('id')->on('prv_incidents')
                ->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_incident_events');
    }
};
