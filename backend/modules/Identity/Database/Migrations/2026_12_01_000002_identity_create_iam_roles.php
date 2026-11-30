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
        Schema::create('iam_roles', function (Blueprint $table): void {
            $table->id();
            $table->code('code', 32)->unique('uq_iam_roles_code');
            $table->str('name', 64);
            $table->boolFlag('is_privileged');
            $table->boolFlag('requires_mfa');
        });

        SchemaMacros::check('iam_roles', 'is_privileged', 'is_privileged IN (0,1)');
        SchemaMacros::check('iam_roles', 'requires_mfa', 'requires_mfa IN (0,1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_roles');
    }
};
