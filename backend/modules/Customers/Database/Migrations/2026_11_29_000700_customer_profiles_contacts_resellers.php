<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: operational customer profile and contacts, resellers (one level, Q-03) and customer ownership.
 * Operational data only: billing profiles, tax details and prices are CloudBill's and are never stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resellers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name');
            $table->string('status', 20);
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX resellers_tenant_name_unique ON resellers (tenant_id, lower(name))');
        DB::statement("ALTER TABLE resellers ADD CONSTRAINT resellers_status_check CHECK (status IN ('active', 'suspended'))");

        Schema::table('customers', function (Blueprint $table): void {
            $table->uuid('reseller_id')->nullable()->after('tenant_id');
            $table->string('reference', 50)->nullable()->after('reseller_id');
            $table->string('type', 20)->default('company')->after('name');
            $table->string('legal_name')->nullable()->after('type');
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('website')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('closed_at')->nullable();

            // A customer can only belong to a reseller of its own tenant.
            $table->foreign(['tenant_id', 'reseller_id'])->references(['tenant_id', 'id'])->on('resellers')->restrictOnDelete();
            $table->index(['tenant_id', 'reseller_id']);
        });
        DB::statement('CREATE UNIQUE INDEX customers_tenant_reference_unique ON customers (tenant_id, lower(reference)) WHERE reference IS NOT NULL');
        DB::statement('ALTER TABLE customers DROP CONSTRAINT customers_status_check');
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_status_check CHECK (status IN ('active', 'suspended', 'closed'))");
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_type_check CHECK (type IN ('company', 'individual'))");

        Schema::create('customer_contacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('customer_id');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('role', 20);
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->index('customer_id');
        });
        DB::statement("ALTER TABLE customer_contacts ADD CONSTRAINT customer_contacts_role_check CHECK (role IN ('primary', 'technical', 'operations', 'other'))");
        DB::statement('CREATE UNIQUE INDEX customer_contacts_one_primary ON customer_contacts (customer_id) WHERE is_primary');
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
        DB::statement('DROP INDEX IF EXISTS customers_tenant_reference_unique');
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id', 'reseller_id']);
            $table->dropIndex(['tenant_id', 'reseller_id']);
            $table->dropColumn(['reseller_id', 'reference', 'type', 'legal_name', 'email', 'phone', 'country_code', 'website', 'notes', 'closed_at']);
        });
        DB::statement('ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_type_check');
        DB::statement('ALTER TABLE customers DROP CONSTRAINT customers_status_check');
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_status_check CHECK (status IN ('active', 'suspended'))");
        Schema::dropIfExists('resellers');
    }
};
