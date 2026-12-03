<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 12). A hold is released, never deleted, so the record of it stays (ADR 036 item 16).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_legal_holds', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('subject_type', 64);
            $table->xref('subject_ulid');
            $table->str('reason', 500);
            $table->xref('placed_by');
            $table->ts('placed_at');
            $table->xref('released_by', nullable: true);
            $table->ts('released_at')->nullable();
            $table->index(['subject_type', 'subject_ulid'], 'idx_prv_legal_holds_subject_type_subject_ulid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_legal_holds');
    }
};
