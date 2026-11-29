<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11: lifecycle requests (requested → pending → completed | failed, one open per resource), drift records
 * (one open per resource and kind) and scheduled operations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lifecycle_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('resource_id');
            $table->string('transition', 20);
            $table->string('status', 20);
            $table->string('source', 20);
            $table->string('requested_by_type', 50)->nullable();
            $table->string('requested_by_id', 100)->nullable();
            $table->string('reason', 1000)->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->uuid('operation_id')->nullable();
            $table->string('error', 1000)->nullable();
            $table->timestampTz('scheduled_for')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->cascadeOnDelete();
            $table->foreign('operation_id')->references('id')->on('operations')->nullOnDelete();
            $table->index(['resource_id', 'created_at']);
            $table->index(['status', 'scheduled_for']);
        });
        DB::statement("ALTER TABLE lifecycle_requests ADD CONSTRAINT lifecycle_requests_transition_check CHECK (transition IN ('activate', 'deactivate', 'suspend', 'restore', 'terminate'))");
        DB::statement("ALTER TABLE lifecycle_requests ADD CONSTRAINT lifecycle_requests_status_check CHECK (status IN ('requested', 'pending', 'completed', 'failed', 'cancelled'))");
        DB::statement("CREATE UNIQUE INDEX lifecycle_requests_one_open ON lifecycle_requests (resource_id) WHERE status IN ('requested', 'pending')");

        Schema::create('resource_drifts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('resource_id');
            $table->uuid('connection_id');
            $table->string('kind', 40);
            $table->string('status', 20);
            $table->string('details', 1000)->nullable();
            $table->uuid('reconcile_operation_id')->nullable();
            $table->string('resolution', 30)->nullable();
            $table->string('resolved_by', 120)->nullable();
            $table->timestampTz('detected_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->cascadeOnDelete();
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE resource_drifts ADD CONSTRAINT resource_drifts_status_check CHECK (status IN ('open', 'resolved'))");
        DB::statement("CREATE UNIQUE INDEX resource_drifts_one_open ON resource_drifts (resource_id, kind) WHERE status = 'open'");

        Schema::create('schedules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('resource_id');
            $table->uuid('customer_id');
            $table->string('action', 50);
            $table->string('cron', 100);
            $table->string('timezone', 64);
            $table->boolean('enabled')->default(true);
            $table->timestampTz('next_run_at')->nullable();
            $table->timestampTz('last_run_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->string('last_message', 1000)->nullable();
            $table->string('created_by_type', 50);
            $table->string('created_by_id', 100)->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->index(['enabled', 'next_run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('resource_drifts');
        Schema::dropIfExists('lifecycle_requests');
    }
};
