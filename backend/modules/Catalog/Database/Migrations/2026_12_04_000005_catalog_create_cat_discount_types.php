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
        Schema::create('cat_discount_types', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('code', 32)->unique('uq_cat_discount_types_code');
            $table->str('name', 64);
            $table->code('kind', 32);
            $table->rate('rate_ppm');
            $table->boolFlag('requires_reference');
            $table->boolFlag('active', true);
            $table->ver();
            $table->stamps();
        });

        SchemaMacros::check('cat_discount_types', 'kind', "kind IN ('percent_line','statutory_senior_pwd')");
        SchemaMacros::check('cat_discount_types', 'rate_ppm', 'rate_ppm <= 1000000');
        SchemaMacros::check('cat_discount_types', 'requires_reference', 'requires_reference IN (0,1)');
        SchemaMacros::check('cat_discount_types', 'active', 'active IN (0,1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_discount_types');
    }
};
