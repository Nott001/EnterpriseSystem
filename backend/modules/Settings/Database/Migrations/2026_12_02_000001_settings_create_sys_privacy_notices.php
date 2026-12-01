<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Settings (spec 06). Columns per 01b §6.1. Each published version is kept as published (ADR 026).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sys_privacy_notices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('version')->unique('uq_sys_privacy_notices_version');
            $table->text('body_md');
            $table->ts('published_at');
            $table->xref('published_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sys_privacy_notices');
    }
};
