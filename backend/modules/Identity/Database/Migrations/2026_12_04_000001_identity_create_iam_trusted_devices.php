<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Identity: "remember this device" for the MFA step (ADR 040 item 2). Only the SHA-256 of the cookie token is stored.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iam_trusted_devices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->hash64('token_hash')->unique('uq_iam_trusted_devices_token_hash');
            $table->ts('expires_at');
            $table->ts('last_used_at')->nullable();
            $table->ts('created_at');

            $table->index(['user_id', 'expires_at'], 'idx_iam_trusted_devices_user_id_expires_at');
            $table->foreign('user_id', 'fk_iam_trusted_devices_user')->references('id')->on('iam_users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_trusted_devices');
    }
};
