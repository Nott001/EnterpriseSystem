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
        Schema::create('cat_profiles', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('slug', 64)->unique('uq_cat_profiles_slug');
            $table->str('name', 100);
            $table->code('theme_color', 7);
            $table->str('logo_key', 255)->nullable();
            $table->code('tax_mode', 32);
            $table->rate('vat_ppm')->default(120000);
            $table->json('payment_methods'); // ["CASH", "CARD_EXTERNAL", "EWALLET_EXTERNAL"]; CASH always present
            $table->str('receipt_header', 500)->nullable();
            $table->str('receipt_footer', 500)->nullable();
            $table->json('attribute_schema'); // [{key, label, type, required, options, format, max_length, show_on_tile, show_on_receipt}]
            $table->code('status', 32);
            $table->unsignedInteger('published_version')->nullable(); // latest cat_profile_versions.version
            $table->ver(); // draft ETag
            $table->stamps();
        });

        SchemaMacros::check('cat_profiles', 'theme_color', "theme_color REGEXP '^#[0-9A-Fa-f]{6}$'");
        SchemaMacros::check('cat_profiles', 'tax_mode', "tax_mode IN ('none','vat_inclusive')");
        SchemaMacros::check('cat_profiles', 'vat_ppm', 'vat_ppm <= 1000000');
        SchemaMacros::check('cat_profiles', 'status', "status IN ('active','archived')");
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_profiles');
    }
};
