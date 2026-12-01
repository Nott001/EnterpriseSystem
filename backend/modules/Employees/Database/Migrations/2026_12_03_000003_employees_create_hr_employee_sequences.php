<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Employees (spec 07). Columns per 01b §6.3; the row for a year is locked FOR UPDATE when a number is issued.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employee_sequences', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_seq')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_sequences');
    }
};
