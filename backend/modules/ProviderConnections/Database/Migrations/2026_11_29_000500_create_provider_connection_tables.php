<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Provider connections, their detected capabilities and health history (docs/PROVIDER_ADAPTERS.md §1). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('provider_type', 50);
            $table->string('name', 100);
            $table->string('endpoint_url', 2048);
            // Encrypted with CLOUD_PLATFORM_CREDENTIALS_KEY (not APP_KEY). Never selected into API output.
            $table->text('credentials');
            $table->timestampTz('credentials_changed_at');
            $table->jsonb('config')->default('{}');
            $table->string('status', 20);
            $table->string('status_message', 500)->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampTz('last_healthy_at')->nullable();
            $table->string('provider_version', 100)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement('CREATE UNIQUE INDEX provider_connections_tenant_name_unique ON provider_connections (tenant_id, lower(name))');
        DB::statement("ALTER TABLE provider_connections ADD CONSTRAINT provider_connections_status_check CHECK (status IN ('pending', 'active', 'degraded', 'unreachable', 'auth_failed', 'disabled'))");

        Schema::create('connection_capabilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->string('capability', 50);
            $table->boolean('supported');
            $table->jsonb('constraints')->default('{}');
            $table->timestampTz('detected_at');

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
            $table->unique(['connection_id', 'capability']);
        });

        Schema::create('connection_health_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->string('outcome', 20);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('provider_version', 100)->nullable();
            $table->string('message', 500)->nullable();
            $table->timestampTz('checked_at');

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->cascadeOnDelete();
            $table->index(['connection_id', 'checked_at']);
        });
        DB::statement("ALTER TABLE connection_health_checks ADD CONSTRAINT connection_health_checks_outcome_check CHECK (outcome IN ('ok', 'unavailable', 'auth_failed', 'error'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('connection_health_checks');
        Schema::dropIfExists('connection_capabilities');
        Schema::dropIfExists('provider_connections');
    }
};
