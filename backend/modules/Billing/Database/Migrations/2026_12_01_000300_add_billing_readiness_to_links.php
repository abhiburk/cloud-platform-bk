<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What billing last said about the customer's default billing account (contract v1.1 §12.5–12.6): payment model,
 * credit decision and service readiness. A cache of billing's answer, refreshed by webhook and polling; billing decides.
 * Customers linked during onboarding have source `onboarding`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_customer_links', function (Blueprint $table): void {
            $table->string('payment_model', 16)->nullable();
            $table->string('postpaid_status', 16)->nullable();
            $table->string('postpaid_reason', 255)->nullable();
            $table->boolean('ready_for_service')->nullable();
            $table->string('readiness_reason', 40)->nullable();
            $table->unsignedInteger('readiness_version')->nullable();
            $table->timestampTz('readiness_checked_at')->nullable();
        });
        DB::statement('ALTER TABLE billing_customer_links DROP CONSTRAINT billing_customer_links_source_check');
        DB::statement("ALTER TABLE billing_customer_links ADD CONSTRAINT billing_customer_links_source_check CHECK (source IN ('created', 'linked', 'onboarding'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE billing_customer_links DROP CONSTRAINT billing_customer_links_source_check');
        DB::statement("ALTER TABLE billing_customer_links ADD CONSTRAINT billing_customer_links_source_check CHECK (source IN ('created', 'linked'))");
        Schema::table('billing_customer_links', fn (Blueprint $table) => $table->dropColumn(['payment_model', 'postpaid_status', 'postpaid_reason', 'ready_for_service', 'readiness_reason', 'readiness_version', 'readiness_checked_at']));
    }
};
