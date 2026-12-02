<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Payroll (spec 10). Columns per 01b §6.6. One regular run per period. Locked once released (01b §4.5).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_runs', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('period_id')->unique('uq_pay_runs_period_id');
            $table->code('payroll_group', 32);
            $table->unsignedBigInteger('rule_set_id');
            $table->str('rule_set_override_reason', 255)->nullable();
            $table->code('status', 32);
            $table->unsignedInteger('headcount')->default(0);
            $table->money('gross_centavos');
            $table->money('deductions_centavos');
            $table->money('net_centavos');
            $table->xref('created_by');
            $table->xref('submitted_by', nullable: true);
            $table->ts('submitted_at')->nullable();
            $table->xref('approved_by', nullable: true);
            $table->ts('approved_at')->nullable();
            $table->str('rejected_reason', 500)->nullable();
            $table->xref('released_by', nullable: true);
            $table->ts('released_at')->nullable();
            $table->ver();
            $table->stamps();
            $table->index('status', 'idx_pay_runs_status');
            $table->index('rule_set_id', 'idx_pay_runs_rule_set_id');
            $table->foreign('period_id', 'fk_pay_runs_period')->references('id')->on('pay_periods')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('rule_set_id', 'fk_pay_runs_rule_set')->references('id')->on('pay_rule_sets')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pay_runs', 'status', "status IN ('draft','computed','submitted','approved','released')");
        SchemaMacros::check('pay_runs', 'gross', 'gross_centavos >= 0');
        SchemaMacros::check('pay_runs', 'deductions', 'deductions_centavos >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_runs');
    }
};
