<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Helpdesk (Phase 18, ADR-0036, COMMERCIAL_CAPABILITIES.md §3): departments, categories, SLA policies and business
 * hours, tickets with public and internal messages, private attachments, linked resources, a full history, and a
 * knowledge base with PostgreSQL full-text search.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('helpdesk_settings', function (Blueprint $table): void {
            $table->uuid('tenant_id')->primary();
            $table->string('timezone', 64)->default('UTC');
            $table->jsonb('business_days')->default('[1,2,3,4,5]');   // ISO weekdays
            $table->time('business_start')->default('09:00');
            $table->time('business_end')->default('18:00');
            $table->unsignedSmallInteger('reopen_days')->default(7);
            $table->unsignedSmallInteger('auto_close_days')->default(5);
            $table->timestampsTz();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('helpdesk_departments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name', 100);
            $table->string('email', 254)->nullable();                     // alerts for new tickets and replies
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('helpdesk_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name', 100);
            $table->uuid('department_id')->nullable();                  // routing for new tickets
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestampsTz();
            $table->foreign(['tenant_id', 'department_id'])->references(['tenant_id', 'id'])->on('helpdesk_departments')->nullOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('helpdesk_sla_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name', 100);
            $table->uuid('department_id')->nullable();                  // null = any department
            $table->string('priority', 10);
            $table->unsignedInteger('first_response_minutes');
            $table->unsignedInteger('resolution_minutes');
            $table->boolean('business_hours')->default(true);
            $table->boolean('escalate_priority')->default(true);        // raise priority one step on breach
            $table->timestampsTz();
            $table->foreign(['tenant_id', 'department_id'])->references(['tenant_id', 'id'])->on('helpdesk_departments')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("CREATE UNIQUE INDEX helpdesk_sla_one_per_scope ON helpdesk_sla_policies (tenant_id, COALESCE(department_id, '00000000-0000-0000-0000-000000000000'::uuid), priority)");

        Schema::create('tickets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->unsignedInteger('number');
            $table->uuid('customer_id');
            $table->uuid('opened_by');                                 // portal user
            $table->string('subject', 200);
            $table->uuid('category_id')->nullable();
            $table->uuid('department_id')->nullable();
            $table->string('priority', 10);
            $table->string('status', 20);
            $table->uuid('assigned_to')->nullable();                    // staff user
            $table->uuid('sla_policy_id')->nullable();
            $table->timestampTz('first_response_due_at')->nullable();
            $table->timestampTz('resolution_due_at')->nullable();
            $table->timestampTz('first_responded_at')->nullable();
            $table->boolean('response_breached')->default(false);
            $table->boolean('resolution_breached')->default(false);
            $table->timestampTz('escalated_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('last_activity_at');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'opened_by'])->references(['tenant_id', 'id'])->on('portal_users')->restrictOnDelete();
            $table->foreign(['tenant_id', 'assigned_to'])->references(['tenant_id', 'id'])->on('staff_users')->nullOnDelete();
            $table->foreign(['tenant_id', 'category_id'])->references(['tenant_id', 'id'])->on('helpdesk_categories')->nullOnDelete();
            $table->foreign(['tenant_id', 'department_id'])->references(['tenant_id', 'id'])->on('helpdesk_departments')->nullOnDelete();
            $table->foreign(['tenant_id', 'sla_policy_id'])->references(['tenant_id', 'id'])->on('helpdesk_sla_policies')->nullOnDelete();
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'customer_id', 'last_activity_at']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_checks CHECK (priority IN ('low', 'normal', 'high', 'urgent')
            AND status IN ('open', 'awaiting_staff', 'awaiting_customer', 'resolved', 'closed'))");

        Schema::create('ticket_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('ticket_id');
            $table->string('author_type', 10);                          // customer|staff|system
            $table->uuid('author_id')->nullable();
            $table->string('author_name', 120);
            $table->string('visibility', 10);                           // public|internal
            $table->text('body');
            $table->timestampTz('created_at');
            $table->foreign(['tenant_id', 'ticket_id'])->references(['tenant_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['ticket_id', 'created_at']);
        });
        DB::statement("ALTER TABLE ticket_messages ADD CONSTRAINT ticket_messages_checks CHECK (author_type IN ('customer', 'staff', 'system') AND visibility IN ('public', 'internal')
            AND (visibility = 'public' OR author_type <> 'customer'))");

        Schema::create('ticket_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('ticket_id');
            $table->uuid('message_id');
            $table->string('filename', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->string('path', 255);
            $table->char('sha256', 64);
            $table->timestampTz('created_at');
            $table->foreign(['tenant_id', 'ticket_id'])->references(['tenant_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'message_id'])->references(['tenant_id', 'id'])->on('ticket_messages')->cascadeOnDelete();
        });

        Schema::create('ticket_resources', function (Blueprint $table): void {
            $table->uuid('tenant_id');
            $table->uuid('ticket_id');
            $table->uuid('resource_id');
            $table->primary(['ticket_id', 'resource_id']);
            $table->foreign(['tenant_id', 'ticket_id'])->references(['tenant_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'resource_id'])->references(['tenant_id', 'id'])->on('resources')->cascadeOnDelete();
        });

        Schema::create('ticket_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('ticket_id');
            $table->string('kind', 40);                                 // status, priority, assigned, department, sla_breach, escalated…
            $table->string('from_value', 120)->nullable();
            $table->string('to_value', 120)->nullable();
            $table->string('actor', 160);
            $table->boolean('internal')->default(false);                // e.g. assignment: staff only
            $table->timestampTz('created_at');
            $table->foreign(['tenant_id', 'ticket_id'])->references(['tenant_id', 'id'])->on('tickets')->cascadeOnDelete();
            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('kb_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestampsTz();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'slug']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('kb_articles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('category_id')->nullable();
            $table->string('title', 200);
            $table->string('slug', 220);
            $table->text('body');                                       // sanitised HTML
            $table->string('visibility', 12);                           // public|customers
            $table->boolean('published')->default(false);
            $table->timestampsTz();
            $table->foreign(['tenant_id', 'category_id'])->references(['tenant_id', 'id'])->on('kb_categories')->nullOnDelete();
            $table->unique(['tenant_id', 'slug']);
        });
        DB::statement("ALTER TABLE kb_articles ADD CONSTRAINT kb_articles_visibility CHECK (visibility IN ('public', 'customers'))");
        DB::statement("ALTER TABLE kb_articles ADD COLUMN search tsvector GENERATED ALWAYS AS (setweight(to_tsvector('simple', coalesce(title, '')), 'A') || setweight(to_tsvector('simple', regexp_replace(coalesce(body, ''), '<[^>]+>', ' ', 'g')), 'B')) STORED");
        DB::statement('CREATE INDEX kb_articles_search ON kb_articles USING GIN (search)');
    }

    public function down(): void
    {
        foreach (['kb_articles', 'kb_categories', 'ticket_events', 'ticket_resources', 'ticket_attachments', 'ticket_messages', 'tickets', 'helpdesk_sla_policies', 'helpdesk_categories', 'helpdesk_departments', 'helpdesk_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
