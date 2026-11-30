<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

/**
 * aud_chain_head — Audit · spec 04 · single row (id = 1), locked FOR UPDATE on every audit insert
 * to serialize the hash chain (01b §6.1, LOG-02). Seeded with the genesis hash (64 zeros).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aud_chain_head', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_log_id');
            $table->hash64('last_hash');
        });

        SchemaMacros::check('aud_chain_head', 'singleton', 'id = 1');

        DB::table('aud_chain_head')->insert([
            'id' => 1,
            'last_log_id' => 0,
            'last_hash' => str_repeat('0', 64),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('aud_chain_head');
    }
};
