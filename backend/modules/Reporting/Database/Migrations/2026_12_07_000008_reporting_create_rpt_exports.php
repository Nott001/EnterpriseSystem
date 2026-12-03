<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Reporting (spec 11 §4). 01b §6.7. Purged with its file after 24 h (01b §8).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_exports', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->xref('user_ulid');
            $table->code('report', 64);
            $table->json('params');
            $table->code('format', 32);
            $table->str('reason', 255);
            $table->code('status', 32);
            $table->unsignedInteger('row_count')->nullable();
            $table->str('file_key', 255)->nullable();
            $table->str('error', 255)->nullable();
            $table->ts('expires_at')->nullable();
            $table->stamps();
            $table->index(['user_ulid', 'created_at'], 'idx_rpt_exports_user_ulid_created_at');
            $table->index(['status', 'expires_at'], 'idx_rpt_exports_status_expires_at');
        });

        SchemaMacros::check('rpt_exports', 'format', "format IN ('csv','pdf')");
        SchemaMacros::check('rpt_exports', 'status', "status IN ('queued','running','ready','failed','expired')");
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_exports');
    }
};
