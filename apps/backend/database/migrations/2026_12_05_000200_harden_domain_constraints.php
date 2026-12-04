<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengerasan constraint hasil review QA & privacy E01 (Blueprint §8.3, §8.4, §10.1).
 * Database menjadi pagar kedua di belakang aturan aplikasi:
 *
 * - AC08: satu action plan aktif per paspor (generated column + unique).
 * - AC12: verifications.verified_at presisi mikrodetik agar urutan verified→revoked
 *   pada detik yang sama tetap dapat dibedakan (tie-breaker tambahan: ULID id).
 * - AC13: kombinasi role/scope yang sah + unique yang tidak bocor pada scope_id NULL.
 * - AC07: stempel dari attendance (Connect) wajib punya verified_by (fasilitator).
 */
return new class extends Migration
{
    public function up(): void
    {
        // AC08 — satu versi aktif per paspor.
        Schema::table('action_plans', function (Blueprint $table) {
            $table->unsignedTinyInteger('active_marker')->nullable()
                ->storedAs("IF(`status` = 'active', 1, NULL)")->after('status');
            $table->unique(['passport_id', 'active_marker'], 'uq_plan_single_active');
        });

        // AC12 — presisi mikrodetik.
        Schema::table('verifications', function (Blueprint $table) {
            $table->timestamp('verified_at', 6)->change();
        });

        // AC13 — unique yang memperlakukan scope global (NULL) sebagai satu nilai.
        Schema::table('role_assignments', function (Blueprint $table) {
            $table->string('scope_key', 26)->storedAs("COALESCE(`scope_id`, '*')")->after('scope_id');
            $table->unique(['user_id', 'role', 'scope_type', 'scope_key'], 'uq_role_scope');
        });
        Schema::table('role_assignments', function (Blueprint $table) {
            $table->dropUnique('uq_role');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // AC13 — scope_id wajib untuk program/lab dan kosong untuk global.
        DB::statement(<<<'SQL'
            ALTER TABLE role_assignments ADD CONSTRAINT chk_role_scope_id CHECK (
                (scope_type = 'global' AND scope_id IS NULL)
                OR (scope_type <> 'global' AND scope_id IS NOT NULL)
            )
        SQL);

        // AC13 — matriks role × scope (turunan §9; asumsi dicatat di ADR-009).
        DB::statement(<<<'SQL'
            ALTER TABLE role_assignments ADD CONSTRAINT chk_role_scope_matrix CHECK (
                (role = 'facilitator' AND scope_type = 'lab')
                OR (role = 'follow_up_officer' AND scope_type IN ('program', 'lab'))
                OR (role = 'program_manager' AND scope_type = 'program')
                OR (role = 'content_editor' AND scope_type IN ('global', 'program'))
                OR (role = 'super_admin' AND scope_type = 'global')
                OR (role = 'research_viewer' AND scope_type IN ('global', 'program'))
            )
        SQL);

        // AC07 — Connect (sumber attendance) hanya dari konfirmasi fasilitator.
        DB::statement(<<<'SQL'
            ALTER TABLE passport_stamps ADD CONSTRAINT chk_stamp_attendance_verified
            CHECK (source_type <> 'attendance' OR verified_by IS NOT NULL)
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE passport_stamps DROP CHECK chk_stamp_attendance_verified');
            DB::statement('ALTER TABLE role_assignments DROP CHECK chk_role_scope_matrix');
            DB::statement('ALTER TABLE role_assignments DROP CHECK chk_role_scope_id');
        }

        Schema::table('role_assignments', function (Blueprint $table) {
            $table->unique(['user_id', 'role', 'scope_type', 'scope_id'], 'uq_role');
        });
        Schema::table('role_assignments', function (Blueprint $table) {
            $table->dropUnique('uq_role_scope');
            $table->dropColumn('scope_key');
        });

        Schema::table('verifications', function (Blueprint $table) {
            $table->timestamp('verified_at')->change();
        });

        Schema::table('action_plans', function (Blueprint $table) {
            $table->dropUnique('uq_plan_single_active');
            $table->dropColumn('active_marker');
        });
    }
};
