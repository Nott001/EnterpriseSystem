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
        Schema::create('cat_pages', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('profile_id');
            $table->str('name', 64);
            $table->code('icon', 32)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('layout'); // {columns 2–8, tile_size S|M|L, show_images, show_prices}
            $table->ver();
            $table->stamps();
            $table->index(['profile_id', 'sort'], 'idx_cat_pages_profile_id_sort');
            $table->foreign('profile_id', 'fk_cat_pages_profile')->references('id')->on('cat_profiles')
                ->cascadeOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_pages');
    }
};
