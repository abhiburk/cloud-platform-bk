<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Usage (Phase 13, ADR-0031): collection runs and per-connection state, the provider's original records (stored once),
 * normalised versioned records traceable to them, and detected gaps. No money anywhere — CloudBill rates usage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_collection_states', function (Blueprint $table): void {
            $table->uuid('connection_id')->primary();
            $table->uuid('tenant_id');
            $table->date('collected_through')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->string('last_error', 1000)->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
        });

        Schema::create('usage_collection_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->string('trigger', 20);
            $table->string('status', 20);
            $table->date('window_from');
            $table->date('window_to');
            $table->jsonb('counts')->default('{}');
            $table->jsonb('failed_windows')->default('[]');
            $table->string('error', 1000)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
            $table->index(['connection_id', 'started_at']);
        });
        DB::statement("ALTER TABLE usage_collection_runs ADD CONSTRAINT usage_runs_status_check CHECK (status IN ('running', 'succeeded', 'partially_failed', 'failed'))");
        DB::statement("CREATE UNIQUE INDEX usage_runs_one_running ON usage_collection_runs (connection_id) WHERE status = 'running'");

        Schema::create('usage_raw_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->uuid('run_id');
            $table->char('source_key', 64);
            $table->jsonb('payload');
            $table->timestampTz('received_at');

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
            $table->foreign('run_id')->references('id')->on('usage_collection_runs')->cascadeOnDelete();
            $table->unique(['connection_id', 'source_key']);
        });

        Schema::create('usage_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->uuid('raw_record_id');
            $table->char('identity_key', 64);
            $table->unsignedInteger('version');
            $table->string('status', 20);
            $table->uuid('supersedes_id')->nullable();
            $table->string('event_id', 120)->unique();
            $table->uuid('resource_id')->nullable();
            $table->uuid('customer_id')->nullable();
            $table->string('resource_type', 50)->nullable();
            $table->string('provider_resource_id', 255);
            $table->string('meter', 50);
            $table->string('unit', 20);
            $table->decimal('quantity', 30, 9);
            $table->timestampTz('period_start');
            $table->timestampTz('period_end');
            $table->jsonb('attributes')->default('{}');
            $table->string('delivery_status', 20);
            $table->timestampTz('collected_at');
            $table->timestampsTz();

            $table->foreign('raw_record_id')->references('id')->on('usage_raw_records')->restrictOnDelete();
            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->nullOnDelete();
            $table->index(['resource_id', 'period_start']);
            $table->index(['customer_id', 'period_start']);
            $table->index(['tenant_id', 'delivery_status']);
        });
        DB::statement("ALTER TABLE usage_records ADD CONSTRAINT usage_records_status_check CHECK (status IN ('current', 'superseded'))");
        DB::statement("ALTER TABLE usage_records ADD CONSTRAINT usage_records_delivery_check CHECK (delivery_status IN ('pending', 'held', 'not_billable', 'delivered', 'failed'))");
        DB::statement('ALTER TABLE usage_records ADD CONSTRAINT usage_records_quantity_check CHECK (quantity >= 0)');
        DB::statement("CREATE UNIQUE INDEX usage_records_one_current ON usage_records (connection_id, identity_key) WHERE status = 'current'");

        Schema::create('usage_gaps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('resource_id');
            $table->string('meter', 50);
            $table->date('day');
            $table->string('status', 20);
            $table->timestampTz('detected_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->cascadeOnDelete();
            $table->unique(['resource_id', 'meter', 'day']);
        });
        DB::statement("ALTER TABLE usage_gaps ADD CONSTRAINT usage_gaps_status_check CHECK (status IN ('open', 'resolved'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_gaps');
        Schema::dropIfExists('usage_records');
        Schema::dropIfExists('usage_raw_records');
        Schema::dropIfExists('usage_collection_runs');
        Schema::dropIfExists('usage_collection_states');
    }
};
