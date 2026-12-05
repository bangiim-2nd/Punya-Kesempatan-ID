<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tindak lanjut review E07 (bj-qa M2/M3, bj-privacy-guard M4):
 * - attendance: waktu kejadian yang TIDAK pernah ditimpa, agar laporan dengan cut-off lampau
 *   stabil (§15 "simpan waktu kejadian"), dan konfirmasi Connect tercatat di baris kehadiran
 *   (cek koreksi → absent di bawah lock tanpa menunggu listener stempel).
 * - email_verification_tokens.purpose: `staff_invite` terpisah dari reset sandi peserta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->timestamp('first_attended_at')->nullable()->after('recorded_at');
            $table->timestamp('completed_at')->nullable()->after('first_attended_at');
            $table->timestamp('connect_confirmed_at')->nullable()->after('completed_at');
        });

        DB::table('attendance')->whereIn('status', ['attended', 'completed'])->update(['first_attended_at' => DB::raw('recorded_at')]);
        DB::table('attendance')->where('status', 'completed')->update(['completed_at' => DB::raw('recorded_at')]);

        DB::statement("ALTER TABLE email_verification_tokens MODIFY purpose ENUM('verify_email','login','password_reset','staff_invite') NOT NULL DEFAULT 'verify_email'");
    }

    public function down(): void
    {
        DB::table('email_verification_tokens')->where('purpose', 'staff_invite')->delete();
        DB::statement("ALTER TABLE email_verification_tokens MODIFY purpose ENUM('verify_email','login','password_reset') NOT NULL DEFAULT 'verify_email'");

        Schema::table('attendance', fn (Blueprint $table) => $table->dropColumn(['first_attended_at', 'completed_at', 'connect_confirmed_at']));
    }
};
