<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** sys_settings — Settings · spec 04 (01b §6.1). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sys_settings', function (Blueprint $table): void {
            $table->id();
            $table->code('group', 32);
            $table->code('key', 64);
            $table->json('value');
            $table->unsignedInteger('version')->default(1);
            $table->xref('updated_by', nullable: true);
            $table->ts('updated_at');

            $table->unique(['group', 'key'], 'uq_sys_settings_group_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sys_settings');
    }
};
