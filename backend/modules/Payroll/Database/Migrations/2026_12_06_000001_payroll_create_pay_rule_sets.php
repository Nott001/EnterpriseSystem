<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Payroll (spec 10). Columns per 01b §6.6, which wins over the spec's Data section. `version` is the rule-set
// version; `row_version` is the optimistic lock behind the ETag.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_rule_sets', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('code', 32);
            $table->unsignedInteger('version');
            $table->str('name', 100);
            $table->json('definition'); // validated against the rule-set schema (10 §2.2)
            $table->code('status', 32);
            $table->date('effective_from')->nullable();
            $table->xref('created_by');
            $table->xref('activated_by', nullable: true);
            $table->ts('activated_at')->nullable();
            $table->unsignedInteger('row_version')->default(1);
            $table->stamps();
            $table->unique(['code', 'version'], 'uq_pay_rule_sets_code_version');
            $table->index(['status', 'effective_from'], 'idx_pay_rule_sets_status_effective_from');
        });

        SchemaMacros::check('pay_rule_sets', 'status', "status IN ('draft','active','retired')");
        SchemaMacros::check('pay_rule_sets', 'effective_from', "status = 'draft' OR effective_from IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_rule_sets');
    }
};
