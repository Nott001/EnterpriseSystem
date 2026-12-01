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
        Schema::create('cat_modifier_groups', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('product_id');
            $table->str('name', 64);
            $table->unsignedSmallInteger('min_select')->default(0);
            $table->unsignedSmallInteger('max_select')->default(1);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->index(['product_id', 'sort'], 'idx_cat_modifier_groups_product_id_sort');
            $table->foreign('product_id', 'fk_cat_modifier_groups_product')->references('id')->on('cat_products')
                ->cascadeOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('cat_modifier_groups', 'select', 'max_select >= min_select AND max_select >= 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_modifier_groups');
    }
};
