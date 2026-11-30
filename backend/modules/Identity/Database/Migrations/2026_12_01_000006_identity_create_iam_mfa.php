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
        Schema::create('iam_mfa', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->enc('secret_enc');
            $table->ts('confirmed_at')->nullable();
            $table->unsignedBigInteger('last_used_step')->nullable(); // TOTP replay protection

            $table->foreign('user_id', 'fk_iam_mfa_user')->references('id')->on('iam_users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_mfa');
    }
};
