<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review privacy E04 B1: token verify_email diikat ke registrasi tertentu.
 * Hanya klik tautan untuk registrasi ITU yang dapat mengonfirmasinya — login biasa
 * atau reset sandi tidak lagi mengonfirmasi registrasi kiriman pihak ketiga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_verification_tokens', function (Blueprint $table) {
            $table->char('subject_id', 26)->nullable()->after('purpose');
        });
    }

    public function down(): void
    {
        Schema::table('email_verification_tokens', fn (Blueprint $table) => $table->dropColumn('subject_id'));
    }
};
