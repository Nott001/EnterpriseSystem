<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 12). Disposal evidence: APPEND-ONLY and contains no PI (01b §4.4, §6.8; ADR 037 item 17).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_disposal_log', function (Blueprint $table): void {
            $table->id();
            $table->xref('run_ulid');
            $table->code('category', 48);
            $table->integer('rule_version');
            $table->code('action', 16);
            $table->unsignedInteger('record_count');
            $table->boolean('dry_run')->default(false);
            $table->ts('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_disposal_log');
    }
};
