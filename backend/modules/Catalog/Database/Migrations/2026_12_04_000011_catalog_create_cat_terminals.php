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
        Schema::create('cat_terminals', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('code', 16)->unique('uq_cat_terminals_code');
            $table->str('name', 64);
            $table->str('location', 100)->nullable();
            $table->boolFlag('active', true);
            $table->ver();
            $table->stamps();
        });

        SchemaMacros::check('cat_terminals', 'active', 'active IN (0,1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_terminals');
    }
};
