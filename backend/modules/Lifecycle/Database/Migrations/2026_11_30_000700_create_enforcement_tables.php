<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing enforcement execution (Phase 15, ADR-0033): one row per billing directive (unique per tenant — event
 * idempotency), one target per affected resource, each carried out as a lifecycle request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enforcements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('directive_id', 64);
            $table->string('action', 30);
            $table->string('scope', 30);
            $table->uuid('customer_id')->nullable();
            $table->string('status', 20);
            $table->string('remote_status', 30);
            $table->unsignedInteger('attempt')->default(0);       // billing's retry_count we executed
            $table->unsignedInteger('remote_version')->default(0);
            $table->string('reason_code', 100)->nullable();
            $table->string('reason_note', 1000)->nullable();
            $table->string('result', 20)->nullable();            // the final result we report
            $table->string('message', 1000)->nullable();
            $table->timestampTz('occurred_at')->nullable();
            $table->boolean('acknowledged')->default(false);     // final result accepted by billing
            $table->string('ack_error', 1000)->nullable();
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->nullOnDelete();
            $table->unique(['tenant_id', 'directive_id']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE enforcements ADD CONSTRAINT enforcements_status_check CHECK (status IN ('awaiting_approval', 'executing', 'completed', 'failed', 'rejected', 'cancelled'))");

        Schema::create('enforcement_targets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('enforcement_id');
            $table->uuid('resource_id');
            $table->uuid('lifecycle_request_id')->nullable();
            $table->string('status', 20);
            $table->string('message', 1000)->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->foreign('enforcement_id')->references('id')->on('enforcements')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->restrictOnDelete();
            $table->foreign('lifecycle_request_id')->references('id')->on('lifecycle_requests')->nullOnDelete();
            $table->unique(['enforcement_id', 'resource_id']);
        });
        DB::statement("ALTER TABLE enforcement_targets ADD CONSTRAINT enforcement_targets_status_check CHECK (status IN ('pending', 'completed', 'skipped', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('enforcement_targets');
        Schema::dropIfExists('enforcements');
    }
};
