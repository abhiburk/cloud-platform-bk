<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11: the service lifecycle the provider decided (active / suspended / terminated) kept apart from what the
 * infrastructure reports (lifecycle_state) and from CMP management (management_state); delete protection; and one
 * history of everything that happened to a resource.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table): void {
            $table->string('service_state', 20)->default('active')->after('lifecycle_state');
            $table->boolean('termination_protection')->default(false)->after('service_state');
        });
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_service_check CHECK (service_state IN ('active', 'suspended', 'terminated'))");

        Schema::create('resource_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('resource_id');
            $table->string('kind', 40);
            $table->string('from_state', 30)->nullable();
            $table->string('to_state', 30)->nullable();
            $table->string('actor', 120)->nullable();
            $table->string('message', 1000)->nullable();
            $table->uuid('operation_id')->nullable();
            $table->timestampTz('created_at');

            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->cascadeOnDelete();
            $table->index(['resource_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_events');
        DB::statement('ALTER TABLE resources DROP CONSTRAINT resources_service_check');
        Schema::table('resources', function (Blueprint $table): void {
            $table->dropColumn(['service_state', 'termination_protection']);
        });
    }
};
