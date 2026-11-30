<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** sys_idempotency_keys — platform (Shared) · spec 04 · purged after 24 h (01b §6.1, 02 §5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sys_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->code('idem_key', 64);
            $table->xref('user_ulid');
            $table->code('method', 8);
            $table->str('path', 255);
            $table->hash64('request_hash');
            $table->unsignedSmallInteger('response_status');
            $table->json('response_body'); // never contains secrets or SPI
            $table->ts('created_at');

            $table->unique(['user_ulid', 'idem_key'], 'uq_sys_idempotency_keys_user_ulid_idem_key');
            $table->index('created_at', 'idx_sys_idempotency_keys_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sys_idempotency_keys');
    }
};
