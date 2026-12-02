<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Sales (spec 09). Columns per 01b §6.5, which wins over the spec's Data section.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_receipt_counters', function (Blueprint $table): void {
            $table->xref('terminal_ulid')->primary();
            $table->unsignedBigInteger('last_seq')->default(0); // locked FOR UPDATE inside the sale transaction
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('pos_receipt_counters');
    }
};
