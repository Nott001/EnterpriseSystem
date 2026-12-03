<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Employees (spec 12, ADR 036 item 11): a blocked employee is hidden from HR screens and reports until the
// retention period ends. Nullable; null means not blocked.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_employees', function (Blueprint $table): void {
            $table->ts('blocked_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('hr_employees', function (Blueprint $table): void {
            $table->dropColumn('blocked_at');
        });
    }
};
