<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Employees (spec 07). Columns per 01b §6.3 (which wins over the spec's Data section). SPI is encrypted per
// CRY-03; SSS and TIN have blind indexes for duplicate checks and exact search (ADR 028 item 6).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employees', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('employee_no', 20)->unique('uq_hr_employees_employee_no'); // immutable
            $table->str('first_name', 100);
            $table->str('middle_name', 100)->nullable();
            $table->str('surname', 100);
            $table->str('suffix', 10)->nullable();
            $table->enc('birthdate_enc');
            $table->code('sex', 32);
            $table->code('civil_status', 32);
            $table->unsignedSmallInteger('dependents')->default(0);
            $table->enc('contact_enc')->nullable(); // JSON: mobile, personal_email, street, barangay
            $table->str('city', 100)->nullable();
            $table->str('province', 100)->nullable();
            $table->code('zip_code', 10)->nullable();
            $table->enc('sss_enc')->nullable();
            $table->bidx('sss_bidx')->nullable()->unique('uq_hr_employees_sss_bidx');
            $table->enc('tin_enc')->nullable();
            $table->bidx('tin_bidx')->nullable()->unique('uq_hr_employees_tin_bidx');
            $table->enc('philhealth_enc')->nullable();
            $table->enc('pagibig_enc')->nullable();
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('position_id');
            $table->code('employment_status', 32);
            $table->date('date_hired');
            $table->date('date_separated')->nullable();
            $table->str('separation_reason', 255)->nullable();
            $table->code('status', 32);
            $table->money('basic_rate_centavos');
            $table->money('honorarium_rate_centavos');
            $table->money('other_rate_centavos');
            $table->hours('default_basic_hours_x100');
            $table->code('payroll_group', 32)->default('SEMI_MONTHLY');
            $table->str('bank_name', 100)->nullable();
            $table->enc('bank_account_enc')->nullable();
            $table->enc('emergency_enc')->nullable(); // JSON: name, relationship, phone
            $table->enc('education_enc')->nullable(); // JSON: attainment, school, year
            $table->str('photo_key', 255)->nullable(); // private S3 object key
            $table->ts('photo_consent_at')->nullable();
            $table->xref('created_by', nullable: true);
            $table->ver();
            $table->stamps();

            $table->index(['status', 'department_id'], 'idx_hr_employees_status_department_id');
            $table->index(['surname', 'first_name'], 'idx_hr_employees_surname_first_name');
            $table->index('department_id', 'idx_hr_employees_department_id');
            $table->index('position_id', 'idx_hr_employees_position_id');
            $table->index(['payroll_group', 'status'], 'idx_hr_employees_payroll_group_status');
            $table->index(['province', 'city'], 'idx_hr_employees_province_city');
            $table->foreign('department_id', 'fk_hr_employees_department')->references('id')->on('hr_departments')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('position_id', 'fk_hr_employees_position')->references('id')->on('hr_positions')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('hr_employees', 'sex', "sex IN ('male','female')");
        SchemaMacros::check('hr_employees', 'civil_status', "civil_status IN ('single','married','widowed','separated')");
        SchemaMacros::check('hr_employees', 'dependents', 'dependents <= 20');
        SchemaMacros::check('hr_employees', 'employment_status', "employment_status IN ('regular','probationary','contractual','part_time','project')");
        SchemaMacros::check('hr_employees', 'date_separated', 'date_separated IS NULL OR date_separated >= date_hired');
        SchemaMacros::check('hr_employees', 'status', "status IN ('active','separated','anonymized')");
        SchemaMacros::check('hr_employees', 'basic_rate', 'basic_rate_centavos >= 0');
        SchemaMacros::check('hr_employees', 'honorarium_rate', 'honorarium_rate_centavos >= 0');
        SchemaMacros::check('hr_employees', 'other_rate', 'other_rate_centavos >= 0');
        SchemaMacros::check('hr_employees', 'default_basic_hours', 'default_basic_hours_x100 <= 99999');
        SchemaMacros::check('hr_employees', 'photo_consent', 'photo_key IS NULL OR photo_consent_at IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employees');
    }
};
