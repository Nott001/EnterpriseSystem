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
        Schema::create('cat_terminal_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('terminal_id');
            $table->unsignedBigInteger('profile_id');
            $table->boolFlag('is_default');
            // At most one default per terminal (01b §6.4).
            $table->unsignedBigInteger('default_key')->nullable()->virtualAs('IF(is_default, terminal_id, NULL)')
                ->unique('uq_cat_terminal_profiles_default_key');
            $table->primary(['terminal_id', 'profile_id']);
            $table->index('profile_id', 'idx_cat_terminal_profiles_profile_id');
            $table->foreign('terminal_id', 'fk_cat_terminal_profiles_terminal')->references('id')->on('cat_terminals')
                ->cascadeOnDelete()->restrictOnUpdate();
            $table->foreign('profile_id', 'fk_cat_terminal_profiles_profile')->references('id')->on('cat_profiles')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('cat_terminal_profiles', 'is_default', "is_default IN (0,1)");
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_terminal_profiles');
    }
};
