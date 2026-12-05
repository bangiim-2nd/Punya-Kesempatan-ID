<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opportunity Check-In (asesmen sukarela): satu jawaban per registrasi per versi skema;
 * `submitted_at` = kiriman pertama, `updated_at` = perubahan terakhir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->timestamp('updated_at')->nullable()->after('submitted_at');
            $table->unique(['registration_id', 'schema_version'], 'uq_assessment_version');
        });
    }

    public function down(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropUnique('uq_assessment_version');
            $table->dropColumn('updated_at');
        });
    }
};
