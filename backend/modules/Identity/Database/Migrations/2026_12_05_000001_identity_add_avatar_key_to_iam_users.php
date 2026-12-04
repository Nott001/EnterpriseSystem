<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Identity: the account holder's own profile picture (ADR 043). Private S3 key prefix; the API serves the image.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('iam_users', function (Blueprint $table): void {
            $table->str('avatar_key', 255)->nullable()->after('display_name');
        });
    }

    public function down(): void
    {
        Schema::table('iam_users', function (Blueprint $table): void {
            $table->dropColumn('avatar_key');
        });
    }
};
