<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Infrastructure inventory per provider connection (Phase 5, ADR-0021). One row per (connection, kind, provider id),
 * so repeated synchronisation never duplicates; parent and zone references cannot cross connections (composite FKs).
 * Rows are never deleted by synchronisation: missing items are marked, then flagged removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_sync_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->string('trigger', 20);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->jsonb('summary')->default('{}');
            $table->string('error', 500)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
            $table->index(['connection_id', 'started_at']);
        });
        DB::statement("ALTER TABLE inventory_sync_runs ADD CONSTRAINT inventory_sync_runs_status_check CHECK (status IN ('running', 'succeeded', 'partially_failed', 'failed'))");
        DB::statement("ALTER TABLE inventory_sync_runs ADD CONSTRAINT inventory_sync_runs_trigger_check CHECK (trigger IN ('manual', 'scheduled', 'retry'))");
        // At most one synchronisation per connection at a time (DB-enforced, not a cache lock).
        DB::statement("CREATE UNIQUE INDEX inventory_sync_runs_one_running ON inventory_sync_runs (connection_id) WHERE status = 'running'");

        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->string('kind', 30);
            $table->string('external_id', 255);
            $table->string('name');
            $table->string('status', 20);
            $table->string('provider_state', 100)->nullable();
            $table->uuid('parent_id')->nullable();
            $table->uuid('zone_id')->nullable();
            $table->jsonb('attributes')->default('{}');
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('missing_since')->nullable();
            $table->unsignedSmallInteger('missed_syncs')->default(0);
            $table->timestampTz('removed_at')->nullable();
            $table->uuid('last_sync_run_id')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
            $table->unique(['connection_id', 'kind', 'external_id']);
            $table->unique(['connection_id', 'id']);
            $table->index(['tenant_id', 'connection_id', 'kind']);
            $table->index(['connection_id', 'removed_at']);
        });
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->foreign(['connection_id', 'parent_id'])->references(['connection_id', 'id'])->on('inventory_items')->nullOnDelete();
            $table->foreign(['connection_id', 'zone_id'])->references(['connection_id', 'id'])->on('inventory_items')->nullOnDelete();
            $table->foreign('last_sync_run_id')->references('id')->on('inventory_sync_runs')->nullOnDelete();
        });
        DB::statement("ALTER TABLE inventory_items ADD CONSTRAINT inventory_items_status_check CHECK (status IN ('available', 'unavailable', 'disabled', 'unknown'))");

        Schema::create('inventory_sync_states', function (Blueprint $table): void {
            $table->uuid('connection_id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('last_run_id')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->timestampTz('last_attempt_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestampTz('next_retry_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
            $table->foreign('last_run_id')->references('id')->on('inventory_sync_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_sync_states');
        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('inventory_sync_runs');
    }
};
