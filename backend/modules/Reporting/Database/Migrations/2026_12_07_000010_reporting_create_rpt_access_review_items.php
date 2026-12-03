<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Shared\Infrastructure\Database\SchemaMacros;

// Reporting (spec 11 §3.4). 01b §6.7. snapshot holds roles, MFA, last login and employee status at review time.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpt_access_review_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('review_id');
            $table->xref('user_ulid');
            $table->json('snapshot');
            $table->code('decision', 32);
            $table->str('comment', 500)->nullable();
            $table->xref('decided_by', true);
            $table->ts('decided_at')->nullable();
            $table->unique(['review_id', 'user_ulid'], 'uq_rpt_access_review_items_review_id_user_ulid');
            $table->foreign('review_id', 'fk_rpt_access_review_items_review')->references('id')->on('rpt_access_reviews')
                ->cascadeOnDelete()->restrictOnUpdate();
        });

        SchemaMacros::check('rpt_access_review_items', 'decision', "decision IN ('pending','keep','change','disable')");
    }

    public function down(): void
    {
        Schema::dropIfExists('rpt_access_review_items');
    }
};
