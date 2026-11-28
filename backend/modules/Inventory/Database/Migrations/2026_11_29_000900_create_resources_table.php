<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer resources on provider connections (ADR-0007): one row per (connection, type, provider id), with
 * management, lifecycle and billing state kept apart. The CMP id is what CloudBill will reference (Phase 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->uuid('zone_item_id')->nullable();
            $table->string('type', 50);
            $table->string('external_id', 255);
            $table->string('name');
            $table->uuid('customer_id')->nullable();
            $table->uuid('provider_account_id')->nullable();
            $table->string('management_state', 20);
            $table->string('lifecycle_state', 20);
            $table->string('billing_mode', 30);
            $table->jsonb('attributes')->default('{}');
            $table->timestampTz('observed_at');
            $table->timestampTz('missing_since')->nullable();
            $table->unsignedSmallInteger('missed_syncs')->default(0);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->restrictOnDelete();
            $table->foreign(['connection_id', 'zone_item_id'])->references(['connection_id', 'id'])->on('inventory_items')->nullOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign('provider_account_id')->references('id')->on('provider_accounts')->nullOnDelete();
            $table->unique(['connection_id', 'type', 'external_id']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'customer_id', 'type']);
        });
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_management_check CHECK (management_state IN ('discovered', 'managed', 'released', 'ignored'))");
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_lifecycle_check CHECK (lifecycle_state IN ('provisioning', 'transitioning', 'running', 'stopped', 'suspended', 'error', 'destroyed', 'deleting', 'deleted', 'unknown'))");
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_billing_check CHECK (billing_mode IN ('pending_decision', 'billable', 'non_billable', 'existing_association'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('resources');
    }
};
