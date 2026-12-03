<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Privacy (spec 12). Identity proof and letters, private and write-once (ADR 036 item 6). 01b §6.8.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_dsar_attachments', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->unsignedBigInteger('dsar_id');
            $table->str('object_key', 255);
            $table->code('media_type', 64);
            $table->unsignedInteger('byte_size');
            $table->hash64('sha256');
            $table->xref('uploaded_by');
            $table->ts('uploaded_at');
            $table->index('dsar_id', 'idx_prv_dsar_attachments_dsar_id');
            $table->foreign('dsar_id', 'fk_prv_dsar_attachments_dsar')->references('id')->on('prv_dsars')
                ->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_dsar_attachments');
    }
};
