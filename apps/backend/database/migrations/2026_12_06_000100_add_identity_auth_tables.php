<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E03 Identity — Blueprint v1.1 §5, §9, §16; ADR-003.
 *
 * - email_verification_tokens.purpose: satu mekanisme token hash/sekali pakai/30 menit
 *   untuk verifikasi registrasi, login email-link, dan atur ulang kata sandi.
 * - users.password: NULLABLE — hanya dipakai bila BJ_LOGIN_METHOD=password (ADR-003).
 * - participant_sessions: sesi opaque peserta yang dipegang BFF (cookie bj_sid).
 *   Token disimpan sha256; tanpa IP/user-agent mentah (data minimal).
 * - notification_outbox: kolom operasional untuk retry (AC15) tanpa payload pribadi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_verification_tokens', function (Blueprint $table) {
            $table->enum('purpose', ['verify_email', 'login', 'password_reset'])->default('verify_email')->after('user_id');
            $table->index(['user_id', 'purpose', 'used_at'], 'ix_evt_user_purpose');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->after('email_verified_at');
        });

        Schema::create('participant_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('created_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();

            $table->index(['user_id', 'revoked_at'], 'ix_ps_user');
            $table->index('expires_at', 'ix_ps_expires');
        });

        Schema::table('notification_outbox', function (Blueprint $table) {
            $table->string('last_error_code', 60)->nullable()->after('next_attempt_at'); // kode, bukan pesan
            $table->timestamp('sent_at')->nullable()->after('last_error_code');
            $table->timestamp('created_at')->nullable()->after('sent_at');
            $table->index(['status', 'next_attempt_at'], 'ix_outbox_due');
        });
    }

    public function down(): void
    {
        Schema::table('notification_outbox', function (Blueprint $table) {
            $table->dropIndex('ix_outbox_due');
            $table->dropColumn(['last_error_code', 'sent_at', 'created_at']);
        });
        Schema::dropIfExists('participant_sessions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('password'));
        Schema::table('email_verification_tokens', function (Blueprint $table) {
            // FK user_id memakai indeks komposit ini; sediakan indeks pengganti dulu.
            $table->index('user_id', 'ix_evt_user');
        });
        Schema::table('email_verification_tokens', function (Blueprint $table) {
            $table->dropIndex('ix_evt_user_purpose');
            $table->dropColumn('purpose');
        });
    }
};
