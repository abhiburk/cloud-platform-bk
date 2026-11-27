<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Installation identity, provider tenant and its hostnames (docs/MULTI_TENANCY.md, ADR-0004). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->timestampTz('installed_at');
            $table->timestampsTz();
        });
        // Exactly one installation per deployment.
        DB::statement('CREATE UNIQUE INDEX installations_single_row ON installations ((true))');

        Schema::create('tenants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug', 100)->unique();
            $table->string('status', 20);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active', 'suspended'))");

        Schema::create('tenant_domains', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('hostname', 253);
            $table->boolean('is_primary')->default(false);
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();

            $table->index('tenant_id');
        });
        DB::statement('CREATE UNIQUE INDEX tenant_domains_hostname_unique ON tenant_domains (lower(hostname))');
        DB::statement('CREATE UNIQUE INDEX tenant_domains_one_primary ON tenant_domains (tenant_id) WHERE is_primary');
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('installations');
    }
};
