<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat jawaban Check-In append-only (review QA/privacy E08 M1): Opportunity Snapshot memakai
 * revisi terakhir ≤ cut-off sehingga laporan lampau tidak berubah surut saat jawaban diperbarui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_revisions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('assessment_id')->constrained('assessments')->cascadeOnDelete();
            $table->json('answers_json');
            $table->timestamp('revised_at', 6);

            $table->index(['assessment_id', 'revised_at'], 'ix_assessment_rev');
        });

        // Data yang sudah ada: satu revisi dengan jawaban saat ini pada waktu kiriman pertama.
        foreach (DB::table('assessments')->get(['id', 'answers_json', 'submitted_at']) as $a) {
            DB::table('assessment_revisions')->insert(['id' => strtolower((string) Str::ulid()), 'assessment_id' => $a->id,
                'answers_json' => $a->answers_json, 'revised_at' => $a->submitted_at]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_revisions');
    }
};
