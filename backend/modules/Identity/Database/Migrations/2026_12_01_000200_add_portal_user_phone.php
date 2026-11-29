<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional phone number given at sign-up (stored unverified; Phase 14A v2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_users', fn (Blueprint $table) => $table->string('phone', 50)->nullable());
    }

    public function down(): void
    {
        Schema::table('portal_users', fn (Blueprint $table) => $table->dropColumn('phone'));
    }
};
