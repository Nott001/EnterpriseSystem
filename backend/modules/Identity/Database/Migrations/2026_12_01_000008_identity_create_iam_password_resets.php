<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Identity (spec 05). Columns per 01b §6.2.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iam_password_resets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->hash64('token_hash')->unique('uq_iam_password_resets_token_hash'); // SHA-256 of the emailed token
            $table->ts('expires_at');
            $table->ts('used_at')->nullable();
            $table->ts('created_at');

            $table->index('user_id', 'idx_iam_password_resets_user_id');
            $table->foreign('user_id', 'fk_iam_password_resets_user')->references('id')->on('iam_users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_password_resets');
    }
};
