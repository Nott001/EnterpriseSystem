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
        Schema::create('iam_permissions', function (Blueprint $table): void {
            $table->id();
            $table->code('code', 64)->unique('uq_iam_permissions_code'); // e.g. employees.read_sensitive
            $table->code('module', 32);
            $table->str('description', 255);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_permissions');
    }
};
