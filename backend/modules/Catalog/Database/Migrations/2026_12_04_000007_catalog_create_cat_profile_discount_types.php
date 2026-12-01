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
        Schema::create('cat_profile_discount_types', function (Blueprint $table): void {
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('discount_type_id');
            $table->primary(['profile_id', 'discount_type_id']);
            $table->index('discount_type_id', 'idx_cat_profile_discount_types_discount_type_id');
            $table->foreign('profile_id', 'fk_cat_profile_discount_types_profile')->references('id')->on('cat_profiles')
                ->cascadeOnDelete()->restrictOnUpdate();
            $table->foreign('discount_type_id', 'fk_cat_profile_discount_types_discount_type')->references('id')->on('cat_discount_types')
                ->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_profile_discount_types');
    }
};
