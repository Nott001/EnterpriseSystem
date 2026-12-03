<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 12). Consent is given and later withdrawn; the row is kept as evidence (ADR 036 item 19).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_consents', function (Blueprint $table): void {
            $table->id();
            $table->xref('employee_ulid');
            $table->code('purpose', 32);
            $table->ts('given_at');
            $table->ts('withdrawn_at')->nullable();
            $table->json('evidence')->nullable();
            $table->index(['employee_ulid', 'purpose'], 'idx_prv_consents_employee_ulid_purpose');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_consents');
    }
};
