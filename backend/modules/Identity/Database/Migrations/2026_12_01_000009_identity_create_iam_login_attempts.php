<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Identity (spec 05). Columns per 01b §6.2.
return new class extends Migration
{
    public function up(): void
    {
        // Retention 90 days (iam:purge). No raw usernames: SHA-256 of the lowercased attempt.
        Schema::create('iam_login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->hash64('username_hash');
            $table->ip('ip');
            $table->boolFlag('succeeded');
            $table->ts('attempted_at');

            $table->index(['username_hash', 'attempted_at'], 'idx_iam_login_attempts_username_hash_attempted_at');
            $table->index(['ip', 'attempted_at'], 'idx_iam_login_attempts_ip_attempted_at');
        });

        SchemaMacros::check('iam_login_attempts', 'succeeded', 'succeeded IN (0,1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_login_attempts');
    }
};
