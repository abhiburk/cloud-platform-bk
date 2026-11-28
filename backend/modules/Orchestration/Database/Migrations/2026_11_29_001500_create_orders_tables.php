<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orders (Phase 10): one requested resource each, its validation inputs, billing workflow, the provisioning operation
 * and the resource it produced. History in order_events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('customer_id');
            $table->uuid('offering_id');
            $table->uuid('location_id');
            $table->uuid('connection_id');
            $table->string('category', 20);
            $table->string('name', 100);
            $table->jsonb('parameters')->default('{}');
            $table->string('status', 30);
            $table->string('billing_policy', 30);
            $table->string('preauthorization_mode', 30)->nullable();
            $table->string('preauthorization_reference', 255)->nullable();
            $table->string('subscription_reference', 255)->nullable();
            $table->string('billing_service_code', 100)->nullable();
            $table->string('billing_offering_code', 100)->nullable();
            $table->uuid('operation_id')->nullable();
            $table->string('result_external_id', 255)->nullable();
            $table->uuid('resource_id')->nullable();
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->string('error_code', 50)->nullable();
            $table->string('error_message', 1000)->nullable();
            $table->string('requested_by_type', 50);
            $table->string('requested_by_id', 100)->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestampTz('next_attempt_at')->nullable();
            $table->timestampTz('lease_until')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'offering_id'])->references(['tenant_id', 'id'])->on('technical_offerings')->restrictOnDelete();
            $table->foreign(['tenant_id', 'location_id'])->references(['tenant_id', 'id'])->on('locations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->restrictOnDelete();
            $table->foreign('operation_id')->references('id')->on('operations')->nullOnDelete();
            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->nullOnDelete();
            $table->unique('operation_id');
            $table->index(['tenant_id', 'customer_id', 'created_at']);
            $table->index(['status', 'next_attempt_at']);
        });
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('received', 'awaiting_preauthorization', 'provisioning', 'completed', 'failed', 'rejected', 'cancelled'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_category_check CHECK (category IN ('compute', 'storage', 'public_ip', 'network', 'vpc'))");

        Schema::create('order_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('order_id');
            $table->string('status', 30);
            $table->string('message', 1000)->nullable();
            $table->timestampTz('created_at');

            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('orders');
    }
};
