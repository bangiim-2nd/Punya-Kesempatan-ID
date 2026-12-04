<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Opportunity + assessments — Blueprint v1.1 §10.
 * Peluang wajib punya source_url; hanya `published` & tidak expired yang dipromosikan (AC10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 160);
            $table->string('official_url', 255)->nullable();
            $table->enum('verification_status', ['unverified', 'verified', 'rejected'])->default('unverified');
            $table->timestamp('verified_at')->nullable();
            $table->foreignUlid('reviewer_id')->nullable()->constrained('users');
        });

        Schema::create('opportunities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('program_id')->constrained('programs');
            $table->foreignUlid('partner_id')->nullable()->constrained('partners');
            $table->enum('category', ['career', 'skill', 'business']);
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('output', 240)->nullable();
            $table->text('eligibility')->nullable();
            $table->string('cost_info', 240)->nullable();
            $table->unsignedInteger('quota')->nullable();
            $table->string('location', 160)->nullable();
            $table->date('deadline')->nullable();
            $table->string('source_url', 255);
            $table->string('pic', 120)->nullable();
            $table->enum('status', ['draft', 'in_review', 'published', 'expired', 'archived'])->default('draft');
            $table->timestamp('last_verified_at')->nullable();

            $table->index(['program_id', 'status', 'category'], 'ix_opp');
        });

        // Assessment sukarela & versioned (E07).
        Schema::create('assessments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('registration_id')->constrained('registrations');
            $table->string('schema_version', 20);
            $table->json('answers_json');
            $table->timestamp('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('opportunities');
        Schema::dropIfExists('partners');
    }
};
