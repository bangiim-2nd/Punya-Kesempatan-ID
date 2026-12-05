<?php

namespace App\Modules\Participation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Asesmen sukarela (Opportunity Check-In) per registrasi & versi skema (§10).
 * `submitted_at` = kiriman PERTAMA (tidak ditimpa) agar KPI per cut-off stabil (§15);
 * perubahan jawaban sesudahnya dicatat di `updated_at`.
 *
 * @property string $id
 * @property string $registration_id
 * @property string $schema_version
 * @property array<string, mixed> $answers_json
 */
class Assessment extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * Setiap jawaban baru/berubah → satu baris `assessment_revisions` (append-only). Opportunity
     * Snapshot memakai revisi terakhir ≤ cut-off sehingga laporan lampau tidak berubah surut.
     */
    protected static function booted(): void
    {
        static::saved(function (Assessment $a) {
            if ($a->wasRecentlyCreated || $a->wasChanged('answers_json')) {
                DB::table('assessment_revisions')->insert([
                    'id' => strtolower((string) Str::ulid()),
                    'assessment_id' => $a->id,
                    'answers_json' => json_encode($a->answers_json),
                    'revised_at' => $a->updated_at ?? $a->submitted_at ?? now(),
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'answers_json' => 'array',
            'submitted_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
