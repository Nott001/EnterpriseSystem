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
        Schema::create('cat_page_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('page_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedSmallInteger('position');
            $table->money('price_override_centavos')->nullable()->default(null);
            $table->code('tile_color', 7)->nullable();
            $table->json('attributes')->nullable(); // values for the profile's attribute_schema (ADR 029 item 6)
            $table->unique(['page_id', 'position'], 'uq_cat_page_items_page_id_position');
            $table->index('product_id', 'idx_cat_page_items_product_id');
            $table->foreign('page_id', 'fk_cat_page_items_page')->references('id')->on('cat_pages')
                ->cascadeOnDelete()->restrictOnUpdate();
            $table->foreign('product_id', 'fk_cat_page_items_product')->references('id')->on('cat_products')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('cat_page_items', 'price_override', "price_override_centavos IS NULL OR price_override_centavos >= 0");
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_page_items');
    }
};
