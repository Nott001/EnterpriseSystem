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
        Schema::create('cat_modifier_options', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('group_id');
            $table->str('name', 64);
            $table->money('price_delta_centavos');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolFlag('active', true);
            $table->index(['group_id', 'sort'], 'idx_cat_modifier_options_group_id_sort');
            $table->foreign('group_id', 'fk_cat_modifier_options_group')->references('id')->on('cat_modifier_groups')
                ->cascadeOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('cat_modifier_options', 'price_delta', "price_delta_centavos >= 0");
        SchemaMacros::check('cat_modifier_options', 'active', "active IN (0,1)");
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_modifier_options');
    }
};
