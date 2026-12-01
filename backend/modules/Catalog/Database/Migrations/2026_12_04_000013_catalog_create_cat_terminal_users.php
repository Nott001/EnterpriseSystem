<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Catalog (spec 08). Columns per 01b §6.4, which wins over the spec's Data section.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_terminal_users', function (Blueprint $table): void {
            $table->unsignedBigInteger('terminal_id');
            $table->xref('user_ulid'); // Identity user (cross-module, no FK)
            $table->primary(['terminal_id', 'user_ulid']);
            $table->index('user_ulid', 'idx_cat_terminal_users_user_ulid');
            $table->foreign('terminal_id', 'fk_cat_terminal_users_terminal')->references('id')->on('cat_terminals')
                ->cascadeOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_terminal_users');
    }
};
