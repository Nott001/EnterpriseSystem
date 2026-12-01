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
        Schema::create('hr_positions', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('code', 16)->unique('uq_hr_positions_code');
            $table->str('title', 100);
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolFlag('active', true);
            $table->stamps();

            $table->index('department_id', 'idx_hr_positions_department_id');
            $table->foreign('department_id', 'fk_hr_positions_department')->references('id')->on('hr_departments')
                ->restrictOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('hr_positions', 'active', 'active IN (0,1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_positions');
    }
};
