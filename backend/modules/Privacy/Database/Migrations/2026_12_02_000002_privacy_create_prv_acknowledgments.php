<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 06, owned by Privacy from the start). Columns per 01b §6.8 (DATA-02).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_acknowledgments', function (Blueprint $table): void {
            $table->xref('user_ulid');
            $table->unsignedInteger('notice_version');
            $table->ts('acknowledged_at');
            $table->ip('ip')->nullable();

            $table->primary(['user_ulid', 'notice_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_acknowledgments');
    }
};
