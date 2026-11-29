<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Customer webhooks (Phase 20, ADR-0038): endpoints with encrypted signing secrets, and every delivery with its attempts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('customer_id');
            $table->string('url', 500);
            $table->string('description', 200)->nullable();
            $table->jsonb('event_types');
            $table->text('secret');                                  // encrypted (needed to sign); shown once
            $table->string('status', 10)->default('active');
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->string('disabled_reason', 300)->nullable();
            $table->timestampsTz();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'customer_id', 'status']);
        });
        DB::statement("ALTER TABLE webhook_endpoints ADD CONSTRAINT webhook_endpoints_status CHECK (status IN ('active', 'disabled'))");

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('endpoint_id');
            $table->uuid('event_id');
            $table->string('event_type', 60);
            $table->jsonb('payload');
            $table->string('status', 12);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('last_status_code')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedInteger('last_duration_ms')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['tenant_id', 'endpoint_id'])->references(['tenant_id', 'id'])->on('webhook_endpoints')->cascadeOnDelete();
            $table->unique(['endpoint_id', 'event_id']);
            $table->index(['status', 'next_attempt_at']);
            $table->index(['endpoint_id', 'created_at']);
        });
        DB::statement("ALTER TABLE webhook_deliveries ADD CONSTRAINT webhook_deliveries_status CHECK (status IN ('pending', 'delivered', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};
