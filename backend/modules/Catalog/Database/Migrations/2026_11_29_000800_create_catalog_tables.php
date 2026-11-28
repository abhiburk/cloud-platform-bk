<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Technical catalog (Phase 7): customer-facing locations, technical offerings, and their availability per location
 * with the provider items that realise them. No prices: those are CloudBill's, linked by code (Q-15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->uuid('zone_item_id');
            $table->string('code', 50);
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->string('status', 20);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->restrictOnDelete();
            // The zone must be an inventory item of the same connection.
            $table->foreign(['connection_id', 'zone_item_id'])->references(['connection_id', 'id'])->on('inventory_items')->restrictOnDelete();
            $table->unique(['zone_item_id']);
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX locations_tenant_code_unique ON locations (tenant_id, lower(code))');
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_status_check CHECK (status IN ('active', 'inactive'))");

        Schema::create('technical_offerings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('code', 100);
            $table->string('name');
            $table->string('description', 1000)->nullable();
            $table->string('category', 20);
            $table->string('status', 20);
            $table->unsignedSmallInteger('cpu_cores')->nullable();
            $table->unsignedInteger('memory_mb')->nullable();
            $table->unsignedInteger('root_disk_gb')->nullable();
            $table->unsignedInteger('volume_size_gb')->nullable();
            // CloudBill mapping foundation (Phase 14 verifies the codes against CloudBill's catalog).
            $table->string('billing_service_code', 100)->nullable();
            $table->string('billing_offering_code', 100)->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX technical_offerings_tenant_code_unique ON technical_offerings (tenant_id, lower(code))');
        DB::statement("ALTER TABLE technical_offerings ADD CONSTRAINT technical_offerings_category_check CHECK (category IN ('compute', 'storage', 'public_ip', 'network', 'vpc'))");
        DB::statement("ALTER TABLE technical_offerings ADD CONSTRAINT technical_offerings_status_check CHECK (status IN ('draft', 'published', 'retired'))");

        Schema::create('offering_availabilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('offering_id');
            $table->uuid('location_id');
            $table->uuid('connection_id');
            // The provider item that realises the offering at this location (e.g. a CloudStack service offering).
            $table->uuid('provider_item_id')->nullable();
            $table->string('validation_status', 20);
            $table->jsonb('validation_errors')->default('[]');
            $table->timestampTz('validated_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'offering_id'])->references(['tenant_id', 'id'])->on('technical_offerings')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'location_id'])->references(['tenant_id', 'id'])->on('locations')->restrictOnDelete();
            // The provider item must belong to the location's connection.
            $table->foreign(['connection_id', 'provider_item_id'])->references(['connection_id', 'id'])->on('inventory_items')->restrictOnDelete();
            $table->unique(['offering_id', 'location_id']);
            $table->index(['connection_id']);
        });
        DB::statement("ALTER TABLE offering_availabilities ADD CONSTRAINT offering_availabilities_validation_check CHECK (validation_status IN ('pending', 'valid', 'invalid'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('offering_availabilities');
        Schema::dropIfExists('technical_offerings');
        Schema::dropIfExists('locations');
    }
};
