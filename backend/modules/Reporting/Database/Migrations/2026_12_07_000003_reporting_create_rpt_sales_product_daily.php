<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reporting (spec 11). 01b §6.7. Derived data. sku, name and page_name are snapshots from the sale lines.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_sales_product_daily', function (Blueprint $table): void {
            $table->date('date');
            $table->xref('terminal_ulid');
            $table->xref('profile_ulid');
            $table->xref('product_ulid');
            $table->code('sku', 40);
            $table->str('name', 150);
            $table->str('page_name', 64)->nullable();
            $table->unsignedInteger('qty')->default(0);
            $table->money('gross_centavos');
            $table->money('discount_centavos');
            $table->money('net_centavos');
            $table->unsignedInteger('refund_qty')->default(0);
            $table->money('refund_centavos');
            $table->primary(['date', 'terminal_ulid', 'profile_ulid', 'product_ulid']);
            $table->index(['product_ulid', 'date'], 'idx_rpt_sales_product_daily_product_ulid_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_sales_product_daily');
    }
};
