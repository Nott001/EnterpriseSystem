<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Reporting (spec 11 §3.4, AC-07). 01b §6.7. Immutable once signed off (01b §4.5).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_access_reviews', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->xref('started_by');
            $table->ts('started_at');
            $table->xref('signed_off_by', true);
            $table->ts('signed_off_at')->nullable();
            $table->code('status', 32);
            $table->ver();
        });

        SchemaMacros::check('rpt_access_reviews', 'status', "status IN ('in_progress','signed_off')");
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_access_reviews');
    }
};
