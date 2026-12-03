<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reporting (spec 11). 01b §6.7. status is the employment status (ADR 035 item 7).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_headcount_daily', function (Blueprint $table): void {
            $table->date('date');
            $table->xref('department_ulid');
            $table->code('status', 16);
            $table->unsignedInteger('headcount')->default(0);
            $table->unsignedInteger('hires')->default(0);
            $table->unsignedInteger('separations')->default(0);
            $table->primary(['date', 'department_ulid', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_headcount_daily');
    }
};
