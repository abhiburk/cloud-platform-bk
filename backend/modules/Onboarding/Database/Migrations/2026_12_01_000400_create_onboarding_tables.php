<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Self-service onboarding (Phase 14A v2, ADR-0039). Only what the journey cannot work without:
 *  - onboarding_settings: the provider's typed rules (one row per tenant, like billing_settings);
 *  - terms_acceptances: who accepted which terms version, when (evidence; append-only).
 * Progress itself is derived from customer, user and billing facts, not stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onboarding_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->string('registration', 20)->default('closed');
            $table->boolean('phone_required')->default(false);
            $table->jsonb('allowed_countries')->default('[]');
            $table->jsonb('allowed_currencies')->default('[]');
            $table->jsonb('payment_models')->default('["prepaid"]');
            $table->boolean('tickets_during_onboarding')->default(false);
            $table->string('terms_version', 50)->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE onboarding_settings ADD CONSTRAINT onboarding_settings_registration_check CHECK (registration IN ('open', 'invitation', 'closed'))");
        DB::statement("ALTER TABLE onboarding_settings ADD CONSTRAINT onboarding_settings_lists_check CHECK (jsonb_typeof(allowed_countries) = 'array' AND jsonb_typeof(allowed_currencies) = 'array' AND jsonb_typeof(payment_models) = 'array' AND jsonb_array_length(payment_models) > 0)");

        Schema::create('terms_acceptances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portal_user_id');
            $table->string('terms_version', 50);
            $table->timestampTz('accepted_at');
            $table->string('ip_address', 45)->nullable();
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'portal_user_id'])->references(['tenant_id', 'id'])->on('portal_users')->cascadeOnDelete();
            $table->index(['tenant_id', 'portal_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terms_acceptances');
        Schema::dropIfExists('onboarding_settings');
    }
};
