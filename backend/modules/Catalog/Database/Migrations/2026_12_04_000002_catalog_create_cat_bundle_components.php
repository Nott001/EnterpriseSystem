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
        Schema::create('cat_bundle_components', function (Blueprint $table): void {
            $table->unsignedBigInteger('bundle_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('qty');
            $table->primary(['bundle_id', 'product_id']);
            $table->index('product_id', 'idx_cat_bundle_components_product_id');
            $table->foreign('bundle_id', 'fk_cat_bundle_components_bundle')->references('id')->on('cat_products')
                ->cascadeOnDelete()->restrictOnUpdate();
            $table->foreign('product_id', 'fk_cat_bundle_components_product')->references('id')->on('cat_products')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('cat_bundle_components', 'qty', 'qty BETWEEN 1 AND 9999');
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_bundle_components');
    }
};
