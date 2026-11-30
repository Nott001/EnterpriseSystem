<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

/** aud_logs — Audit · spec 04 · APPEND-ONLY (01b §6.1, LOG-01, LOG-02). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aud_logs', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->ts('occurred_at');
            $table->xref('actor_user_ulid', nullable: true);
            $table->code('actor_role', 64)->nullable();
            $table->code('action', 64);
            $table->code('subject_type', 64)->nullable();
            $table->xref('subject_ulid', nullable: true);
            $table->code('outcome', 32);
            $table->ip('ip')->nullable();
            $table->userAgent('user_agent')->nullable();
            $table->xref('terminal_ulid', nullable: true);
            $table->code('trace_id', 26)->nullable();
            $table->str('reason', 500)->nullable();
            $table->json('changes')->nullable();
            $table->hash64('prev_hash');
            $table->hash64('hash')->unique('uq_aud_logs_hash');

            $table->index('occurred_at', 'idx_aud_logs_occurred_at');
            $table->index(['actor_user_ulid', 'occurred_at'], 'idx_aud_logs_actor_user_ulid_occurred_at');
            $table->index(['subject_type', 'subject_ulid'], 'idx_aud_logs_subject_type_subject_ulid');
            $table->index(['action', 'occurred_at'], 'idx_aud_logs_action_occurred_at');
        });

        SchemaMacros::check('aud_logs', 'outcome', "outcome IN ('success','denied','failed')");
    }

    public function down(): void
    {
        Schema::dropIfExists('aud_logs');
    }
};
