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
        Schema::create('iam_users', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->code('username', 32)->unique('uq_iam_users_username'); // lowercase [a-z0-9._-]{3,32}
            $table->enc('email_enc')->nullable();
            $table->bidx('email_bidx')->nullable()->unique('uq_iam_users_email_bidx'); // normalised lowercase email
            $table->str('display_name', 100);
            $table->code('password_hash', 255); // Argon2id
            $table->code('status', 32);
            $table->boolFlag('must_change_password');
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->ts('locked_until')->nullable();
            $table->ts('last_login_at')->nullable();
            $table->xref('employee_ulid', nullable: true)->unique('uq_iam_users_employee_ulid'); // one account per employee
            $table->xref('created_by', nullable: true);
            $table->ver();
            $table->stamps();

            $table->index(['status', 'last_login_at'], 'idx_iam_users_status_last_login_at');
        });

        SchemaMacros::check('iam_users', 'status', "status IN ('active','disabled')");
        SchemaMacros::check('iam_users', 'must_change_password', 'must_change_password IN (0,1)');
        SchemaMacros::check('iam_users', 'username', "username REGEXP '^[a-z0-9._-]{3,32}$'");
    }

    public function down(): void
    {
        Schema::dropIfExists('iam_users');
    }
};
