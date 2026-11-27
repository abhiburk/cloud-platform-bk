<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant ownership for the Phase 1 reliability kernel tables (planned in their migration). Lives in Platform because
 * Shared must not reference the tenants table (module layers, docs/MODULE_BOUNDARIES.md).
 * Audit entries may have no tenant (installation-level actions); the others always belong to one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('idempotency_keys', function (Blueprint $table): void {
            $table->foreignUuid('tenant_id')->after('id')->constrained('tenants')->restrictOnDelete();
            $table->dropUnique(['scope_type', 'scope_id', 'key']);
            $table->unique(['tenant_id', 'scope_type', 'scope_id', 'key']);
        });

        Schema::table('outbox_messages', function (Blueprint $table): void {
            $table->foreignUuid('tenant_id')->after('id')->constrained('tenants')->restrictOnDelete();
            $table->index('tenant_id');
        });

        Schema::table('inbound_webhook_events', function (Blueprint $table): void {
            $table->foreignUuid('tenant_id')->after('id')->constrained('tenants')->restrictOnDelete();
            $table->dropUnique(['source', 'event_id']);
            $table->unique(['tenant_id', 'source', 'event_id']);
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->foreignUuid('tenant_id')->nullable()->after('id')->constrained('tenants')->restrictOnDelete();
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tenant_id');
        });
        Schema::table('inbound_webhook_events', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'source', 'event_id']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->unique(['source', 'event_id']);
        });
        Schema::table('outbox_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tenant_id');
        });
        Schema::table('idempotency_keys', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'scope_type', 'scope_id', 'key']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->unique(['scope_type', 'scope_id', 'key']);
        });
    }
};
