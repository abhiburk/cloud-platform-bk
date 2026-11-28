<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10: images customers may order machines from (a curated list of discovered templates), and the billing
 * workflow per offering (null = the tenant's default, ADR-0011).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('connection_id');
            $table->uuid('template_item_id');
            $table->string('name', 120);
            $table->string('os_family', 30);
            $table->string('status', 20);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->restrictOnDelete();
            $table->foreign(['connection_id', 'template_item_id'])->references(['connection_id', 'id'])->on('inventory_items')->restrictOnDelete();
            $table->unique('template_item_id');
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE images ADD CONSTRAINT images_status_check CHECK (status IN ('active', 'inactive'))");
        DB::statement("ALTER TABLE images ADD CONSTRAINT images_os_check CHECK (os_family IN ('linux', 'windows', 'bsd', 'other'))");

        Schema::table('technical_offerings', function (Blueprint $table): void {
            $table->string('billing_policy', 30)->nullable()->after('billing_offering_code');
            $table->string('preauthorization_mode', 30)->nullable()->after('billing_policy');
        });
        DB::statement("ALTER TABLE technical_offerings ADD CONSTRAINT technical_offerings_billing_policy_check CHECK (billing_policy IS NULL OR billing_policy IN ('none', 'register', 'preauthorize', 'existing_subscription'))");
        DB::statement("ALTER TABLE technical_offerings ADD CONSTRAINT technical_offerings_preauth_check CHECK (preauthorization_mode IS NULL OR preauthorization_mode IN ('price_check', 'credit_check', 'wallet_hold'))");
    }

    public function down(): void
    {
        Schema::table('technical_offerings', function (Blueprint $table): void {
            $table->dropColumn(['billing_policy', 'preauthorization_mode']);
        });
        Schema::dropIfExists('images');
    }
};
