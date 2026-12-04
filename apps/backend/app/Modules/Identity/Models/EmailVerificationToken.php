<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token sekali pakai (verifikasi email / login email-link / atur ulang sandi).
 * Hanya hash sha256 yang disimpan; token asli tidak pernah di-log (§16).
 *
 * @property string $user_id
 * @property string $purpose
 * @property ?string $subject_id
 */
class EmailVerificationToken extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'purpose', 'subject_id', 'token_hash', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
