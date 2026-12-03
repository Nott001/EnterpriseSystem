<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 12). Retention uses the closing time (ADR 037 item 13); 01b §6.8.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prv_incidents', function (Blueprint $table): void {
            $table->ts('closed_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('prv_incidents', function (Blueprint $table): void {
            $table->dropColumn('closed_at');
        });
    }
};
