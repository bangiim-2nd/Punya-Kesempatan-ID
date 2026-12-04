<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identity (consent, RBAC) & operasi lintas modul — Blueprint v1.1 §9, §10, §16.
 * - consents versioned; follow_up terpisah dari service.
 * - role_assignments ter-scope (global|program|lab), deny by default.
 * - audit_logs.safe_metadata: tanpa email/token/free text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users');
            $table->enum('purpose', ['service', 'follow_up', 'research_aggregate']);
            $table->string('policy_version', 20);
            $table->timestamp('granted_at');
            $table->timestamp('withdrawn_at')->nullable();

            $table->index(['user_id', 'purpose'], 'ix_consent');
        });

        Schema::create('role_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users');
            $table->enum('role', [
                'facilitator', 'follow_up_officer', 'program_manager',
                'content_editor', 'super_admin', 'research_viewer',
            ]);
            $table->enum('scope_type', ['global', 'program', 'lab']);
            $table->char('scope_id', 26)->nullable();

            $table->unique(['user_id', 'role', 'scope_type', 'scope_id'], 'uq_role');
        });

        Schema::create('issue_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('program_id')->constrained('programs');
            $table->string('issue_summary', 500); // tanpa detail identitas
            $table->string('proposed_action', 500)->nullable();
            $table->foreignUlid('owner_id')->nullable()->constrained('users');
            $table->timestamp('due_at')->nullable();
            $table->enum('status', ['open', 'in_progress', 'done'])->default('open');
        });

        Schema::create('notification_outbox', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('event_key', 120)->unique();
            $table->foreignUlid('recipient_id')->constrained('users');
            $table->enum('channel', ['email'])->default('email');
            $table->string('template', 80);
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('idem_key', 120);
            $table->string('actor_ref', 64);
            $table->string('route', 160);
            $table->char('payload_sha256', 64);
            $table->smallInteger('response_status');
            $table->json('response_body')->nullable();
            $table->timestamp('expires_at');

            $table->unique(['idem_key', 'actor_ref', 'route'], 'uq_idem');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('actor_id', 26)->nullable();
            $table->string('action', 80);
            $table->string('resource_type', 60);
            $table->char('resource_id', 26)->nullable();
            $table->timestamp('timestamp');
            $table->string('request_id', 64)->nullable();
            $table->json('safe_metadata')->nullable(); // tanpa email/token/free text
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('notification_outbox');
        Schema::dropIfExists('issue_logs');
        Schema::dropIfExists('role_assignments');
        Schema::dropIfExists('consents');
    }
};
