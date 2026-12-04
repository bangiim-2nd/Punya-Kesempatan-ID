<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E07 — MFA staf (Blueprint §5, §16: "Admin memakai session Laravel terpisah dengan MFA").
 * - Secret TOTP terenkripsi (cast `encrypted`), dikonfirmasi sebelum aktif.
 * - last_used_step: cegah pemakaian ulang kode yang sama (replay).
 * - Kode pemulihan disimpan hash, sekali pakai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_mfa', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('secret');                  // terenkripsi
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedBigInteger('last_used_step')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_recovery_codes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('code_hash', 64);
            $table->timestamp('used_at')->nullable();
            $table->index(['user_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_recovery_codes');
        Schema::dropIfExists('staff_mfa');
    }
};
