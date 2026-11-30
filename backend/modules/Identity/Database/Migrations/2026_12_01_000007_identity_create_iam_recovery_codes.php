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
        Schema::create('iam_recovery_codes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->code('code_hash', 255); // Argon2id hash
            $table->ts('used_at')->nullable();

            $table->index('user_id', 'idx_iam_recovery_codes_user_id');
            $table->foreign('user_id', 'fk_iam_recovery_codes_user')->references('id')->on('iam_users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_recovery_codes');
    }
};
