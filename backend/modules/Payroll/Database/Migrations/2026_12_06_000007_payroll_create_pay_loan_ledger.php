<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Payroll (spec 10). Columns per 01b §6.6. APPEND-ONLY (01b §4.4): written only on release; the unique key makes a
// retried release post each loan once.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_loan_ledger', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('loan_id');
            $table->unsignedBigInteger('entry_id');
            $table->money('amount_centavos');
            $table->money('balance_after_centavos');
            $table->ts('posted_at');
            $table->unique(['loan_id', 'entry_id'], 'uq_pay_loan_ledger_loan_id_entry_id');
            $table->index('entry_id', 'idx_pay_loan_ledger_entry_id');
            $table->foreign('loan_id', 'fk_pay_loan_ledger_loan')->references('id')->on('pay_loans')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('entry_id', 'fk_pay_loan_ledger_entry')->references('id')->on('pay_entries')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pay_loan_ledger', 'amount', 'amount_centavos >= 0');
        SchemaMacros::check('pay_loan_ledger', 'balance_after', 'balance_after_centavos >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_loan_ledger');
    }
};
