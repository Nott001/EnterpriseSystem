<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Privacy (spec 12). Incident and breach register. 01b §6.8 with the fields added by ADR 036 item 21.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_incidents', function (Blueprint $table): void {
            $table->id();
            $table->ulidPublic();
            $table->str('title', 200);
            $table->code('category', 32);
            $table->code('severity', 16);
            $table->ts('discovered_at');
            $table->boolean('is_personal_data_breach')->default(false);
            $table->ts('npc_deadline_at')->nullable();
            $table->ts('npc_notified_at')->nullable();
            $table->ts('subjects_notified_at')->nullable();
            $table->unsignedInteger('est_subjects')->nullable();
            $table->code('status', 16);
            $table->text('root_cause')->nullable();
            $table->text('corrective_actions')->nullable();
            $table->str('reported_by_note', 200)->nullable();
            $table->text('systems_affected')->nullable();
            $table->text('data_affected')->nullable();
            $table->text('containment_actions')->nullable();
            $table->text('lessons_learned')->nullable();
            $table->xref('created_by');
            $table->ver();
            $table->stamps();
            $table->index(['status', 'npc_deadline_at'], 'idx_prv_incidents_status_npc_deadline_at');
        });

        SchemaMacros::check('prv_incidents', 'severity', "severity IN ('low','medium','high','critical')");
        SchemaMacros::check('prv_incidents', 'status', "status IN ('open','contained','closed')");
        SchemaMacros::check('prv_incidents', 'est_subjects', 'est_subjects IS NULL OR est_subjects >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_incidents');
    }
};
