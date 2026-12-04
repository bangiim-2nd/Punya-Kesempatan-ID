<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Registration & Participation — Blueprint v1.1 §8.1–8.2, §10.
 * - Satu registrasi per user/program (uq_reg) → retry tidak menggandakan (AC03).
 * - Composite FK memastikan lab milik program yang sama.
 * - Kehadiran terpisah dari status registrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users');
            $table->char('program_id', 26);
            $table->char('lab_id', 26);
            $table->enum('status', ['pending_verification', 'confirmed', 'waitlisted', 'expired', 'cancelled']);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'program_id'], 'uq_reg');
            $table->index(['lab_id', 'status'], 'ix_lab_status');
            $table->foreign(['lab_id', 'program_id'], 'fk_reg_lab_program')
                ->references(['id', 'program_id'])->on('labs');
        });

        Schema::create('attendance', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('registration_id')->constrained('registrations');
            $table->string('session_key', 60);
            $table->enum('status', ['not_recorded', 'attended', 'completed', 'absent'])->default('not_recorded');
            $table->foreignUlid('recorded_by')->nullable()->constrained('users');
            $table->timestamp('recorded_at')->nullable();

            $table->unique(['registration_id', 'session_key'], 'uq_att');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance');
        Schema::dropIfExists('registrations');
    }
};
