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
        Schema::create('pos_shifts', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->xref('terminal_ulid');
            $table->code('terminal_code', 16); // snapshot
            $table->xref('cashier_user_ulid');
            $table->code('status', 32);
            $table->ts('opened_at');
            $table->money('opening_float_centavos');
            $table->ts('closed_at')->nullable();
            $table->bigInteger('expected_cash_centavos')->nullable();
            $table->bigInteger('counted_cash_centavos')->nullable();
            $table->bigInteger('variance_centavos')->nullable();
            $table->str('variance_note', 500)->nullable();
            $table->xref('variance_authorized_by', true);
            $table->xref('closed_by', true); // a supervisor closing an abandoned shift (ADR 030 item 6)
            // One open shift per terminal and one per cashier (01b §6.5).
            $table->char('open_terminal_key', 26)->charset('ascii')->collation('ascii_bin')->nullable()
                ->virtualAs("IF(status = 'open', terminal_ulid, NULL)")->unique('uq_pos_shifts_open_terminal_key');
            $table->char('open_cashier_key', 26)->charset('ascii')->collation('ascii_bin')->nullable()
                ->virtualAs("IF(status = 'open', cashier_user_ulid, NULL)")->unique('uq_pos_shifts_open_cashier_key');
            $table->ver();
            $table->index(['terminal_ulid', 'opened_at'], 'idx_pos_shifts_terminal_ulid_opened_at');
            $table->index(['cashier_user_ulid', 'opened_at'], 'idx_pos_shifts_cashier_user_ulid_opened_at');
        });

        SchemaMacros::check('pos_shifts', 'status', "status IN ('open','closed')");
        SchemaMacros::check('pos_shifts', 'opening_float_centavos', 'opening_float_centavos >= 0');
        SchemaMacros::check('pos_shifts', 'expected_cash_centavos', 'expected_cash_centavos IS NULL OR expected_cash_centavos >= 0');
        SchemaMacros::check('pos_shifts', 'counted_cash_centavos', 'counted_cash_centavos IS NULL OR counted_cash_centavos >= 0');
        SchemaMacros::check('pos_shifts', 'closed', "(status = 'open' AND closed_at IS NULL) OR (status = 'closed' AND closed_at IS NOT NULL AND expected_cash_centavos IS NOT NULL AND counted_cash_centavos IS NOT NULL AND variance_centavos = counted_cash_centavos - expected_cash_centavos)");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_shifts');
    }
};
