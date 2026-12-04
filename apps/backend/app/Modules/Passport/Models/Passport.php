<?php

namespace App\Modules\Passport\Models;

use App\Modules\Registration\Models\Registration;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu paspor per registrasi (ADR-004). Dibuat saat registrasi terkonfirmasi (E04);
 * jalur, stempel, dan tampilan dikerjakan di E05.
 *
 * @property string $id
 * @property string $registration_id
 * @property string $status
 */
class Passport extends Model
{
    use HasUlids;

    protected $fillable = ['registration_id', 'status'];

    /** @return BelongsTo<Registration, $this> */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
