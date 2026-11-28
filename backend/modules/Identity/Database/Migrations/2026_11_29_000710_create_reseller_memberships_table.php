<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Portal users working for a reseller (Phase 6). Role = spatie role with team = reseller id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reseller_memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portal_user_id');
            $table->uuid('reseller_id');
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'portal_user_id'])->references(['tenant_id', 'id'])->on('portal_users')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'reseller_id'])->references(['tenant_id', 'id'])->on('resellers')->cascadeOnDelete();
            $table->unique(['portal_user_id', 'reseller_id']);
            $table->index(['tenant_id', 'reseller_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_memberships');
    }
};
