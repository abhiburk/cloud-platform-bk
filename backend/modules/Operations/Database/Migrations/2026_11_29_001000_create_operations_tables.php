<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tracked infrastructure operations (ADR-0008, Phase 8): a row before any provider call, one active operation per
 * resource (DB-enforced), provider job reference, history of every state change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->uuid('resource_id')->nullable();
            $table->string('type', 50);
            $table->string('state', 20);
            $table->jsonb('request')->default('{}');
            $table->string('provider_job_ref', 255)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error_code', 50)->nullable();
            $table->string('error_message', 1000)->nullable();
            $table->string('requested_by_type', 50);
            $table->string('requested_by_id', 100)->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestampTz('next_check_at')->nullable();
            $table->timestampTz('lease_until')->nullable();
            $table->timestampTz('timeout_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->restrictOnDelete();
            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->restrictOnDelete();
            $table->index(['resource_id', 'created_at']);
            $table->index(['state', 'next_check_at']);
        });
        DB::statement("ALTER TABLE operations ADD CONSTRAINT operations_state_check CHECK (state IN ('pending', 'submitted', 'in_progress', 'verifying', 'succeeded', 'failed', 'cancelled'))");
        // One active changing operation per resource: duplicates are refused by the database.
        DB::statement("CREATE UNIQUE INDEX operations_one_active_per_resource ON operations (resource_id) WHERE state IN ('pending', 'submitted', 'in_progress', 'verifying')");

        Schema::create('operation_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('operation_id');
            $table->string('state', 20);
            $table->string('message', 1000)->nullable();
            $table->timestampTz('created_at');

            $table->foreign('operation_id')->references('id')->on('operations')->cascadeOnDelete();
            $table->index(['operation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_events');
        Schema::dropIfExists('operations');
    }
};
