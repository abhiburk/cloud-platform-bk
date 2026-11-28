<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 9: what an operation produced (the created volume, IP, rule…), by provider id and CMP id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations', function (Blueprint $table): void {
            $table->string('result_external_id', 255)->nullable()->after('provider_job_ref');
            $table->uuid('result_resource_id')->nullable()->after('result_external_id');
            $table->foreign(['tenant_id', 'result_resource_id'])->references(['tenant_id', 'id'])->on('resources')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('operations', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id', 'result_resource_id']);
            $table->dropColumn(['result_external_id', 'result_resource_id']);
        });
    }
};
