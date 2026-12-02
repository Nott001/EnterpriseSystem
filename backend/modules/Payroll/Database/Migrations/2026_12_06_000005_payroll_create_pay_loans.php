<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Payroll (spec 10). Columns per 01b §6.6. Savings deposits are rows of type savings_deposit whose balance grows (ADR 034 item 7).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_loans', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->xref('employee_ulid');
            $table->code('type', 32);
            $table->money('principal_centavos');
            $table->money('amortization_centavos');
            $table->money('balance_centavos');
            $table->unsignedBigInteger('start_period_id');
            $table->code('status', 32);
            $table->xref('created_by');
            $table->ver();
            $table->stamps();
            $table->index(['employee_ulid', 'status'], 'idx_pay_loans_employee_ulid_status');
            $table->index('start_period_id', 'idx_pay_loans_start_period_id');
            $table->foreign('start_period_id', 'fk_pay_loans_start_period')->references('id')->on('pay_periods')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pay_loans', 'type', "type IN ('sss_loan','pagibig_loan','salary_loan','faculty_savings_loan','other_loan','savings_deposit')");
        SchemaMacros::check('pay_loans', 'status', "status IN ('active','paused','closed')");
        SchemaMacros::check('pay_loans', 'principal', 'principal_centavos >= 0');
        SchemaMacros::check('pay_loans', 'amortization', 'amortization_centavos >= 0');
        SchemaMacros::check('pay_loans', 'balance', 'balance_centavos >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_loans');
    }
};
