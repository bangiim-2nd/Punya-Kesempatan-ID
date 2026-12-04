<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul ActionPlan & FollowUp — Blueprint v1.1 §8.4, §10.
 * - Rencana versioned (supersedes_id); verifikasi tidak diwarisi versi baru.
 * - `verifications` append-only: pencabutan = baris baru decision='revoked'.
 * - Follow-up D+7/30/90 (CHECK constraint MySQL 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('action_plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('passport_id')->constrained('passports');
            $table->unsignedSmallInteger('version');
            $table->string('goal', 120);
            $table->string('barrier', 240)->nullable();
            $table->string('action', 240);
            $table->date('due_date')->nullable();
            $table->string('support_needed', 240)->nullable();
            $table->enum('status', ['active', 'superseded'])->default('active');
            $table->enum('progress_status', [
                'not_started', 'in_progress', 'blocked', 'self_reported_done', 'verified', 'needs_revision',
            ])->default('not_started');
            $table->char('supersedes_id', 26)->nullable();
            $table->timestamps();

            $table->unique(['passport_id', 'version'], 'uq_plan');
            $table->foreign('supersedes_id')->references('id')->on('action_plans');
        });

        Schema::create('progress_updates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('action_plan_id')->constrained('action_plans');
            $table->foreignUlid('reporter_id')->constrained('users');
            // Self-report tidak pernah 'verified' (AC08).
            $table->enum('reported_status', ['in_progress', 'blocked', 'self_reported_done']);
            $table->string('note', 500)->nullable();
            $table->timestamp('submitted_at');
            $table->string('evidence_ref', 255)->nullable();
        });

        Schema::create('verifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('progress_update_id')->constrained('progress_updates');
            $table->foreignUlid('reviewer_id')->constrained('users');
            $table->enum('decision', ['verified', 'needs_revision', 'revoked']);
            $table->string('reason', 500)->nullable();
            $table->timestamp('verified_at');

            $table->index(['progress_update_id', 'verified_at'], 'ix_ver');
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('passport_id')->constrained('passports');
            $table->unsignedTinyInteger('checkpoint_days');
            $table->timestamp('due_at');
            $table->enum('status', ['scheduled', 'responded', 'skipped', 'opted_out'])->default('scheduled');
            $table->foreignUlid('assigned_to')->nullable()->constrained('users');
            $table->timestamp('completed_at')->nullable();

            $table->unique(['passport_id', 'checkpoint_days'], 'uq_fu');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE follow_ups ADD CONSTRAINT chk_fu_checkpoint CHECK (checkpoint_days IN (7, 30, 90))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('verifications');
        Schema::dropIfExists('progress_updates');
        Schema::dropIfExists('action_plans');
    }
};
