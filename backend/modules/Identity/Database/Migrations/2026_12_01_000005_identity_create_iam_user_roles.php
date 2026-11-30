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
        Schema::create('iam_user_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->xref('granted_by', nullable: true);
            $table->ts('granted_at');
            $table->str('reason', 500)->nullable();

            $table->primary(['user_id', 'role_id']);
            $table->index('role_id', 'idx_iam_user_roles_role_id');
            $table->foreign('user_id', 'fk_iam_user_roles_user')->references('id')->on('iam_users')->cascadeOnDelete();
            $table->foreign('role_id', 'fk_iam_user_roles_role')->references('id')->on('iam_roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_user_roles');
    }
};
