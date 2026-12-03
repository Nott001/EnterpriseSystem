<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reporting (spec 11). 01b §6.7. Derived data.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_sales_discount_daily', function (Blueprint $table): void {
            $table->date('date');
            $table->xref('terminal_ulid');
            $table->code('discount_code', 32);
            $table->unsignedInteger('line_count')->default(0);
            $table->money('discount_centavos');
            $table->money('vat_exempt_centavos');
            $table->primary(['date', 'terminal_ulid', 'discount_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_sales_discount_daily');
    }
};
