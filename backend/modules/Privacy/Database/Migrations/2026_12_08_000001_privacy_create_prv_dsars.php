<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Privacy (spec 12). Data subject access requests. 01b §6.8, ADR 037 items 5–7.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_dsars', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('type', 32);
            $table->enc('requester_name_enc');
            $table->enc('requester_contact_enc');
            $table->xref('subject_employee_ulid', nullable: true);
            $table->xref('subject_user_ulid', nullable: true);
            $table->ts('received_at');
            $table->ts('due_at');
            $table->code('status', 32);
            $table->xref('verified_by', nullable: true);
            $table->ts('verified_at')->nullable();
            $table->text('outcome')->nullable();
            $table->str('legal_basis_note', 500)->nullable();
            $table->ts('closed_at')->nullable();
            $table->ver();
            $table->stamps();
            $table->index(['status', 'due_at'], 'idx_prv_dsars_status_due_at');
        });

        SchemaMacros::check('prv_dsars', 'type', "type IN ('access','correction','objection','erasure','withdraw_consent')");
        SchemaMacros::check('prv_dsars', 'status', "status IN ('received','verified','in_progress','completed','denied')");
        SchemaMacros::check('prv_dsars', 'subject', 'subject_employee_ulid IS NOT NULL OR subject_user_ulid IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_dsars');
    }
};
