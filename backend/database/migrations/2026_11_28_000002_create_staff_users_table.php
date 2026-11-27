<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provider staff accounts for the Filament Provider Admin (ADR-0005).
 * Phase 2 adds tenant_id, MFA, status and roles (spatie/laravel-permission).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->rememberToken();
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampsTz();
        });

        // Case-insensitive uniqueness: "Ann@x.com" and "ann@x.com" are the same person.
        DB::statement('CREATE UNIQUE INDEX staff_users_email_unique ON staff_users (lower(email))');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_users');
    }
};
