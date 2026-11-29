<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Self-service onboarding (Phase 14A v2, ADR-0039): a signed-up customer is `pending` until onboarding completes;
 * `onboarded_at` records when. Every existing customer was set up by staff and in use, so it counts as onboarded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->timestampTz('onboarded_at')->nullable();
        });
        DB::statement('UPDATE customers SET onboarded_at = created_at');
        DB::statement('ALTER TABLE customers DROP CONSTRAINT customers_status_check');
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_status_check CHECK (status IN ('pending', 'active', 'suspended', 'closed'))");
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_pending_check CHECK (status <> 'pending' OR onboarded_at IS NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE customers DROP CONSTRAINT customers_pending_check');
        DB::statement('ALTER TABLE customers DROP CONSTRAINT customers_status_check');
        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_status_check CHECK (status IN ('active', 'suspended', 'closed'))");
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('onboarded_at'));
    }
};
