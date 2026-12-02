<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Payroll (spec 10). Columns per 01b §6.6. Codes: 2026-11-A / 2026-11-B (semi-monthly), 2026-11 (monthly, ADR 034 item 3).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_periods', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('payroll_group', 32);
            $table->code('code', 16);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('pay_date');
            $table->unsignedTinyInteger('cutoff_index');
            $table->unique(['payroll_group', 'code'], 'uq_pay_periods_payroll_group_code');
            $table->index(['payroll_group', 'start_date'], 'idx_pay_periods_payroll_group_start_date');
        });

        SchemaMacros::check('pay_periods', 'cutoff_index', 'cutoff_index IN (1,2)');
        SchemaMacros::check('pay_periods', 'dates', 'end_date >= start_date');
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_periods');
    }
};
