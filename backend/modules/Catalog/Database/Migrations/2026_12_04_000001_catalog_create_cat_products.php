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
        Schema::create('cat_products', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('type', 32);
            $table->code('sku', 40)->unique('uq_cat_products_sku');
            $table->code('barcode', 64)->nullable()->unique('uq_cat_products_barcode');
            $table->str('name', 150);
            $table->str('description', 500)->nullable();
            $table->str('image_key', 255)->nullable(); // private S3 key prefix (ADR 029 item 9)
            $table->money('base_price_centavos');
            $table->rate('bundle_discount_ppm')->nullable();
            $table->boolFlag('discount_eligible', true);
            $table->boolFlag('active', true);
            $table->ver();
            $table->stamps();

            // Search uses prefix LIKE on name and sku; no FULLTEXT (01b §6.4).
            $table->index(['active', 'type'], 'idx_cat_products_active_type');
            $table->index('name', 'idx_cat_products_name');
        });

        SchemaMacros::check('cat_products', 'type', "type IN ('item','bundle')");
        SchemaMacros::check('cat_products', 'base_price', 'base_price_centavos > 0');
        SchemaMacros::check('cat_products', 'bundle_discount_ppm_range', 'bundle_discount_ppm IS NULL OR bundle_discount_ppm <= 1000000');
        SchemaMacros::check('cat_products', 'bundle_discount_ppm', "type = 'bundle' OR bundle_discount_ppm IS NULL");
        SchemaMacros::check('cat_products', 'discount_eligible', 'discount_eligible IN (0,1)');
        SchemaMacros::check('cat_products', 'active', 'active IN (0,1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_products');
    }
};
