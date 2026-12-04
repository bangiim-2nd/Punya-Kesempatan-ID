<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E04 Registration — Blueprint v1.1 §8.1–8.2; ADR-005, ADR-011.
 *
 * registrations:
 * - Niat consent & atestasi usia disimpan di registrasi PENDING dan baru menjadi baris
 *   `consents` setelah email terbukti (mencegah pendaftar anonim mencatat consent
 *   di akun orang lain — "akun lama tidak boleh diambil alih", §8.1).
 * - waitlisted_at: urutan FIFO promosi waitlist.
 *
 * notification_outbox.subject_id: id registrasi untuk email status (bukan data pribadi).
 *
 * consents: unique untuk baris AKTIF per (user, purpose, versi) — menutup race grant()
 * (review QA E03 M3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->string('consent_policy_version', 20)->nullable()->after('status');
            $table->boolean('follow_up_opt_in')->default(false)->after('consent_policy_version');
            $table->timestamp('age_attested_at')->nullable()->after('follow_up_opt_in');
            $table->timestamp('waitlisted_at', 6)->nullable()->after('confirmed_at');

            $table->index(['lab_id', 'status', 'waitlisted_at'], 'ix_reg_waitlist');
            $table->index(['status', 'created_at'], 'ix_reg_status_created');
        });

        Schema::table('notification_outbox', function (Blueprint $table) {
            $table->char('subject_id', 26)->nullable()->after('template');
        });

        Schema::table('consents', function (Blueprint $table) {
            $table->unsignedTinyInteger('active_marker')->nullable()
                ->storedAs('IF(`withdrawn_at` IS NULL, 1, NULL)')->after('withdrawn_at');
            $table->unique(['user_id', 'purpose', 'policy_version', 'active_marker'], 'uq_consent_active');
        });
    }

    public function down(): void
    {
        Schema::table('consents', function (Blueprint $table) {
            $table->index('user_id', 'ix_consent_user_fk');
        });
        Schema::table('consents', function (Blueprint $table) {
            $table->dropUnique('uq_consent_active');
            $table->dropColumn('active_marker');
        });
        Schema::table('notification_outbox', fn (Blueprint $table) => $table->dropColumn('subject_id'));
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropIndex('ix_reg_waitlist');
            $table->dropIndex('ix_reg_status_created');
            $table->dropColumn(['consent_policy_version', 'follow_up_opt_in', 'age_attested_at', 'waitlisted_at']);
        });
    }
};
