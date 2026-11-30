<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec 05 database review: the nightly purge deletes by attempted_at alone, which neither existing index leads with.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('iam_login_attempts', function (Blueprint $table): void {
            $table->index('attempted_at', 'idx_iam_login_attempts_attempted_at');
        });
    }

    public function down(): void
    {
        Schema::table('iam_login_attempts', function (Blueprint $table): void {
            $table->dropIndex('idx_iam_login_attempts_attempted_at');
        });
    }
};
