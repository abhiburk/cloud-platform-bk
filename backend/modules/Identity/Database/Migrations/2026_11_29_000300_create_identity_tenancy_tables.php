<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned identities (ADR-0005): staff users gain tenant, status and MFA; portal users and their customer
 * memberships are added. Emails are unique per tenant, case-insensitive.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX staff_users_email_unique');
        Schema::table('staff_users', function (Blueprint $table): void {
            $table->foreignUuid('tenant_id')->after('id')->constrained('tenants')->restrictOnDelete();
            $table->string('status', 20)->default('active')->after('password');
            $table->text('mfa_secret')->nullable()->after('status');
            $table->timestampTz('mfa_enabled_at')->nullable()->after('mfa_secret');
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX staff_users_tenant_email_unique ON staff_users (tenant_id, lower(email))');
        DB::statement("ALTER TABLE staff_users ADD CONSTRAINT staff_users_status_check CHECK (status IN ('active', 'disabled'))");

        Schema::create('portal_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->string('status', 20)->default('active');
            $table->rememberToken();
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement('CREATE UNIQUE INDEX portal_users_tenant_email_unique ON portal_users (tenant_id, lower(email))');
        DB::statement("ALTER TABLE portal_users ADD CONSTRAINT portal_users_status_check CHECK (status IN ('active', 'disabled'))");

        Schema::create('memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portal_user_id');
            $table->uuid('customer_id');
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            // Composite FKs: user and customer must belong to the membership's tenant.
            $table->foreign(['tenant_id', 'portal_user_id'])->references(['tenant_id', 'id'])->on('portal_users')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->unique(['portal_user_id', 'customer_id']);
            $table->index(['tenant_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('portal_users');
        DB::statement('DROP INDEX staff_users_tenant_email_unique');
        Schema::table('staff_users', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'id']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['status', 'mfa_secret', 'mfa_enabled_at']);
        });
        DB::statement('ALTER TABLE staff_users DROP CONSTRAINT IF EXISTS staff_users_status_check');
        DB::statement('CREATE UNIQUE INDEX staff_users_email_unique ON staff_users (lower(email))');
    }
};
