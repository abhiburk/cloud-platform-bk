<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9: resources point at what they belong to (volume → instance, rule → public IP…), always on the same
 * connection; resources without a power state are `available`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table): void {
            $table->uuid('parent_resource_id')->nullable()->after('zone_item_id');
            $table->unique(['connection_id', 'id']);
        });
        Schema::table('resources', function (Blueprint $table): void {
            $table->foreign(['connection_id', 'parent_resource_id'])->references(['connection_id', 'id'])->on('resources')->nullOnDelete();
            $table->index('parent_resource_id');
        });
        DB::statement('ALTER TABLE resources DROP CONSTRAINT resources_lifecycle_check');
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_lifecycle_check CHECK (lifecycle_state IN ('provisioning', 'transitioning', 'running', 'available', 'stopped', 'suspended', 'error', 'destroyed', 'deleting', 'deleted', 'unknown'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE resources SET lifecycle_state = 'running' WHERE lifecycle_state = 'available'");
        DB::statement('ALTER TABLE resources DROP CONSTRAINT resources_lifecycle_check');
        DB::statement("ALTER TABLE resources ADD CONSTRAINT resources_lifecycle_check CHECK (lifecycle_state IN ('provisioning', 'transitioning', 'running', 'stopped', 'suspended', 'error', 'destroyed', 'deleting', 'deleted', 'unknown'))");
        Schema::table('resources', function (Blueprint $table): void {
            $table->dropForeign(['connection_id', 'parent_resource_id']);
            $table->dropColumn('parent_resource_id');
            $table->dropUnique(['connection_id', 'id']);
        });
    }
};
