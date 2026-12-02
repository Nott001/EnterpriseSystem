<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reporting (spec 11). 01b §6.7. One marker per projected fact (ADR 035 item 5): the fact's ULID and the listener.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_processed_events', function (Blueprint $table): void {
            $table->xref('event_ulid'); // CHAR(26): the 01b §10 lint for *_ulid wins over §6.7's CODE(26)
            $table->code('listener', 64);
            $table->ts('processed_at');
            $table->primary(['event_ulid', 'listener']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_processed_events');
    }
};
