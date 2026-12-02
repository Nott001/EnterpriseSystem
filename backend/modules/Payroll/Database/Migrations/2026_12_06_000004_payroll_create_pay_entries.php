<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Payroll (spec 10). Columns per 01b §6.6. Employee fields are snapshots taken when the entry is created.
return new class extends Migration
{
    private const NON_NEGATIVE = [
        'basic_rate_centavos', 'honorarium_rate_centavos', 'other_rate_centavos', 'gross_centavos', 'sss_centavos',
        'philhealth_centavos', 'pagibig_centavos', 'taxable_centavos', 'tax_centavos', 'loans_centavos',
        'other_deductions_centavos', 'total_deductions_centavos',
    ];

    public function up(): void
    {
        Schema::create('pay_entries', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('run_id');
            $table->xref('employee_ulid');
            $table->code('employee_no', 20);
            $table->str('employee_name', 200);
            $table->str('department_name', 100);
            $table->str('position_title', 100);
            $table->money('basic_rate_centavos');
            $table->hours('basic_hours_x100');
            $table->money('honorarium_rate_centavos');
            $table->hours('honorarium_hours_x100');
            $table->money('other_rate_centavos');
            $table->hours('other_hours_x100');
            $table->money('gross_centavos');
            $table->money('sss_centavos');
            $table->money('philhealth_centavos');
            $table->money('pagibig_centavos');
            $table->money('taxable_centavos');
            $table->money('tax_centavos');
            $table->money('loans_centavos');
            $table->money('other_deductions_centavos');
            $table->money('total_deductions_centavos');
            $table->money('net_centavos');
            $table->code('status', 32);
            $table->json('warnings')->nullable();
            $table->json('edited_by'); // user ULIDs, for the segregation-of-duties check
            $table->ver();
            $table->stamps();
            $table->unique(['run_id', 'employee_ulid'], 'uq_pay_entries_run_id_employee_ulid');
            $table->index('employee_ulid', 'idx_pay_entries_employee_ulid');
            $table->foreign('run_id', 'fk_pay_entries_run')->references('id')->on('pay_runs')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pay_entries', 'status', "status IN ('draft','computed','error')");
        foreach (self::NON_NEGATIVE as $column) {
            SchemaMacros::check('pay_entries', str_replace('_centavos', '', $column), $column.' >= 0');
        }
        foreach (['basic', 'honorarium', 'other'] as $kind) {
            SchemaMacros::check('pay_entries', $kind.'_hours', $kind.'_hours_x100 <= 99999');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_entries');
    }
};
