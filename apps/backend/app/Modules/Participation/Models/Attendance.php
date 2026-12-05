<?php

namespace App\Modules\Participation\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Kehadiran — TERPISAH dari status registrasi (§8.2). Login Zoom ≠ sesi selesai:
 * status dicatat fasilitator ter-scope sesuai definisi operasional.
 *
 * @property string $id
 * @property string $registration_id
 * @property string $session_key
 * @property string $status
 */
class Attendance extends Model
{
    use HasUlids;

    public const STATUSES = ['not_recorded', 'attended', 'completed', 'absent'];

    protected $table = 'attendance';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'immutable_datetime',
            'first_attended_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'connect_confirmed_at' => 'immutable_datetime',
        ];
    }
}
