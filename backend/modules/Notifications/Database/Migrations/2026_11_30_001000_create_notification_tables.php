<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications and email templates (Phase 17, ADR-0035): tenant overrides of catalogue templates (stored sanitised),
 * per-user channel preferences per category, staff announcements, and what each email delivery was about.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('key', 60);
            $table->boolean('enabled')->default(true);
            $table->string('subject', 250);
            $table->text('html_body');
            $table->string('sender_name', 100)->nullable();
            $table->string('sender_email', 254)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'key']);
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portal_user_id');
            $table->string('category', 30);
            $table->boolean('portal')->default(true);
            $table->boolean('email')->default(true);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'portal_user_id'])->references(['tenant_id', 'id'])->on('portal_users')->cascadeOnDelete();
            $table->unique(['portal_user_id', 'category']);
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('title', 150);
            $table->text('message');
            $table->string('audience', 20)->default('all');
            $table->jsonb('customer_ids')->default('[]');
            $table->boolean('send_email')->default(true);
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('recipients')->default(0);
            $table->string('created_by', 100)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE announcements ADD CONSTRAINT announcements_checks CHECK (audience IN ('all', 'customers') AND status IN ('draft', 'sending', 'sent'))");

        Schema::table('email_deliveries', function (Blueprint $table): void {
            $table->string('category', 30)->nullable();
            $table->uuid('customer_id')->nullable();
            $table->string('sender', 400)->nullable();
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('email_deliveries', fn (Blueprint $t) => $t->dropColumn(['category', 'customer_id', 'sender']));
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('email_templates');
    }
};
