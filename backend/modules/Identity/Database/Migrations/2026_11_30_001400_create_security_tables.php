<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security (Phase 20, ADR-0038): portal MFA, tracked sessions (revocable), API key usage log, and the identity
 * links an SSO provider will use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_users', function (Blueprint $table): void {
            $table->text('mfa_secret')->nullable();               // encrypted; pending until mfa_enabled_at
            $table->timestampTz('mfa_enabled_at')->nullable();
            $table->text('mfa_recovery_codes')->nullable();       // encrypted list of hashes
        });

        Schema::create('user_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('guard', 10);                          // portal|staff
            $table->uuid('user_id');
            $table->char('session_hash', 64)->unique();
            $table->text('session_id');                           // encrypted, to end it in the session store
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestampTz('last_seen_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'guard', 'user_id']);
        });

        Schema::create('api_request_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('token_id');
            $table->uuid('portal_user_id');
            $table->string('method', 8);
            $table->string('route', 200);
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms');
            $table->string('ip', 45)->nullable();
            $table->timestampTz('created_at');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['token_id', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('portal_user_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portal_user_id');
            $table->string('provider', 50);
            $table->string('subject', 255);
            $table->timestampsTz();
            $table->foreign(['tenant_id', 'portal_user_id'])->references(['tenant_id', 'id'])->on('portal_users')->cascadeOnDelete();
            $table->unique(['tenant_id', 'provider', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_user_identities');
        Schema::dropIfExists('api_request_logs');
        Schema::dropIfExists('user_sessions');
        Schema::table('portal_users', fn (Blueprint $t) => $t->dropColumn(['mfa_secret', 'mfa_enabled_at', 'mfa_recovery_codes']));
    }
};
