<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Privacy (spec 12). One active version per category; a change writes a new version and deactivates the old
// (ADR 036 item 15). 01b §6.8.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_retention_rules', function (Blueprint $table): void {
            $table->id();
            $table->code('category', 48);
            $table->integer('retain_days');
            $table->code('action', 16);
            $table->str('basis_note', 500);
            $table->integer('version');
            $table->boolean('active')->default(true);
            $table->xref('updated_by');
            $table->ts('updated_at');
            $table->unique(['category', 'version'], 'uq_prv_retention_rules_category_version');
        });

        SchemaMacros::check('prv_retention_rules', 'action', "action IN ('anonymize','delete','archive','block')");
        SchemaMacros::check('prv_retention_rules', 'retain_days', 'retain_days >= 0');
        SchemaMacros::check('prv_retention_rules', 'version', 'version >= 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_retention_rules');
    }
};
