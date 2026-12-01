<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Catalog (spec 08). Columns per 01b §6.4, which wins over the spec's Data section. APPEND-ONLY (01b §4.4): app_rw has SELECT and INSERT only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_profile_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('profile_id');
            $table->unsignedInteger('version');
            $table->json('snapshot'); // full published layout (pages, items, prices, modifiers, discounts, tax, receipt, schema)
            $table->hash64('snapshot_hash');
            $table->xref('published_by');
            $table->ts('published_at');
            $table->str('note', 255)->nullable();
            $table->unique(['profile_id', 'version'], 'uq_cat_profile_versions_profile_id_version');
            $table->foreign('profile_id', 'fk_cat_profile_versions_profile')->references('id')->on('cat_profiles')
                ->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_profile_versions');
    }
};
