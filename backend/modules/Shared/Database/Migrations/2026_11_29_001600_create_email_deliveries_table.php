<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transactional email (Phase 10A, ADR-0029): one row per message — what, to whom, and whether it went out. Content
 * is not stored (it may contain one-time links); delivery runs through the outbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('template', 100);
            $table->string('recipient', 320);
            $table->string('subject', 255);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 1000)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement("ALTER TABLE email_deliveries ADD CONSTRAINT email_deliveries_status_check CHECK (status IN ('queued', 'sent', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('email_deliveries');
    }
};
