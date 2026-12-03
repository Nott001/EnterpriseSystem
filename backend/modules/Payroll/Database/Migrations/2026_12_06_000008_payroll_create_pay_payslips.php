<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Payroll (spec 10). Columns per 01b §6.6. Published on release; numbered PS-{period_code}-{employee_no}.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_payslips', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('entry_id')->unique('uq_pay_payslips_entry_id');
            $table->code('payslip_no', 48)->unique('uq_pay_payslips_payslip_no');
            $table->xref('employee_ulid');
            $table->ts('published_at');
            $table->index(['employee_ulid', 'published_at'], 'idx_pay_payslips_employee_ulid_published_at');
            $table->foreign('entry_id', 'fk_pay_payslips_entry')->references('id')->on('pay_entries')
                ->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_payslips');
    }
};
