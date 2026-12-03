<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

/** ADR 037 item 8: an export may be an encrypted ZIP bundle (the DSAR access bundle). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `rpt_exports` DROP CHECK `chk_rpt_exports_format`');
        SchemaMacros::check('rpt_exports', 'format', "format IN ('csv','pdf','zip')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `rpt_exports` DROP CHECK `chk_rpt_exports_format`');
        SchemaMacros::check('rpt_exports', 'format', "format IN ('csv','pdf')");
    }
};
