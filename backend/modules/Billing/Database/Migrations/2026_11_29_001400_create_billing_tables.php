<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing hooks (Phase 10): the tenant's default billing workflow, and one registration per resource so a resource
 * can never be registered twice (C §10). The CloudBill side arrives in Phase 14.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $table): void {
            $table->uuid('tenant_id')->primary();
            $table->string('default_policy', 30);
            $table->string('default_preauthorization_mode', 30);
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE billing_settings ADD CONSTRAINT billing_settings_policy_check CHECK (default_policy IN ('none', 'register', 'preauthorize', 'existing_subscription'))");
        DB::statement("ALTER TABLE billing_settings ADD CONSTRAINT billing_settings_mode_check CHECK (default_preauthorization_mode IN ('price_check', 'credit_check', 'wallet_hold'))");

        Schema::create('billing_registrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('resource_id');
            $table->uuid('customer_id');
            $table->uuid('order_id')->nullable();
            $table->string('policy', 30);
            $table->string('service_code', 100)->nullable();
            $table->string('offering_code', 100)->nullable();
            $table->string('subscription_reference', 255)->nullable();
            $table->string('preauthorization_reference', 255)->nullable();
            $table->string('status', 20);
            $table->string('billing_reference', 255)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error', 1000)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('registered_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->unique('resource_id');
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE billing_registrations ADD CONSTRAINT billing_registrations_status_check CHECK (status IN ('pending', 'registered', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_registrations');
        Schema::dropIfExists('billing_settings');
    }
};
