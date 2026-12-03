<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reporting (spec 11). 01b §6.7. Derived data: rebuildable with reporting:rebuild. Dates are Asia/Manila (ADR 035 item 2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_sales_daily', function (Blueprint $table): void {
            $table->date('date');
            $table->xref('terminal_ulid');
            $table->xref('profile_ulid');
            $table->xref('cashier_user_ulid');
            $table->code('terminal_code', 16);
            $table->str('profile_name', 100);
            $table->str('cashier_name', 100);
            $table->unsignedInteger('sale_count')->default(0);
            $table->unsignedInteger('qty')->default(0);
            $table->money('gross_centavos');
            $table->money('discount_centavos');
            $table->money('net_centavos');
            $table->money('vatable_centavos');
            $table->money('vat_centavos');
            $table->money('vat_exempt_centavos');
            $table->unsignedInteger('void_count')->default(0);
            $table->money('void_centavos');
            $table->unsignedInteger('refund_count')->default(0);
            $table->money('refund_centavos');
            $table->primary(['date', 'terminal_ulid', 'profile_ulid', 'cashier_user_ulid']);
            $table->index(['profile_ulid', 'date'], 'idx_rpt_sales_daily_profile_ulid_date');
            $table->index(['cashier_user_ulid', 'date'], 'idx_rpt_sales_daily_cashier_user_ulid_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_sales_daily');
    }
};
