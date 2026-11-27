<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared reliability kernel (roadmap P-2, ADR-0009, reliability-architecture.md):
 * idempotency keys, transactional outbox, webhook inbox, audit log.
 *
 * tenant_id (NOT NULL + FK) is added in Phase 2 together with the tenants table; these tables are empty until then.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('scope_type', 100);
            $table->string('scope_id', 100);
            $table->string('key', 255);
            $table->string('request_method', 10);
            $table->string('request_path', 512);
            $table->char('request_hash', 64);
            $table->string('status', 20);
            $table->smallInteger('response_status')->nullable();
            $table->jsonb('response_headers')->nullable();
            $table->text('response_body')->nullable();
            $table->timestampTz('expires_at')->index();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('created_at');

            $table->unique(['scope_type', 'scope_id', 'key']);
        });
        DB::statement("ALTER TABLE idempotency_keys ADD CONSTRAINT idempotency_keys_status_check CHECK (status IN ('processing', 'completed'))");

        Schema::create('outbox_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('topic', 150);
            $table->string('aggregate_type', 100);
            $table->string('aggregate_id', 100);
            $table->string('dedupe_key', 255)->unique();
            $table->jsonb('payload');
            $table->string('status', 20);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at');
            $table->text('last_error')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['aggregate_type', 'aggregate_id', 'created_at']);
        });
        DB::statement("ALTER TABLE outbox_messages ADD CONSTRAINT outbox_messages_status_check CHECK (status IN ('pending', 'delivered', 'failed'))");

        Schema::create('inbound_webhook_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source', 50);
            $table->string('event_id', 255);
            $table->string('event_type', 150);
            $table->jsonb('payload');
            $table->string('status', 20);
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();

            $table->unique(['source', 'event_id']);
            $table->index(['status', 'received_at']);
        });
        DB::statement("ALTER TABLE inbound_webhook_events ADD CONSTRAINT inbound_webhook_events_status_check CHECK (status IN ('received', 'processed', 'failed'))");

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('actor_type', 50);
            $table->string('actor_id', 100)->nullable();
            $table->string('action', 150);
            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id', 100)->nullable();
            $table->jsonb('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->uuid('request_id')->nullable();
            $table->timestampTz('created_at');

            $table->index(['subject_type', 'subject_id']);
            $table->index(['actor_type', 'actor_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('inbound_webhook_events');
        Schema::dropIfExists('outbox_messages');
        Schema::dropIfExists('idempotency_keys');
    }
};
