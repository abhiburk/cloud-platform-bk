<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant branding (Phase 16, ADR-0027, WHITE_LABEL_AND_TENANT_BRANDING.md §4): one typed row per tenant, assets on the
 * private disk. Colours are stored as validated OKLCH tokens computed on save; nothing here is CSS, HTML or script.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_branding', function (Blueprint $table): void {
            $table->uuid('tenant_id')->primary();
            $table->string('portal_name', 60)->nullable();
            $table->string('short_name', 20)->nullable();
            $table->string('base_color', 20)->default('neutral');
            $table->char('primary_color', 7)->nullable();               // what staff entered (#rrggbb)
            $table->jsonb('primary_tokens')->nullable();                // derived OKLCH tokens per mode
            $table->string('radius', 10)->default('medium');
            $table->string('font', 30)->default('default');
            $table->string('theme_mode', 10)->default('system');
            $table->boolean('allow_mode_switch')->default(true);
            $table->string('login_variant', 20)->default('login-02');
            $table->string('login_headline', 120)->nullable();
            $table->string('login_subtext', 300)->nullable();
            $table->jsonb('navigation')->nullable();                    // ordered [{key, visible}] of known sections
            $table->jsonb('dashboard')->nullable();                     // ordered [{key, visible}] of known widgets
            $table->string('support_email', 254)->nullable();
            $table->string('support_phone', 40)->nullable();
            $table->string('support_hours', 120)->nullable();
            $table->string('support_url', 500)->nullable();
            $table->string('status_url', 500)->nullable();
            $table->string('terms_url', 500)->nullable();
            $table->string('privacy_url', 500)->nullable();
            $table->string('aup_url', 500)->nullable();
            $table->string('legal_name', 200)->nullable();
            $table->string('legal_address', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE tenant_branding ADD CONSTRAINT tenant_branding_choices CHECK (
            base_color IN ('neutral', 'stone', 'zinc', 'gray', 'slate')
            AND radius IN ('none', 'small', 'medium', 'large')
            AND font IN ('default', 'inter', 'ibm-plex-sans', 'source-sans-3', 'noto-sans')
            AND theme_mode IN ('light', 'dark', 'system')
            AND login_variant IN ('login-01', 'login-02', 'login-03', 'login-04')
            AND (primary_color IS NULL OR primary_color ~ '^#[0-9a-f]{6}$'))");

        Schema::create('tenant_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('kind', 20);
            $table->string('path', 255);
            $table->string('mime', 30);
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->char('sha256', 64);
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'kind']);
        });
        DB::statement("ALTER TABLE tenant_assets ADD CONSTRAINT tenant_assets_kind_check CHECK (kind IN ('logo_light', 'logo_dark', 'favicon', 'login_image'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_assets');
        Schema::dropIfExists('tenant_branding');
    }
};
