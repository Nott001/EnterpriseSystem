<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Payroll (spec 10). Columns per 01b §6.6. Holds both computed lines (earning, contribution, tax) and user-entered
// lines (loan, savings, other, adjustment) (ADR 034 item 4). Owned by the entry (CASCADE).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_entry_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('entry_id');
            $table->code('kind', 32);
            $table->code('code', 32);
            $table->str('label', 100);
            $table->unsignedInteger('quantity_x100')->nullable();
            $table->bigInteger('rate_centavos')->nullable();
            $table->money('amount_centavos');
            $table->unsignedBigInteger('loan_id')->nullable();
            $table->xref('reference_entry_ulid', nullable: true); // CHAR(26): 01b §10 lint for *_ulid wins over §6.6's CODE(26)
            $table->str('note', 255)->nullable();
            $table->unsignedSmallInteger('sort');
            $table->index(['entry_id', 'sort'], 'idx_pay_entry_lines_entry_id_sort');
            $table->index('loan_id', 'idx_pay_entry_lines_loan_id');
            $table->foreign('entry_id', 'fk_pay_entry_lines_entry')->references('id')->on('pay_entries')
                ->cascadeOnDelete()->restrictOnUpdate();
            $table->foreign('loan_id', 'fk_pay_entry_lines_loan')->references('id')->on('pay_loans')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pay_entry_lines', 'kind', "kind IN ('earning','contribution','tax','loan','savings','other','adjustment')");
        SchemaMacros::check('pay_entry_lines', 'quantity', 'quantity_x100 IS NULL OR quantity_x100 <= 99999');
        SchemaMacros::check('pay_entry_lines', 'rate', 'rate_centavos IS NULL OR rate_centavos >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_entry_lines');
    }
};
