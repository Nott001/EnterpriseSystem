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
        Schema::create('iam_role_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');

            $table->primary(['role_id', 'permission_id']);
            $table->index('permission_id', 'idx_iam_role_permissions_permission_id');
            $table->foreign('role_id', 'fk_iam_role_permissions_role')->references('id')->on('iam_roles')->cascadeOnDelete();
            $table->foreign('permission_id', 'fk_iam_role_permissions_permission')->references('id')->on('iam_permissions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_role_permissions');
    }
};
