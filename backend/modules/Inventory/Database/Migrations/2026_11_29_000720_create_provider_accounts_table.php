<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Explicit customer ↔ provider account mapping (docs/MULTI_TENANCY.md §1, Phase 6): which discovered account (and
 * domain) on a connection belongs to which customer. Never inferred from names or ids.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('customer_id');
            $table->uuid('connection_id');
            $table->uuid('inventory_item_id');
            $table->string('external_account_id', 255);
            $table->string('external_domain_id', 255)->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('provider_connections')->restrictOnDelete();
            $table->foreign(['connection_id', 'inventory_item_id'])->references(['connection_id', 'id'])->on('inventory_items')->restrictOnDelete();
            // One provider account belongs to exactly one customer; a customer has at most one account per connection.
            $table->unique(['connection_id', 'external_account_id']);
            $table->unique(['customer_id', 'connection_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_accounts');
    }
};
