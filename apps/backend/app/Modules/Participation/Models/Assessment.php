<?php

namespace App\Modules\Participation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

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

    protected function casts(): array
    {
        return [
            'answers_json' => 'array',
            'submitted_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
