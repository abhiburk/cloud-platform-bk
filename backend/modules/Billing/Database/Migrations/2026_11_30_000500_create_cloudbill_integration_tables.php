<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CloudBill integration (Phase 14, ADR-0032): connection settings (secrets encrypted by the model), explicit customer
 * links, what CloudBill was last told per resource, inventory reconciliations and usage delivery batches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->string('cloudbill_url', 255)->nullable();
            $table->text('cloudbill_api_key')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->string('integration_id', 64)->nullable();
            $table->string('webhook_endpoint_id', 64)->nullable();
            $table->jsonb('meter_codes')->default('{}');
            $table->string('health_status', 20)->nullable();
            $table->string('health_message', 1000)->nullable();
            $table->timestampTz('health_checked_at')->nullable();
            $table->timestampTz('resource_types_declared_at')->nullable();
        });

        Schema::create('billing_customer_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('customer_id');
            $table->string('cloudbill_customer_id', 64);
            $table->string('cloudbill_external_id', 255)->nullable();
            $table->string('billing_account_id', 64)->nullable();
            $table->string('source', 20);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->unique('customer_id');
            $table->unique(['tenant_id', 'cloudbill_customer_id']);
        });
        DB::statement("ALTER TABLE billing_customer_links ADD CONSTRAINT billing_customer_links_source_check CHECK (source IN ('created', 'linked'))");

        Schema::table('billing_registrations', function (Blueprint $table): void {
            $table->string('billing_state', 20)->nullable();          // what CloudBill was last told
            $table->timestampTz('billing_state_at')->nullable();
            $table->string('remote_status', 20)->nullable();          // what CloudBill last reported (webhooks)
            $table->unsignedInteger('remote_version')->nullable();
        });
        DB::statement('ALTER TABLE billing_registrations DROP CONSTRAINT billing_registrations_status_check');
        DB::statement("ALTER TABLE billing_registrations ADD CONSTRAINT billing_registrations_status_check CHECK (status IN ('pending', 'registered', 'failed', 'out_of_sync'))");
        DB::statement("ALTER TABLE billing_registrations ADD CONSTRAINT billing_registrations_state_check CHECK (billing_state IS NULL OR billing_state IN ('active', 'suspended', 'terminated'))");

        Schema::create('billing_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('sync_key', 255);
            $table->timestampTz('as_of');
            $table->unsignedInteger('resource_count');
            $table->string('status', 20);
            $table->jsonb('summary')->default('{}');
            $table->jsonb('discrepancies')->default('[]');
            $table->string('error', 1000)->nullable();
            $table->timestampTz('created_at');

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'sync_key']);
            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement("ALTER TABLE billing_reconciliations ADD CONSTRAINT billing_reconciliations_status_check CHECK (status IN ('succeeded', 'failed'))");

        Schema::create('billing_usage_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('batch_key', 255);
            $table->string('cloudbill_batch_id', 64)->nullable();
            $table->unsignedInteger('events');
            $table->unsignedInteger('accepted')->default(0);
            $table->unsignedInteger('duplicate')->default(0);
            $table->unsignedInteger('rejected')->default(0);
            $table->jsonb('errors')->default('[]');
            $table->string('status', 20);
            $table->string('error', 1000)->nullable();
            $table->timestampTz('created_at');

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement("ALTER TABLE billing_usage_deliveries ADD CONSTRAINT billing_usage_deliveries_status_check CHECK (status IN ('delivered', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_usage_deliveries');
        Schema::dropIfExists('billing_reconciliations');
        DB::statement('ALTER TABLE billing_registrations DROP CONSTRAINT IF EXISTS billing_registrations_state_check');
        Schema::table('billing_registrations', fn (Blueprint $t) => $t->dropColumn(['billing_state', 'billing_state_at', 'remote_status', 'remote_version']));
        Schema::dropIfExists('billing_customer_links');
        Schema::table('billing_settings', fn (Blueprint $t) => $t->dropColumn(['cloudbill_url', 'cloudbill_api_key', 'webhook_secret', 'integration_id', 'webhook_endpoint_id',
            'meter_codes', 'health_status', 'health_message', 'health_checked_at', 'resource_types_declared_at']));
    }
};
