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
        Schema::create('pos_authorizations', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->xref('supervisor_user_ulid');
            $table->code('action', 32);
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->xref('terminal_ulid');
            $table->ts('expires_at');
            $table->ts('used_at')->nullable();
            $table->ts('created_at');
            $table->index('expires_at', 'idx_pos_authorizations_expires_at');
            $table->index('sale_id', 'idx_pos_authorizations_sale_id');
            $table->index('shift_id', 'idx_pos_authorizations_shift_id');
            $table->foreign('sale_id', 'fk_pos_authorizations_sale')->references('id')->on('pos_sales')
                ->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('shift_id', 'fk_pos_authorizations_shift')->references('id')->on('pos_shifts')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('pos_authorizations', 'action', "action IN ('void','refund','variance','close_shift')");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_authorizations');
    }
};
