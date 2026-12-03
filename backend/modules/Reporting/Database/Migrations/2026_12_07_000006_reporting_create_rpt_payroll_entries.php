<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Reporting (spec 11). 01b §6.7, plus the hours columns of ADR 035 item 9. One row per released entry.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_payroll_entries', function (Blueprint $table): void {
            $table->xref('entry_ulid')->primary(); // CHAR(26): the 01b §10 lint wins over CODE(26)
            $table->xref('run_ulid');
            $table->code('period_code', 16);
            $table->date('pay_date');
            $table->xref('employee_ulid');
            $table->code('employee_no', 20);
            $table->str('employee_name', 200);
            $table->str('department_name', 100);
            $table->str('position_title', 100);
            $table->hours('basic_hours_x100');
            $table->hours('honorarium_hours_x100');
            $table->hours('other_hours_x100');
            foreach (['gross', 'sss', 'philhealth', 'pagibig', 'taxable', 'tax', 'loans', 'other_deductions', 'total_deductions', 'net'] as $money) {
                $table->money($money.'_centavos');
            }
            $table->index('pay_date', 'idx_rpt_payroll_entries_pay_date');
            $table->index(['employee_ulid', 'pay_date'], 'idx_rpt_payroll_entries_employee_ulid_pay_date');
            $table->index('run_ulid', 'idx_rpt_payroll_entries_run_ulid');
        });

        foreach (['basic', 'honorarium', 'other'] as $kind) {
            SchemaMacros::check('rpt_payroll_entries', $kind.'_hours', $kind.'_hours_x100 <= 99999');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_payroll_entries');
    }
};
