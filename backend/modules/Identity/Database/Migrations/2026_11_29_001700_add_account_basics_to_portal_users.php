<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account basics (Phase 10A, corrective C-1/C-3): verified email, language and time zone per portal user, and
 * one-time account tokens (password reset, invitation, email verification) scoped to the tenant — Laravel's default
 * password broker keys tokens by email alone, which would collide across tenants sharing an address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_users', function (Blueprint $table): void {
            $table->timestampTz('email_verified_at')->nullable()->after('email');
            $table->string('locale', 10)->default('en')->after('status');
            $table->string('timezone', 64)->default('UTC')->after('locale');
        });

        Schema::create('portal_user_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portal_user_id');
            $table->string('purpose', 20);
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at');

            $table->foreign(['tenant_id', 'portal_user_id'])->references(['tenant_id', 'id'])->on('portal_users')->cascadeOnDelete();
            $table->index(['portal_user_id', 'purpose']);
        });
        DB::statement("ALTER TABLE portal_user_tokens ADD CONSTRAINT portal_user_tokens_purpose_check CHECK (purpose IN ('password_reset', 'invitation', 'email_verification'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_user_tokens');
        Schema::table('portal_users', function (Blueprint $table): void {
            $table->dropColumn(['email_verified_at', 'locale', 'timezone']);
        });
    }
};
