<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer usage alerts (Phase 17): a monthly threshold per meter, alerted at most once per month. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_alerts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('customer_id');
            $table->string('meter', 60);
            $table->decimal('threshold', 30, 9);
            $table->char('last_alerted_period', 7)->nullable();   // YYYY-MM
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
            $table->unique(['customer_id', 'meter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_alerts');
    }
};
