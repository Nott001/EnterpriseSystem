<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Sales (spec 09). Columns per 01b §6.5, which wins over the spec's Data section.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_sales', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('receipt_no', 32)->unique('uq_pos_sales_receipt_no'); // {terminal_code}-{seq:8}
            $table->xref('terminal_ulid');
            $table->code('terminal_code', 16); // snapshot
            $table->unsignedBigInteger('shift_id');
            $table->xref('cashier_user_ulid');
            $table->str('cashier_name', 100); // snapshot
            $table->xref('profile_ulid');
            $table->str('profile_name', 100); // snapshot
            $table->unsignedInteger('profile_version');
            $table->code('tax_mode', 32);
            $table->rate('vat_ppm');
            $table->unsignedInteger('total_qty');
            $table->money('gross_total_centavos');
            $table->money('discount_total_centavos');
            $table->money('amount_due_centavos');
            $table->money('vatable_sales_centavos');
            $table->money('vat_amount_centavos');
            $table->money('vat_exempt_sales_centavos');
            $table->money('paid_total_centavos');
            $table->money('change_centavos');
            $table->code('status', 32);
            $table->ts('completed_at');
            $table->ts('voided_at')->nullable();
            $table->str('void_reason', 255)->nullable();
            $table->xref('void_authorized_by', true);
            $table->index('completed_at', 'idx_pos_sales_completed_at');
            $table->index(['terminal_ulid', 'completed_at'], 'idx_pos_sales_terminal_ulid_completed_at');
            $table->index(['cashier_user_ulid', 'completed_at'], 'idx_pos_sales_cashier_user_ulid_completed_at');
            $table->index('shift_id', 'idx_pos_sales_shift_id');
            $table->index(['profile_ulid', 'completed_at'], 'idx_pos_sales_profile_ulid_completed_at');
            $table->index(['status', 'completed_at'], 'idx_pos_sales_status_completed_at');
            $table->foreign('shift_id', 'fk_pos_sales_shift')->references('id')->on('pos_shifts')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_sales', 'tax_mode', "tax_mode IN ('none','vat_inclusive')");
        SchemaMacros::check('pos_sales', 'vat_ppm', 'vat_ppm <= 1000000');
        SchemaMacros::check('pos_sales', 'status', "status IN ('completed','voided','partially_refunded','refunded')");
        SchemaMacros::check('pos_sales', 'gross_total_centavos', 'gross_total_centavos >= 0');
        SchemaMacros::check('pos_sales', 'discount_total_centavos', 'discount_total_centavos >= 0');
        SchemaMacros::check('pos_sales', 'amount_due_centavos', 'amount_due_centavos >= 0');
        SchemaMacros::check('pos_sales', 'vatable_sales_centavos', 'vatable_sales_centavos >= 0');
        SchemaMacros::check('pos_sales', 'vat_amount_centavos', 'vat_amount_centavos >= 0');
        SchemaMacros::check('pos_sales', 'vat_exempt_sales_centavos', 'vat_exempt_sales_centavos >= 0');
        SchemaMacros::check('pos_sales', 'paid_total_centavos', 'paid_total_centavos >= 0');
        SchemaMacros::check('pos_sales', 'change_centavos', 'change_centavos >= 0');
        SchemaMacros::check('pos_sales', 'amount_due', 'amount_due_centavos = gross_total_centavos - discount_total_centavos');
        SchemaMacros::check('pos_sales', 'change', 'change_centavos = paid_total_centavos - amount_due_centavos');
        SchemaMacros::check('pos_sales', 'voided', "(status = 'voided') = (voided_at IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sales');
    }
};
