<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Employees (spec 07). Columns per 01b §6.3.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('code', 16)->unique('uq_hr_departments_code');
            $table->str('name', 100);
            $table->boolFlag('active', true);
            $table->stamps();
        });

        SchemaMacros::check('hr_departments', 'active', 'active IN (0,1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_departments');
    }
};
