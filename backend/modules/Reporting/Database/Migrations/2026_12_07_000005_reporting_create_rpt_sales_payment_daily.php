<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reporting (spec 11). 01b §6.7. Derived data; amounts are net of change (ADR 035 item 3).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_sales_payment_daily', function (Blueprint $table): void {
            $table->date('date');
            $table->xref('terminal_ulid');
            $table->code('method', 32);
            $table->unsignedInteger('payment_count')->default(0);
            $table->money('amount_centavos');
            $table->primary(['date', 'terminal_ulid', 'method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_sales_payment_daily');
    }
};
