<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Identity — Blueprint v1.1 §9, §10, §16.
 * - Data minimal: nama dan email saja (lihat §16 untuk daftar atribut yang dilarang).
 * - Tidak ada kolom password: mekanisme login TBD (ADR-003). Jika driver password
 *   dipilih, tambahkan lewat migration baru.
 * - Token verifikasi email disimpan sebagai sha256, sekali pakai, 30 menit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 60);
            $table->string('email', 120);
            $table->string('normalized_email', 120)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->enum('status', ['active', 'disabled', 'deleted'])->default('active');
            $table->timestamps();
        });

        Schema::create('email_verification_tokens', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique(); // sha256; token asli tidak disimpan
            $table->timestamp('expires_at');          // +30 menit
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Session Laravel (admin, E03). Session peserta dikelola BFF.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->char('user_id', 26)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('email_verification_tokens');
        Schema::dropIfExists('users');
    }
};
