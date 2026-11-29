<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 11: how many resources of a category a customer may have (absent = unlimited); enforced on ordering. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_quotas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('customer_id');
            $table->string('category', 20);
            $table->unsignedInteger('max_count');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->unique(['customer_id', 'category']);
        });
        DB::statement("ALTER TABLE customer_quotas ADD CONSTRAINT customer_quotas_category_check CHECK (category IN ('compute', 'storage', 'public_ip', 'network', 'vpc'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_quotas');
    }
};
